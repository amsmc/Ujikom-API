<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Seat extends Model
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'studio_id',
        'row_label',
        'seat_number'
    ];
    public function studio()
    {
        return $this->belongsTo(Studio::class);
    }

    public function bookingSeats()
    {
        return $this->hasMany(Booking_seat::class);
    }
}
