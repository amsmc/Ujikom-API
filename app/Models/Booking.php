<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $fillable = [
        'user_id',
        'schedule_id',
        'status'
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_PAID = 'confirmed';
    const STATUS_CANCELLED = 'canceled';

    public function ticket()
{
    return $this->hasOne(Ticket::class);
}

public function schedule()
{
    return $this->belongsTo(Schedule::class);
}

public function bookingSeats()
{
    return $this->hasMany(Booking_seat::class);
}

public function invoice()
{
    return $this->hasOne(Invoice::class);
}

public function payment()
{
    return $this->hasOne(Payment::class);
}

public function user()
{
    return $this->belongsTo(User::class);
}
}
