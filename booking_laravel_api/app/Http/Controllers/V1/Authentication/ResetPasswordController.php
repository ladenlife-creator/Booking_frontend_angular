<?php
namespace App\Http\Controllers\V1\Authentication;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\PasswordReset;
use App\Models\V1\User\User;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Log;

class ResetPasswordController extends Controller
{
    protected TenantManager $tenantService;

    public function __construct(TenantManager $tenantService)
    {
        $this->tenantService = $tenantService;
    }

    /**
     * Reset user password using reset token
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function reset(Request $request): JsonResponse
    {
        try {
            // Rate limiting
            $key = 'password-reset-attempt:' . $request->ip();
            if (RateLimiter::tooManyAttempts($key, 10)) {
                $seconds = RateLimiter::availableIn($key);
                return response()->json([
                    'message' => 'Too many password reset attempts. Please try again in ' . ceil($seconds / 60) . ' minutes.',
                    'code' => 'RATE_LIMIT_EXCEEDED'
                ], 429);
            }

            // Validate request
            $validator = Validator::make($request->all(), [
                'token' => ['required', 'string'],
                'email' => ['required', 'email', 'max:255'],
                'password' => [
                    'required',
                    'string',
                    'min:8',
                    'confirmed',
                    'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/'
                ],
                'password_confirmation' => ['required', 'string'],
                'tenant_id' => ['nullable', 'integer', 'exists:tenants,id']
            ], [
                'password.regex' => 'Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character.'
            ]);

            if ($validator->fails()) {
                RateLimiter::hit($key, 60);
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                    'code' => 'VALIDATION_ERROR'
                ], 422);
            }

            $credentials = $request->only('email', 'password', 'password_confirmation', 'token');
            $tenantId = $request->input('tenant_id');

            // Verify user exists
            $user = User::where('email', $credentials['email'])->first();
            if (!$user) {
                RateLimiter::hit($key, 60);
                return response()->json([
                    'message' => 'Invalid reset token or email address.',
                    'code' => 'INVALID_CREDENTIALS'
                ], 422);
            }

            // If tenant domain specified, verify access
            if ($tenantId) {
                $tenant = $this->tenantService->getTenantById($tenantId);
                if (!$tenant || !$user->tenants()->where('tenant_id', $tenant->id)->exists()) {
                    RateLimiter::hit($key, 60);
                    return response()->json([
                        'message' => 'Invalid reset token or insufficient permissions.',
                        'code' => 'INVALID_CREDENTIALS'
                    ], 422);
                }
            }

            // Reset password
            $status = Password::reset(
                $credentials,
                function (User $user, string $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                        'email_verified_at' => $user->email_verified_at ?: now(), // Auto-verify email on password reset
                    ])->save();

                    // Fire password reset event
                    event(new PasswordReset($user));

                    // Log the password reset
                    Log::info('Password reset successful', [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'ip' => request()->ip(),
                        'user_agent' => request()->userAgent()
                    ]);
                }
            );

            RateLimiter::hit($key, 60); // Add to rate limit regardless of success

            if ($status === Password::PASSWORD_RESET) {
                return response()->json([
                    'message' => 'Password has been successfully reset. You can now login with your new password.',
                    'data' => [
                        'email' => $credentials['email'],
                        'reset' => true,
                        'email_verified' => true
                    ]
                ], 200);
            }

            // Handle different failure scenarios
            $errorMessage = match ($status) {
                Password::INVALID_TOKEN => 'Invalid or expired reset token. Please request a new password reset link.',
                Password::INVALID_USER => 'No user found with the provided email address.',
                default => 'Unable to reset password. Please try again or request a new reset link.'
            };

            return response()->json([
                'message' => $errorMessage,
                'code' => 'PASSWORD_RESET_FAILED'
            ], 422);

        } catch (\Exception $e) {
            Log::error('Password reset failed', [
                'email' => $request->input('email'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'An error occurred while resetting your password.',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }
}