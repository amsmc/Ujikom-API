<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'ticket_number',
        'qr_code',
        'status',
        'valid_until',
        'used_at'
    ];

    protected $casts = [
        'valid_until' => 'datetime',
        'used_at' => 'datetime',
    ];

    // ✅ Use typed relationship
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function isValid()
    {
        return $this->status === 'active' &&
               (!$this->valid_until || $this->valid_until->isFuture());
    }

    public function markAsUsed()
    {
        $this->update([
            'status' => 'used',
            'used_at' => now()
        ]);
    }

    public function cancel()
    {
        $this->update(['status' => 'cancelled']);
    }

    // ✅ Add accessor for safe data access
    public function getMovieTitleAttribute()
    {
        return $this->booking?->schedule?->movie?->title ?? 'Unknown Movie';
    }

    public function getStudioNameAttribute()
    {
        return $this->booking?->schedule?->studio?->name ?? 'Studio';
    }
}
