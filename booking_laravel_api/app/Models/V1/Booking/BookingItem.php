<?php
namespace App\Models\V1\Booking;

use App\Models\V1\Traits\Tenantable;
use App\Models\V1\Service\Service;
use App\Models\V1\Staff\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingItem extends Model
{
    use Tenantable;

    protected $fillable = [
        'tenant_id',
        'booking_id',
        'service_id',
        'staff_id',
        'quantity',
        'unit_price',
        'total_price',
        'duration',
        'notes'
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'total_price' => 'decimal:2',
        'duration' => 'integer'
    ];

    // Relationships
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    // Helper methods
    public function calculateTotal(): float
    {
        return $this->unit_price * $this->quantity;
    }

    public function getTotalDuration(): int
    {
        return $this->duration * $this->quantity;
    }
}