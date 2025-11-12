<?php

namespace App\Http\Controllers\V1\Authentication;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Models\V1\User\User;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Log;

class ForgotPasswordController extends Controller
{
    protected TenantManager $tenantService;

    public function __construct(TenantManager $tenantService)
    {
        $this->tenantService = $tenantService;
    }

    /**
     * Send password reset link to user's email
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function sendResetLinkEmail(Request $request): JsonResponse
    {
        try {
            // Rate limiting
            $key = 'password-reset:' . $request->ip();
            if (RateLimiter::tooManyAttempts($key, 5)) {
                $seconds = RateLimiter::availableIn($key);
                return response()->json([
                    'message' => 'Too many password reset attempts. Please try again in ' . ceil($seconds / 60) . ' minutes.',
                    'code' => 'RATE_LIMIT_EXCEEDED'
                ], 429);
            }

            // Validate request
            $validator = Validator::make($request->all(), [
                'email' => ['required', 'email', 'max:255'],
                'tenant_domain' => ['nullable', 'string', 'exists:tenants,domain']
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                    'code' => 'VALIDATION_ERROR'
                ], 422);
            }

            $email = $request->input('email');
            $tenantDomain = $request->input('tenant_domain');

            // Check if user exists
            $user = User::where('email', $email)->first();

            if (!$user) {
                // Don't reveal if email exists or not for security
                RateLimiter::hit($key, 300); // 5 minutes
                return response()->json([
                    'message' => 'If an account with that email exists, we have sent you a password reset link.',
                    'data' => [
                        'email' => $email,
                        'sent' => true
                    ]
                ], 200);
            }

            // If tenant domain is specified, verify user has access
            if ($tenantDomain) {
                $tenant = $this->tenantService->getTenant();
                if (!$tenant || !$user->tenants()->where('tenant_id', $tenant->id)->exists()) {
                    RateLimiter::hit($key, 300);
                    return response()->json([
                        'message' => 'If an account with that email exists in the specified organization, we have sent you a password reset link.',
                        'data' => [
                            'email' => $email,
                            'tenant_domain' => $tenantDomain,
                            'sent' => true
                        ]
                    ], 200);
                }
            }

            // Send password reset link
            $status = Password::sendResetLink(
                ['email' => $email],
                function ($user, $token) use ($tenantDomain) {
                    $resetUrl = env('APP_FRONTEND') . '/auth/reset-password?token=' . $token . '&email=' . urlencode($user->email);
                    if ($tenantDomain) {
                        $resetUrl .= '&tenant=' . $tenantDomain;
                    }

                    $user->sendPasswordResetNotification($token, $resetUrl, $tenantDomain);
                }
            );

            RateLimiter::hit($key, 300); // Add to rate limit regardless of success

            if ($status === Password::RESET_LINK_SENT) {
                return response()->json([
                    'message' => 'Password reset link sent successfully to your email.',
                    'data' => [
                        'email' => $email,
                        'sent' => true,
                        'expires_in' => config('auth.passwords.users.expire') * 60 // Convert to seconds
                    ]
                ], 200);
            }

            return response()->json([
                'message' => 'Unable to send password reset link. Please try again later.',
                'code' => 'RESET_LINK_FAILED'
            ], 500);

        } catch (\Exception $e) {
            Log::error('Password reset link sending failed', [
                'email' => $request->input('email'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'An error occurred while processing your request.',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }
}
