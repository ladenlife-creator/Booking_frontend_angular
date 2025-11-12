<?php

namespace App\Models\V1\Review;

use App\Models\V1\Traits\Tenantable;
use App\Models\V1\Staff\Staff;
use App\Models\V1\User\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    use HasFactory, Tenantable;

    protected $fillable = [
        'tenant_id',
        'staff_id',
        'user_id',
        'rating',
        'comment',
        'is_verified',
        'is_public',
        'response',
        'response_date',
    ];

    protected $casts = [
        'rating' => 'integer',
        'is_verified' => 'boolean',
        'is_public' => 'boolean',
        'response_date' => 'datetime',
    ];

    protected $attributes = [
        'is_verified' => false,
        'is_public' => true,
    ];

    // Relationships
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Scopes
    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopeByRating($query, $rating)
    {
        return $query->where('rating', $rating);
    }

    public function scopeByStaff($query, $staffId)
    {
        return $query->where('staff_id', $staffId);
    }

    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    // Helper methods
    public function isVerified(): bool
    {
        return $this->is_verified;
    }

    public function isPublic(): bool
    {
        return $this->is_public;
    }

    public function hasResponse(): bool
    {
        return !empty($this->response);
    }

    public function addResponse(string $response): self
    {
        $this->response = $response;
        $this->response_date = now();
        $this->save();
        return $this;
    }

    public function verify(): self
    {
        $this->is_verified = true;
        $this->save();
        return $this;
    }

    public function makePrivate(): self
    {
        $this->is_public = false;
        $this->save();
        return $this;
    }

    public function makePublic(): self
    {
        $this->is_public = true;
        $this->save();
        return $this;
    }
}
