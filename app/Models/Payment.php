<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'booking_id',
        'order_id',
        'transaction_id', // ✅ tambahkan
        'gross_amount',
        'status',
        'snap_token',
        'payment_type', // ✅ tambahkan
        'paid_at', // ✅ tambahkan
        'midtrans_response' // ✅ tambahkan
    ];

    protected $casts = [
        'gross_amount' => 'decimal:2',
        'paid_at' => 'datetime', // ✅ tambahkan
        'midtrans_response' => 'array' // ✅ optional, untuk auto parse JSON
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }
}
