<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'movie_id',
        'studio_id',
        'date',
        'showtime',
        'price_weekday',
        'price_weekend'
    ];

    protected $casts = [
        'date' => 'date',
    ];

    // ✅ TAMBAHKAN METHOD INI
    public function getCurrentPrice()
    {
        // Cek apakah hari ini weekend (Sabtu = 6, Minggu = 0)
        $dayOfWeek = Carbon::parse($this->date)->dayOfWeek;
        $isWeekend = ($dayOfWeek == 0 || $dayOfWeek == 6); // 0 = Sunday, 6 = Saturday

        return $isWeekend ? $this->price_weekend : $this->price_weekday;
    }

    // Scope untuk showtime yang masih available (belum lewat)
    public function scopeAvailable($query)
    {
        $now = Carbon::now();

        return $query->where(function($q) use ($now) {
            // Jika tanggal sama dengan hari ini, cek waktu showtime
            $q->where('date', '>', $now->toDateString())
              ->orWhere(function($q2) use ($now) {
                  $q2->where('date', '=', $now->toDateString())
                     ->where('showtime', '>', $now->format('H:i:s'));
              });
        });
    }

    // Scope untuk showtime yang sudah lewat
    public function scopeExpired($query)
    {
        $now = Carbon::now();

        return $query->where(function($q) use ($now) {
            $q->where('date', '<', $now->toDateString())
              ->orWhere(function($q2) use ($now) {
                  $q2->where('date', '=', $now->toDateString())
                     ->where('showtime', '<=', $now->format('H:i:s'));
              });
        });
    }

    // Scope future only (existing)
    public function scopeFutureOnly($query)
    {
        return $this->scopeAvailable($query);
    }

    // Method untuk mengecek apakah showtime masih available
    public function isAvailable()
    {
        $now = Carbon::now();
        $scheduleDateTime = Carbon::createFromFormat('Y-m-d H:i:s', $this->date->format('Y-m-d') . ' ' . $this->showtime);

        return $scheduleDateTime->gt($now);
    }

    // Method untuk mendapatkan datetime schedule
    public function getScheduleDateTimeAttribute()
    {
        return Carbon::createFromFormat('Y-m-d H:i:s', $this->date->format('Y-m-d') . ' ' . $this->showtime);
    }

    // Relations
    public function movie()
    {
        return $this->belongsTo(Movie::class);
    }

    public function studio()
    {
        return $this->belongsTo(Studio::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
