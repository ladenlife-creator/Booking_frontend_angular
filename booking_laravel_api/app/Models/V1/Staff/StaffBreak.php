<?php

namespace App\Models\V1\Staff;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffBreak extends Model
{
    protected $fillable = [
        'staff_id',
        'date',
        'start_time',
        'end_time',
        'type',
        'notes'
    ];

    protected $casts = [
        'date' => 'date'
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}