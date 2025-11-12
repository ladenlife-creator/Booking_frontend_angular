<?php

namespace App\Models\V1\Service;

use App\Models\V1\Tenant\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\V1\Traits\Tenantable;

class ServiceCategory extends Model
{
    use HasFactory, Tenantable;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'color_hex',
        'icon',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
        'color_hex' => '#0066CC',
    ];

    // Relationships
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function activeServices(): HasMany
    {
        return $this->services()->where('is_active', true);
    }


    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrderBySortOrder($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    // Methods
    public function getDisplayName(): string
    {
        return $this->name;
    }

    public function getColorHex(): string
    {
        return $this->color_hex;
    }

    public function getServicesCount(): int
    {
        return $this->services()->count();
    }

    public function getActiveServicesCount(): int
    {
        return $this->activeServices()->count();
    }

    public function hasServices(): bool
    {
        return $this->getServicesCount() > 0;
    }

    public function hasActiveServices(): bool
    {
        return $this->getActiveServicesCount() > 0;
    }

    public function canBeDeleted(): bool
    {
        return !$this->hasServices();
    }

    public function getAverageServicePrice(): float
    {
        return $this->activeServices()->avg('price') ?: 0;
    }

    public function getPriceRange(): array
    {
        $services = $this->activeServices();

        return [
            'min' => $services->min('price') ?: 0,
            'max' => $services->max('price') ?: 0,
        ];
    }

    public function getFormattedPriceRange(): string
    {
        $range = $this->getPriceRange();

        if ($range['min'] === $range['max']) {
            return '$' . number_format($range['min'], 2);
        }

        return '$' . number_format($range['min'], 2) . ' - $' . number_format($range['max'], 2);
    }

    public function getIconClass(): string
    {
        return $this->icon ?: 'service';
    }

    public function getCssClasses(): string
    {
        return "bg-opacity-10 text-opacity-90 border-opacity-20";
    }

    public function getInlineStyles(): string
    {
        return "background-color: {$this->color_hex}20; color: {$this->color_hex}; border-color: {$this->color_hex}40;";
    }

    public function getMostPopularService(): ?Service
    {
        return $this->services()
            ->withCount('bookings')
            ->orderBy('bookings_count', 'desc')
            ->first();
    }

    public function getRecentlyAddedServices(int $limit = 5): \Illuminate\Database\Eloquent\Collection
    {
        return $this->services()
            ->active()
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    public function getHighestRatedService(): ?Service
    {
        // This would require a rating system
        // For now, return the most popular service
        return $this->getMostPopularService();
    }

    public function getCategoryStats(): array
    {
        $services = $this->activeServices;

        return [
            'total_services' => $services->count(),
            'average_price' => $this->getAverageServicePrice(),
            'price_range' => $this->getPriceRange(),
            'average_duration' => $services->avg('duration') ?: 0,
            'total_bookings' => $services->sum(function($service) {
                return $service->bookings()->count();
            }),
            'total_revenue' => $services->sum(function($service) {
                return $service->bookings()->whereHas('status', function($q) {
                    $q->where('slug', 'completed');
                })->sum('price');
            }),
        ];
    }

    public function getBusinessTypeCompatibility(): array
    {
        // Define which business types this category is suitable for
        $compatibilityMap = [
            'Hair Services' => ['salon'],
            'Nail Services' => ['salon'],
            'Skin Care' => ['salon', 'clinic'],
            'Spa Services' => ['salon'],
            'Medical Services' => ['clinic'],
            'Consultation' => ['clinic', 'office'],
            'Meeting Rooms' => ['office'],
            'Fitness Classes' => ['fitness'],
            'Personal Training' => ['fitness'],
            'Table Reservations' => ['restaurant'],
        ];

        return $compatibilityMap[$this->name] ?? ['other'];
    }

    public function isCompatibleWithBusinessType(string $businessType): bool
    {
        return in_array($businessType, $this->getBusinessTypeCompatibility());
    }

    public function getRecommendedServices(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->services()
            ->active()
            ->orderByPopularity()
            ->limit(3)
            ->get();
    }

    public function duplicate(string $newName = null): self
    {
        $newCategory = $this->replicate();
        $newCategory->name = $newName ?: $this->name . ' (Copy)';
        $newCategory->save();

        // Optionally duplicate services as well
        foreach ($this->services as $service) {
            $newService = $service->replicate();
            $newService->service_category_id = $newCategory->id;
            $newService->name = $service->name . ' (Copy)';
            $newService->save();
        }

        return $newCategory;
    }

    // Static methods
    public static function getDefaultCategories(): array
    {
        return [
            [
                'name' => 'Hair Services',
                'color_hex' => '#FF6B6B',
                'icon' => 'scissors',
                'sort_order' => 1
            ],
            [
                'name' => 'Nail Services',
                'color_hex' => '#4ECDC4',
                'icon' => 'hand',
                'sort_order' => 2
            ],
            [
                'name' => 'Skin Care',
                'color_hex' => '#45B7D1',
                'icon' => 'droplet',
                'sort_order' => 3
            ],
            [
                'name' => 'Spa Services',
                'color_hex' => '#96CEB4',
                'icon' => 'flower',
                'sort_order' => 4
            ],
        ];
    }

    public static function createDefaultCategories(int $tenantId): \Illuminate\Database\Eloquent\Collection
    {
        $categories = collect();

        foreach (static::getDefaultCategories() as $categoryData) {
            $categoryData['tenant_id'] = $tenantId;
            $categories->push(static::create($categoryData));
        }

        return $categories;
    }

    public static function getPopularCategories(int $limit = 5): \Illuminate\Database\Eloquent\Collection
    {
        return static::withCount(['services' => function($q) {
            $q->active();
        }])
        ->active()
        ->orderBy('services_count', 'desc')
        ->limit($limit)
        ->get();
    }

    public static function getByBusinessType(string $businessType): \Illuminate\Database\Eloquent\Collection
    {
        return static::active()
            ->get()
            ->filter(function($category) use ($businessType) {
                return $category->isCompatibleWithBusinessType($businessType);
            });
    }
}