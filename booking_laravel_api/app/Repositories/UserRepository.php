<?php

namespace App\Repositories;

use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Models\V1\User\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class UserRepository implements UserRepositoryInterface
{
    public function getAllWithFilters(array $filters = [], array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = User::query();

        if (!empty($relations)) {
            $query->with($relations);
        }

        if (isset($filters['search'])) {
            $query->where(function($q) use ($filters) {
                $q->where('name', 'like', "%{$filters['search']}%")
                  ->orWhere('identifier', 'like', "%{$filters['search']}%")
                  ->orWhere('phone', 'like', "%{$filters['search']}%");
            });
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        if (isset($filters['email_verified'])) {
            if ($filters['email_verified']) {
                $query->whereNotNull('identifier_verified_at');
            } else {
                $query->whereNull('identifier_verified_at');
            }
        }

        if (isset($filters['tenant_id'])) {
            $query->whereHas('tenants', function($q) use ($filters) {
                $q->where('tenant_id', $filters['tenant_id']);
            });
        }

        if (isset($filters['role'])) {
            $query->whereHas('tenants', function($q) use ($filters) {
                $q->whereHas('pivot.role', function($roleQ) use ($filters) {
                    $roleQ->where('slug', $filters['role']);
                });
            });
        }

        if (isset($filters['registered_after'])) {
            $query->where('created_at', '>=', $filters['registered_after']);
        }

        if (isset($filters['last_login_after'])) {
            $query->where('last_login_at', '>=', $filters['last_login_after']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function find(int $id): ?User
    {
        return User::find($id);
    }

    public function findByEmail(string $email): ?User
    {
        return User::where('identifier', $email)->first();
    }

    public function findWithRelations(int $id, array $relations = []): ?User
    {
        return User::with($relations)->find($id);
    }

    public function create(array $data): User
    {
        return User::create($data);
    }

    public function update(int $id, array $data): User
    {
        $user = User::findOrFail($id);
        $user->update($data);
        return $user->fresh();
    }

    public function delete(int $id): bool
    {
        return User::destroy($id) > 0;
    }

    public function getActive(array $relations = []): Collection
    {
        return User::with($relations)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function search(string $term, array $relations = [], int $perPage = 15): LengthAwarePaginator
    {
        return User::with($relations)
            ->where(function($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('identifier', 'like', "%{$term}%")
                  ->orWhere('phone', 'like', "%{$term}%");
            })
            ->where('is_active', true)
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function getByTenant(int $tenantId, array $relations = []): Collection
    {
        return User::with($relations)
            ->whereHas('tenants', function($q) use ($tenantId) {
                $q->where('tenant_users.tenant_id', $tenantId)
                  ->where('tenants.is_active', true);
            })
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function getByRoleInTenant(int $tenantId, string $roleSlug, array $relations = []): Collection
    {
        return User::with($relations)
            ->whereHas('tenants', function($q) use ($tenantId, $roleSlug) {
                $q->where('tenant_users.tenant_id', $tenantId)
                  ->where('tenants.is_active', true)
                  ->whereHas('role', function($roleQ) use ($roleSlug) {
                      $roleQ->where('slug', $roleSlug);
                  });
            })
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function getCustomers(int $tenantId = null, array $relations = []): Collection
    {
        $query = User::with($relations);

        if ($tenantId) {
            $query->whereHas('tenants', function($q) use ($tenantId) {
                $q->where('tenant_users.tenant_id', $tenantId)
                  ->where('tenants.is_active', true)
                  ->whereHas('role', function($roleQ) {
                      $roleQ->where('slug', 'customer');
                  });
            });
        } else {
            $query->whereHas('tenants', function($q) {
                $q->where('tenants.is_active', true)
                  ->whereHas('role', function($roleQ) {
                      $roleQ->where('slug', 'customer');
                  });
            });
        }

        return $query->where('is_active', true)->orderBy('name')->get();
    }

    public function getStaffUsers(int $tenantId = null, array $relations = []): Collection
    {
        $query = User::with($relations);

        if ($tenantId) {
            $query->whereHas('tenants', function($q) use ($tenantId) {
                $q->where('tenant_users.tenant_id', $tenantId)
                  ->where('tenants.is_active', true)
                  ->whereHas('role', function($roleQ) {
                      $roleQ->where('slug', 'staff');
                  });
            });
        } else {
            $query->whereHas('tenants', function($q) {
                $q->where('tenants.is_active', true)
                  ->whereHas('role', function($roleQ) {
                      $roleQ->where('slug', 'staff');
                  });
            });
        }

        return $query->where('is_active', true)->orderBy('name')->get();
    }

    public function getAdminUsers(int $tenantId = null, array $relations = []): Collection
    {
        $query = User::with($relations);

        if ($tenantId) {
            $query->whereHas('tenants', function($q) use ($tenantId) {
                $q->where('tenant_users.tenant_id', $tenantId)
                  ->where('tenants.is_active', true)
                  ->whereHas('role', function($roleQ) {
                      $roleQ->whereIn('slug', ['admin', 'owner']);
                  });
            });
        } else {
            $query->whereHas('tenants', function($q) {
                $q->where('tenants.is_active', true)
                  ->whereHas('role', function($roleQ) {
                      $roleQ->whereIn('slug', ['admin', 'owner', 'super_admin']);
                  });
            });
        }

        return $query->where('is_active', true)->orderBy('name')->get();
    }

    public function getByTenantOptimized(int $tenantId, array $relations = []): Collection
    {
        return User::select('users.*')
            ->with($relations)
            ->join('tenant_users', 'users.id', '=', 'tenant_users.user_id')
            ->join('tenants', 'tenants.id', '=', 'tenant_users.tenant_id')
            ->where('tenant_users.tenant_id', $tenantId)
            ->where('tenants.is_active', true)
            ->where('users.is_active', true)
            ->orderBy('users.name')
            ->get();
    }

    public function getWithRecentActivity(int $days = 30): Collection
    {
        return User::where('last_login_at', '>=', now()->subDays($days))
            ->where('is_active', true)
            ->orderBy('last_login_at', 'desc')
            ->get();
    }

    public function getInactiveUsers(int $days = 90): Collection
    {
        return User::where(function($q) use ($days) {
            $q->where('last_login_at', '<', now()->subDays($days))
              ->orWhereNull('last_login_at');
        })
        ->where('is_active', true)
        ->orderBy('last_login_at')
        ->get();
    }

    public function getByRegistrationDateRange(string $startDate, string $endDate): Collection
    {
        return User::whereBetween('created_at', [$startDate, $endDate])
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function getUserStats(int $userId, int $tenantId = null): array
    {
        $user = User::findOrFail($userId);

        $bookingsQuery = $user->bookingsAsCustomer();
        if ($tenantId) {
            $bookingsQuery->where('tenant_id', $tenantId);
        }

        $totalBookings = $bookingsQuery->count();
        $completedBookings = $bookingsQuery->whereHas('status', function($q) {
            $q->where('slug', 'completed');
        })->count();

        $cancelledBookings = $bookingsQuery->whereHas('status', function($q) {
            $q->where('slug', 'cancelled');
        })->count();

        $totalSpent = $bookingsQuery->whereHas('status', function($q) {
            $q->where('slug', 'completed');
        })->sum('price');

        $favoriteServices = DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->join('booking_statuses', 'bookings.status_id', '=', 'booking_statuses.id')
            ->where('bookings.customer_id', $userId)
            ->when($tenantId, function($q) use ($tenantId) {
                return $q->where('bookings.tenant_id', $tenantId);
            })
            ->where('booking_statuses.slug', 'completed')
            ->select('services.name', DB::raw('COUNT(*) as booking_count'))
            ->groupBy('services.id', 'services.name')
            ->orderBy('booking_count', 'desc')
            ->limit(5)
            ->get();

        return [
            'total_bookings' => $totalBookings,
            'completed_bookings' => $completedBookings,
            'cancelled_bookings' => $cancelledBookings,
            'completion_rate' => $totalBookings > 0 ? ($completedBookings / $totalBookings) * 100 : 0,
            'cancellation_rate' => $totalBookings > 0 ? ($cancelledBookings / $totalBookings) * 100 : 0,
            'total_spent' => $totalSpent,
            'average_booking_value' => $completedBookings > 0 ? $totalSpent / $completedBookings : 0,
            'favorite_services' => $favoriteServices,
            'member_since' => $user->created_at->format('M Y'),
            'last_booking' => $bookingsQuery->latest('start_time')->first()?->start_time,
            'loyalty_tier' => $this->calculateLoyaltyTier($totalSpent, $completedBookings)
        ];
    }

    public function getWithBookingHistory(int $tenantId = null): Collection
    {
        $query = User::whereHas('bookingsAsCustomer');

        if ($tenantId) {
            $query->whereHas('bookingsAsCustomer', function($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            });
        }

        return $query->withCount(['bookingsAsCustomer as total_bookings'])
            ->where('is_active', true)
            ->orderBy('total_bookings', 'desc')
            ->get();
    }

    public function getTopCustomers(int $limit = 10, int $tenantId = null, string $startDate = null, string $endDate = null): Collection
    {
        $query = User::query();

        if ($tenantId) {
            $query->whereHas('bookingsAsCustomer', function($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId);
            });
        }

        $query->withCount(['bookingsAsCustomer as total_bookings' => function($q) use ($tenantId, $startDate, $endDate) {
            if ($tenantId) {
                $q->where('tenant_id', $tenantId);
            }
            if ($startDate && $endDate) {
                $q->whereBetween('start_time', [$startDate, $endDate]);
            }
            $q->whereHas('status', function($statusQ) {
                $statusQ->where('slug', 'completed');
            });
        }]);

        $query->withSum(['bookingsAsCustomer as total_spent' => function($q) use ($tenantId, $startDate, $endDate) {
            if ($tenantId) {
                $q->where('tenant_id', $tenantId);
            }
            if ($startDate && $endDate) {
                $q->whereBetween('start_time', [$startDate, $endDate]);
            }
            $q->whereHas('status', function($statusQ) {
                $statusQ->where('slug', 'completed');
            });
        }], 'price');

        return $query->having('total_bookings', '>', 0)
            ->orderBy('total_spent', 'desc')
            ->limit($limit)
            ->get();
    }

    public function getByEmailVerificationStatus(bool $isVerified): Collection
    {
        if ($isVerified) {
            return User::whereNotNull('identifier_verified_at')
                ->where('is_active', true)
                ->get();
        } else {
            return User::whereNull('identifier_verified_at')
                ->where('is_active', true)
                ->get();
        }
    }

    public function getMultiTenantUsers(): Collection
    {
        return User::whereHas('tenants', function($q) {
            // Users with more than one tenant
        }, '>', 1)
        ->withCount('tenants')
        ->where('is_active', true)
        ->orderBy('tenants_count', 'desc')
        ->get();
    }

    public function existsAndActive(int $id): bool
    {
        return User::where('id', $id)
            ->where('is_active', true)
            ->exists();
    }

    public function emailExists(string $email, int $excludeId = null): bool
    {
        $query = User::where('identifier', $email);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }

    public function getActivityLog(int $userId, int $limit = 50): Collection
    {
        return User::findOrFail($userId)
            ->bookingsAsCustomer()
            ->with(['service', 'staff.user', 'status'])
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(function($booking) {
                return [
                    'type' => 'booking',
                    'action' => $booking->status->name,
                    'description' => "Booking for {$booking->service->name}",
                    'timestamp' => $booking->created_at,
                    'details' => [
                        'booking_id' => $booking->id,
                        'service' => $booking->service->name,
                        'staff' => $booking->staff->user->name,
                        'date' => $booking->start_time->format('M j, Y'),
                        'time' => $booking->start_time->format('g:i A')
                    ]
                ];
            });
    }

    public function bulkUpdateStatus(array $userIds, bool $isActive): int
    {
        return User::whereIn('id', $userIds)->update(['is_active' => $isActive]);
    }

    public function getUsersRequiringPasswordReset(int $days = 90): Collection
    {
        return User::where('password_changed_at', '<', now()->subDays($days))
            ->orWhereNull('password_changed_at')
            ->where('is_active', true)
            ->get();
    }

    public function getUserPreferences(int $userId): array
    {
        $user = User::findOrFail($userId);
        return $user->preferences ?? [];
    }

    public function updateUserPreferences(int $userId, array $preferences): bool
    {
        $user = User::findOrFail($userId);
        $currentPreferences = $user->preferences ?? [];
        $mergedPreferences = array_merge($currentPreferences, $preferences);

        return $user->update(['preferences' => $mergedPreferences]);
    }

    public function getByPreference(string $key, $value): Collection
    {
        return User::whereJsonContains("preferences->{$key}", $value)
            ->where('is_active', true)
            ->get();
    }

    private function calculateLoyaltyTier(float $totalSpent, int $completedBookings): string
    {
        if ($totalSpent >= 1000 && $completedBookings >= 20) {
            return 'platinum';
        } elseif ($totalSpent >= 500 && $completedBookings >= 10) {
            return 'gold';
        } elseif ($totalSpent >= 200 && $completedBookings >= 5) {
            return 'silver';
        } else {
            return 'bronze';
        }
    }
}