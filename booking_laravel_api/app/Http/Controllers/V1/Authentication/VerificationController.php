<?php
namespace App\Http\Controllers\V1\Authentication;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Carbon;
use Illuminate\Auth\Events\Verified;
use App\Models\V1\User\User;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Log;
use Tymon\JWTAuth\Facades\JWTAuth;

class VerificationController extends Controller
{
    protected TenantManager $tenantService;

    public function __construct(TenantManager $tenantService)
    {
        $this->tenantService = $tenantService;
    }

    /**
     * Verify user's email address
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function verify(Request $request): JsonResponse
    {
        try {
            // Rate limiting
            $key = 'email-verification:' . $request->ip();
            if (RateLimiter::tooManyAttempts($key, 10)) {
                $seconds = RateLimiter::availableIn($key);
                return response()->json([
                    'message' => 'Too many verification attempts. Please try again in ' . ceil($seconds / 60) . ' minutes.',
                    'code' => 'RATE_LIMIT_EXCEEDED'
                ], 429);
            }

            // Validate request
            $validator = Validator::make($request->all(), [
                'id' => ['required', 'integer'],
                'hash' => ['required', 'string'],
                'expires' => ['required', 'integer'],
                'signature' => ['required', 'string'],
                'tenant_domain' => ['nullable', 'string', 'exists:tenants,domain']
            ]);

            if ($validator->fails()) {
                RateLimiter::hit($key, 60);
                return response()->json([
                    'message' => 'Invalid verification link.',
                    'errors' => $validator->errors(),
                    'code' => 'VALIDATION_ERROR'
                ], 422);
            }

            $userId = $request->input('id');
            $hash = $request->input('hash');
            $expires = $request->input('expires');
            $signature = $request->input('signature');
            $tenantId = $request->input('tenant_domain');

            // Find user
            $user = User::find($userId);
            if (!$user) {
                RateLimiter::hit($key, 60);
                return response()->json([
                    'message' => 'User not found.',
                    'code' => 'USER_NOT_FOUND'
                ], 404);
            }

            // Check if email is already verified
            if ($user->hasVerifiedEmail()) {
                return response()->json([
                    'message' => 'Email address is already verified.',
                    'data' => [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'verified_at' => $user->email_verified_at,
                        'already_verified' => true
                    ]
                ], 200);
            }

            // Verify the signature and expiration
            $url = URL::temporarySignedRoute(
                'verification.verify',
                Carbon::createFromTimestamp($expires),
                ['id' => $userId, 'hash' => $hash]
            );

            $expectedSignature = hash_hmac('sha256', $url, config('app.key'));
            if (!hash_equals($expectedSignature, $signature)) {
                RateLimiter::hit($key, 60);
                return response()->json([
                    'message' => 'Invalid verification link.',
                    'code' => 'INVALID_SIGNATURE'
                ], 422);
            }

            // Check if link has expired
            if (Carbon::now()->timestamp > $expires) {
                RateLimiter::hit($key, 60);
                return response()->json([
                    'message' => 'Verification link has expired. Please request a new verification email.',
                    'code' => 'LINK_EXPIRED'
                ], 422);
            }

            // Verify hash matches user email
            if ($hash !== sha1($user->email)) {
                RateLimiter::hit($key, 60);
                return response()->json([
                    'message' => 'Invalid verification link.',
                    'code' => 'INVALID_HASH'
                ], 422);
            }

            // If tenant domain specified, verify user has access
            if ($tenantId) {
                $tenant = $this->tenantService->getTenantByID($tenantId);
                if (!$tenant || !$user->tenants()->where('tenant_id', $tenant->id)->exists()) {
                    RateLimiter::hit($key, 60);
                    return response()->json([
                        'message' => 'Invalid verification link or insufficient permissions.',
                        'code' => 'INVALID_CREDENTIALS'
                    ], 422);
                }
            }

            // Mark email as verified
            $user->markEmailAsVerified();

            // Fire verified event
            event(new Verified($user));

            // Log the verification
            Log::info('Email verification successful', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent()
            ]);

            RateLimiter::hit($key, 60);

            return response()->json([
                'message' => 'Email address has been successfully verified.',
                'data' => [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'verified_at' => $user->email_verified_at,
                    'verified' => true
                ]
            ], 200);

        } catch (\Exception $e) {
            Log::error('Email verification failed', [
                'user_id' => $request->input('id'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'An error occurred while verifying your email.',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }

    /**
     * Resend email verification notification
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function resend(Request $request): JsonResponse
    {
        try {
            // Rate limiting - more restrictive for resend
            $key = 'email-verification-resend:' . $request->ip();
            if (RateLimiter::tooManyAttempts($key, 3)) {
                $seconds = RateLimiter::availableIn($key);
                return response()->json([
                    'message' => 'Too many verification emails sent. Please try again in ' . ceil($seconds / 60) . ' minutes.',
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
            $tenantId = $request->input('tenant_domain');

            // Find user
            $user = User::where('email', $email)->first();
            if (!$user) {
                // Don't reveal if email exists for security
                RateLimiter::hit($key, 300);
                return response()->json([
                    'message' => 'If an account with that email exists, we have sent you a verification email.',
                    'data' => [
                        'email' => $email,
                        'sent' => true
                    ]
                ], 200);
            }

            // Check if email is already verified
            if ($user->hasVerifiedEmail()) {
                return response()->json([
                    'message' => 'Email address is already verified.',
                    'data' => [
                        'email' => $email,
                        'already_verified' => true,
                        'verified_at' => $user->email_verified_at
                    ]
                ], 200);
            }

            // If tenant domain specified, verify user has access
            if ($tenantId) {
                $tenant = $this->tenantService->getTenantByID($tenantId);
                if (!$tenant || !$user->tenants()->where('tenant_id', $tenant->id)->exists()) {
                    RateLimiter::hit($key, 300);
                    return response()->json([
                        'message' => 'If an account with that email exists in the specified organization, we have sent you a verification email.',
                        'data' => [
                            'email' => $email,
                            'tenant_domain' => $tenantId,
                            'sent' => true
                        ]
                    ], 200);
                }
            }

            // Send verification email
            $user->sendEmailVerificationNotification($tenantId);

            // Log the resend
        Log::info('Email verification resent', [
                'user_id' => $user->id,
                'email' => $user->email,
                'tenant_domain' => $tenantId,
                'ip' => $request->ip()
            ]);

            RateLimiter::hit($key, 300); // 5 minutes

            return response()->json([
                'message' => 'Verification email has been sent to your email address.',
                'data' => [
                    'email' => $email,
                    'sent' => true,
                    'expires_in' => 3600 // 1 hour
                ]
            ], 200);

        } catch (\Exception $e) {
            Log::error('Email verification resend failed', [
                'email' => $request->input('email'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'An error occurred while sending verification email.',
                'code' => 'INTERNAL_ERROR'
            ], 500);
        }
    }
}