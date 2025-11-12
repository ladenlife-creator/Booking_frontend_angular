<?php
namespace App\Http\Controllers\V1\Admin\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Services\TenantManager;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\User\User;
use App\Models\V1\Role\Role;
use App\Mail\UserInvitation;

class SettingsController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Get all tenant settings
     */
    public function index(): JsonResponse
    {
        try {
            $tenant = $this->tenantManager->getTenant();

            if (!$tenant) {
                return response()->json([
                    'message' => 'No tenant context available',
                    'code' => 'NO_TENANT_CONTEXT'
                ], 400);
            }

            $settings = [
                'business' => $this->getBusinessSettingsData($tenant),
                'booking' => $this->getBookingSettingsData($tenant),
                'notifications' => $this->getNotificationSettingsData($tenant),
                'integrations' => $this->getIntegrationSettingsData($tenant),
                'general' => [
                    'tenant_id' => $tenant->id,
                    'tenant_name' => $tenant->name,
                    'domain' => $tenant->domain,
                    'business_type' => $tenant->business_type,
                    'is_active' => $tenant->is_active,
                    'created_at' => $tenant->created_at,
                    'updated_at' => $tenant->updated_at,
                ]
            ];

            return response()->json([
                'message' => 'Settings retrieved successfully',
                'data' => $settings
            ]);

        } catch (\Exception $e) {
            Log::error('Settings retrieval failed', [
                'tenant_id' => $this->tenantManager->getTenantId(),
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'message' => 'Failed to retrieve settings',
                'code' => 'SETTINGS_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Update general settings
     */
    public function update(Request $request): JsonResponse
    {
        try {
            $tenant = $this->tenantManager->getTenant();

            $validator = Validator::make($request->all(), [
                'name' => 'string|max:255',
                'description' => 'nullable|string|max:1000',
                'website' => 'nullable|url',
                'phone' => 'nullable|string|max:20',
                'email' => 'nullable|email',
                'logo_url' => 'nullable|url',
                'timezone' => 'string|max:50',
                'currency' => 'string|max:3',
                'date_format' => 'string|max:20',
                'time_format' => 'string|in:12,24',
                'week_start' => 'integer|between:0,6',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updateData = $validator->validated();

            // Handle settings that go into JSON field
            $settingsData = [];
            $directFields = ['name', 'description', 'website', 'phone', 'email', 'logo_url'];

            foreach ($updateData as $key => $value) {
                if (in_array($key, $directFields)) {
                    continue; // These go directly to tenant table
                } else {
                    $settingsData[$key] = $value;
                }
            }

            // Update direct fields
            $tenant->update(array_intersect_key($updateData, array_flip($directFields)));

            // Update settings JSON
            if (!empty($settingsData)) {
                $currentSettings = $tenant->settings ?? [];
                $newSettings = array_merge($currentSettings, $settingsData);
                $tenant->update(['settings' => $newSettings]);
            }

            return response()->json([
                'message' => 'Settings updated successfully',
                'data' => $tenant->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update settings',
                'code' => 'SETTINGS_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get business settings
     */
    public function getBusinessSettings(): JsonResponse
    {
        try {
            $tenant = $this->tenantManager->getTenant();
            $settings = $this->getBusinessSettingsData($tenant);

            return response()->json([
                'message' => 'Business settings retrieved successfully',
                'data' => $settings
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve business settings',
                'code' => 'BUSINESS_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Update business settings
     */
    public function updateBusinessSettings(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'business_hours' => 'array',
                'business_hours.*' => 'array',
                'business_hours.*.start' => 'required_with:business_hours.*|date_format:H:i',
                'business_hours.*.end' => 'required_with:business_hours.*|date_format:H:i|after:business_hours.*.start',
                'business_hours.*.closed' => 'boolean',
                'holidays' => 'array',
                'holidays.*' => 'date',
                'special_hours' => 'array',
                'address' => 'nullable|string',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'postal_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'tax_rate' => 'nullable|numeric|min:0|max:100',
                'tax_number' => 'nullable|string|max:50',
                'registration_number' => 'nullable|string|max:100',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenant = $this->tenantManager->getTenant();
            $currentSettings = $tenant->settings ?? [];

            $newSettings = array_merge($currentSettings, [
                'business' => array_merge(
                    $currentSettings['business'] ?? [],
                    $validator->validated()
                )
            ]);

            $tenant->update(['settings' => $newSettings]);

            return response()->json([
                'message' => 'Business settings updated successfully',
                'data' => $this->getBusinessSettingsData($tenant->fresh())
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update business settings',
                'code' => 'BUSINESS_SETTINGS_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get booking settings
     */
    public function getBookingSettings(): JsonResponse
    {
        try {
            $tenant = $this->tenantManager->getTenant();
            $settings = $this->getBookingSettingsData($tenant);

            return response()->json([
                'message' => 'Booking settings retrieved successfully',
                'data' => $settings
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve booking settings',
                'code' => 'BOOKING_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Update booking settings
     */
    public function updateBookingSettings(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'advance_booking_days' => 'integer|min:1|max:365',
                'min_advance_minutes' => 'integer|min:0|max:1440',
                'max_bookings_per_day' => 'nullable|integer|min:1|max:100',
                'allow_walk_ins' => 'boolean',
                'auto_confirm' => 'boolean',
                'cancellation_policy_hours' => 'integer|min:0|max:168',
                'reschedule_advance_hours' => 'integer|min:0|max:168',
                'buffer_time_minutes' => 'integer|min:0|max:120',
                'max_consecutive_bookings' => 'integer|min:1|max:20',
                'allow_double_booking' => 'boolean',
                'require_customer_notes' => 'boolean',
                'booking_confirmation_required' => 'boolean',
                'late_arrival_grace_minutes' => 'integer|min:0|max:60',
                'no_show_threshold_minutes' => 'integer|min:5|max:120',
                'deposit_settings' => 'array',
                'deposit_settings.required' => 'boolean',
                'deposit_settings.percentage' => 'nullable|numeric|min:0|max:100',
                'deposit_settings.fixed_amount' => 'nullable|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenant = $this->tenantManager->getTenant();
            $currentSettings = $tenant->settings ?? [];

            $newSettings = array_merge($currentSettings, [
                'booking' => array_merge(
                    $currentSettings['booking'] ?? [],
                    $validator->validated()
                )
            ]);

            $tenant->update(['settings' => $newSettings]);

            return response()->json([
                'message' => 'Booking settings updated successfully',
                'data' => $this->getBookingSettingsData($tenant->fresh())
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update booking settings',
                'code' => 'BOOKING_SETTINGS_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get notification settings
     */
    public function getNotificationSettings(): JsonResponse
    {
        try {
            $tenant = $this->tenantManager->getTenant();
            $settings = $this->getNotificationSettingsData($tenant);

            return response()->json([
                'message' => 'Notification settings retrieved successfully',
                'data' => $settings
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve notification settings',
                'code' => 'NOTIFICATION_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Update notification settings
     */
    public function updateNotificationSettings(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'booking_confirmation' => 'boolean',
                'booking_reminder' => 'boolean',
                'booking_cancelled' => 'boolean',
                'staff_assignment' => 'boolean',
                'payment_received' => 'boolean',
                'reminder_hours_before' => 'array',
                'reminder_hours_before.*' => 'integer|min:1|max:168',
                'channels' => 'array',
                'channels.*' => 'string|in:email,sms,push,webhook',
                'email_templates' => 'array',
                'sms_settings' => 'array',
                'sms_settings.enabled' => 'boolean',
                'sms_settings.provider' => 'nullable|string|in:twilio,nexmo,aws',
                'sms_settings.sender_name' => 'nullable|string|max:11',
                'webhook_settings' => 'array',
                'webhook_settings.enabled' => 'boolean',
                'webhook_settings.url' => 'nullable|url',
                'webhook_settings.secret' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenant = $this->tenantManager->getTenant();
            $currentSettings = $tenant->settings ?? [];

            $newSettings = array_merge($currentSettings, [
                'notifications' => array_merge(
                    $currentSettings['notifications'] ?? [],
                    $validator->validated()
                )
            ]);

            $tenant->update(['settings' => $newSettings]);

            return response()->json([
                'message' => 'Notification settings updated successfully',
                'data' => $this->getNotificationSettingsData($tenant->fresh())
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update notification settings',
                'code' => 'NOTIFICATION_SETTINGS_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get integration settings
     */
    public function getIntegrationSettings(): JsonResponse
    {
        try {
            $tenant = $this->tenantManager->getTenant();
            $settings = $this->getIntegrationSettingsData($tenant);

            return response()->json([
                'message' => 'Integration settings retrieved successfully',
                'data' => $settings
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve integration settings',
                'code' => 'INTEGRATION_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Update integration settings
     */
    public function updateIntegrationSettings(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'payment_gateways' => 'array',
                'payment_gateways.stripe' => 'array',
                'payment_gateways.stripe.enabled' => 'boolean',
                'payment_gateways.stripe.public_key' => 'nullable|string',
                'payment_gateways.stripe.secret_key' => 'nullable|string',
                'payment_gateways.paypal' => 'array',
                'payment_gateways.paypal.enabled' => 'boolean',
                'payment_gateways.paypal.client_id' => 'nullable|string',
                'payment_gateways.paypal.client_secret' => 'nullable|string',
                'calendar_sync' => 'array',
                'calendar_sync.google' => 'array',
                'calendar_sync.google.enabled' => 'boolean',
                'calendar_sync.outlook' => 'array',
                'calendar_sync.outlook.enabled' => 'boolean',
                'email_marketing' => 'array',
                'email_marketing.mailchimp' => 'array',
                'email_marketing.mailchimp.enabled' => 'boolean',
                'email_marketing.mailchimp.api_key' => 'nullable|string',
                'social_media' => 'array',
                'social_media.facebook_page' => 'nullable|url',
                'social_media.instagram_handle' => 'nullable|string',
                'social_media.twitter_handle' => 'nullable|string',
                'pos_integration' => 'array',
                'pos_integration.enabled' => 'boolean',
                'pos_integration.provider' => 'nullable|string',
                'analytics' => 'array',
                'analytics.google_analytics' => 'array',
                'analytics.google_analytics.enabled' => 'boolean',
                'analytics.google_analytics.tracking_id' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenant = $this->tenantManager->getTenant();
            $currentSettings = $tenant->settings ?? [];

            $newSettings = array_merge($currentSettings, [
                'integrations' => array_merge(
                    $currentSettings['integrations'] ?? [],
                    $validator->validated()
                )
            ]);

            $tenant->update(['settings' => $newSettings]);

            return response()->json([
                'message' => 'Integration settings updated successfully',
                'data' => $this->getIntegrationSettingsData($tenant->fresh())
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update integration settings',
                'code' => 'INTEGRATION_SETTINGS_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified user from tenant
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $tenantId = $this->tenantManager->getTenantId();

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->findOrFail($id);

            // Check if user has future bookings or is staff
            $hasBookings = $user->bookings()
                ->where('start_time', '>', now())
                ->where('booking_status_id', '!=', 5) // Not cancelled
                ->exists();

            if ($hasBookings) {
                return response()->json([
                    'message' => 'Cannot remove user with future bookings',
                    'code' => 'USER_HAS_BOOKINGS'
                ], 422);
            }

            // Remove user from current tenant
            $user->tenants()->detach($tenantId);

            return response()->json([
                'message' => 'User removed from tenant successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to remove user',
                'code' => 'USER_REMOVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Send invitation to user
     */
    public function sendInvite(int $id): JsonResponse
    {
        try {
            $tenantId = $this->tenantManager->getTenantId();

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->findOrFail($id);

            $this->sendUserInvitation($user, $tenantId);

            return response()->json([
                'message' => 'Invitation sent successfully',
                'data' => [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'sent_at' => now()
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to send invitation',
                'code' => 'INVITATION_ERROR'
            ], 500);
        }
    }

    /**
     * Update user role
     */
    public function updateRole(Request $request, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'role_id' => 'required|exists:roles,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenantId = $this->tenantManager->getTenantId();

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->findOrFail($id);

            // Update role in pivot table
            $user->tenants()->updateExistingPivot($tenantId, [
                'role_id' => $request->role_id,
                'updated_at' => now()
            ]);

            $role = Role::find($request->role_id);

            return response()->json([
                'message' => 'User role updated successfully',
                'data' => [
                    'user_id' => $user->id,
                    'new_role' => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'slug' => $role->slug
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update user role',
                'code' => 'ROLE_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Activate user
     */
    public function activate(int $id): JsonResponse
    {
        try {
            $tenantId = $this->tenantManager->getTenantId();

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->findOrFail($id);

            $user->update(['is_active' => true]);

            return response()->json([
                'message' => 'User activated successfully',
                'data' => $user->fresh()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to activate user',
                'code' => 'USER_ACTIVATION_ERROR'
            ], 500);
        }
    }

    /**
     * Deactivate user
     */
    public function deactivate(int $id): JsonResponse
    {
        try {
            $tenantId = $this->tenantManager->getTenantId();

            $user = User::whereHas('tenants', function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            })->findOrFail($id);

            $user->update(['is_active' => false]);

            return response()->json([
                'message' => 'User deactivated successfully',
                'data' => $user->fresh()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to deactivate user',
                'code' => 'USER_DEACTIVATION_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk invite users
     */
    public function bulkInvite(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'invitations' => 'required|array|min:1|max:50',
                'invitations.*.name' => 'required|string|max:255',
                'invitations.*.email' => 'required|email',
                'invitations.*.role_id' => 'required|exists:roles,id',
                'invitations.*.phone' => 'nullable|string|max:20',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $tenantId = $this->tenantManager->getTenantId();
            $results = [
                'successful' => [],
                'failed' => [],
                'duplicates' => []
            ];

            foreach ($request->invitations as $index => $invitation) {
                try {
                    // Check if user already exists
                    $existingUser = User::where('email', $invitation['email'])->first();

                    if ($existingUser && $existingUser->tenants()->where('tenant_id', $tenantId)->exists()) {
                        $results['duplicates'][] = [
                            'index' => $index,
                            'email' => $invitation['email'],
                            'reason' => 'User already exists in this tenant'
                        ];
                        continue;
                    }

                    if ($existingUser) {
                        // Add existing user to tenant
                        $existingUser->tenants()->attach($tenantId, [
                            'role_id' => $invitation['role_id'],
                            'created_at' => now(),
                            'updated_at' => now()
                        ]);

                        $user = $existingUser;
                    } else {
                        // Create new user
                        $user = User::create([
                            'name' => $invitation['name'],
                            'email' => $invitation['email'],
                            'phone' => $invitation['phone'] ?? null,
                            'password' => Hash::make('temp_' . Str::random(12))
                        ]);

                        // Attach to tenant
                        $user->tenants()->attach($tenantId, [
                            'role_id' => $invitation['role_id'],
                            'created_at' => now(),
                            'updated_at' => now()
                        ]);
                    }

                    // Send invitation
                    $this->sendUserInvitation($user, $tenantId);

                    $results['successful'][] = [
                        'index' => $index,
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'name' => $user->name
                    ];
                } catch (\Exception $e) {
                    $results['failed'][] = [
                        'index' => $index,
                        'email' => $invitation['email'],
                        'error' => $e->getMessage()
                    ];
                }
            }

            return response()->json([
                'message' => 'Bulk invitation completed',
                'data' => $results,
                'summary' => [
                    'total_requested' => count($request->invitations),
                    'successful' => count($results['successful']),
                    'failed' => count($results['failed']),
                    'duplicates' => count($results['duplicates'])
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to process bulk invitations',
                'code' => 'BULK_INVITE_ERROR'
            ], 500);
        }
    }

    /**
     * Helper method to send user invitation
     */
    private function sendUserInvitation($user, $tenantId)
    {
        $tenant = $this->tenantManager->getTenantById($tenantId);
        Mail::to($user->email)->send(new UserInvitation($user, $tenant));
    }

    // Helper methods for getting settings data
    private function getBusinessSettingsData($tenant): array
    {
        $settings = $tenant->settings['business'] ?? [];

        return [
            'business_hours' => $settings['business_hours'] ?? [
                'monday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
                'tuesday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
                'wednesday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
                'thursday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
                'friday' => ['start' => '09:00', 'end' => '18:00', 'closed' => false],
                'saturday' => ['start' => '09:00', 'end' => '17:00', 'closed' => false],
                'sunday' => ['closed' => true],
            ],
            'holidays' => $settings['holidays'] ?? [],
            'special_hours' => $settings['special_hours'] ?? [],
            'address' => $settings['address'] ?? '',
            'city' => $settings['city'] ?? '',
            'state' => $settings['state'] ?? '',
            'postal_code' => $settings['postal_code'] ?? '',
            'country' => $settings['country'] ?? '',
            'tax_rate' => $settings['tax_rate'] ?? 0,
            'tax_number' => $settings['tax_number'] ?? '',
            'registration_number' => $settings['registration_number'] ?? '',
        ];
    }

    private function getBookingSettingsData($tenant): array
    {
        $settings = $tenant->settings['booking'] ?? [];

        return [
            'advance_booking_days' => $settings['advance_booking_days'] ?? 30,
            'min_advance_minutes' => $settings['min_advance_minutes'] ?? 60,
            'max_bookings_per_day' => $settings['max_bookings_per_day'] ?? null,
            'allow_walk_ins' => $settings['allow_walk_ins'] ?? true,
            'auto_confirm' => $settings['auto_confirm'] ?? false,
            'cancellation_policy_hours' => $settings['cancellation_policy_hours'] ?? 24,
            'reschedule_advance_hours' => $settings['reschedule_advance_hours'] ?? 2,
            'buffer_time_minutes' => $settings['buffer_time_minutes'] ?? 15,
            'max_consecutive_bookings' => $settings['max_consecutive_bookings'] ?? 8,
            'allow_double_booking' => $settings['allow_double_booking'] ?? false,
            'require_customer_notes' => $settings['require_customer_notes'] ?? false,
            'booking_confirmation_required' => $settings['booking_confirmation_required'] ?? true,
            'late_arrival_grace_minutes' => $settings['late_arrival_grace_minutes'] ?? 15,
            'no_show_threshold_minutes' => $settings['no_show_threshold_minutes'] ?? 30,
            'deposit_settings' => $settings['deposit_settings'] ?? [
                'required' => false,
                'percentage' => 20,
                'fixed_amount' => null,
            ],
        ];
    }

    private function getNotificationSettingsData($tenant): array
    {
        $settings = $tenant->settings['notifications'] ?? [];

        return [
            'booking_confirmation' => $settings['booking_confirmation'] ?? true,
            'booking_reminder' => $settings['booking_reminder'] ?? true,
            'booking_cancelled' => $settings['booking_cancelled'] ?? true,
            'staff_assignment' => $settings['staff_assignment'] ?? true,
            'payment_received' => $settings['payment_received'] ?? true,
            'reminder_hours_before' => $settings['reminder_hours_before'] ?? [24, 2],
            'channels' => $settings['channels'] ?? ['email'],
            'email_templates' => $settings['email_templates'] ?? [],
            'sms_settings' => $settings['sms_settings'] ?? [
                'enabled' => false,
                'provider' => null,
                'sender_name' => null,
            ],
            'webhook_settings' => $settings['webhook_settings'] ?? [
                'enabled' => false,
                'url' => null,
                'secret' => null,
            ],
        ];
    }

    private function getIntegrationSettingsData($tenant): array
    {
        $settings = $tenant->settings['integrations'] ?? [];

        return [
            'payment_gateways' => $settings['payment_gateways'] ?? [
                'stripe' => ['enabled' => false, 'public_key' => null, 'secret_key' => null],
                'paypal' => ['enabled' => false, 'client_id' => null, 'client_secret' => null],
            ],
            'calendar_sync' => $settings['calendar_sync'] ?? [
                'google' => ['enabled' => false],
                'outlook' => ['enabled' => false],
            ],
            'email_marketing' => $settings['email_marketing'] ?? [
                'mailchimp' => ['enabled' => false, 'api_key' => null],
            ],
            'social_media' => $settings['social_media'] ?? [
                'facebook_page' => null,
                'instagram_handle' => null,
                'twitter_handle' => null,
            ],
            'pos_integration' => $settings['pos_integration'] ?? [
                'enabled' => false,
                'provider' => null,
            ],
            'analytics' => $settings['analytics'] ?? [
                'google_analytics' => ['enabled' => false, 'tracking_id' => null],
            ],
        ];
    }
}
