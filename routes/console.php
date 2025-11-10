<?php

use Illuminate\Support\Facades\Schedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// ✅ Auto Archive Movies & Schedules
Schedule::command('movies:auto-archive')
    ->hourly() // Jalankan setiap jam
    ->withoutOverlapping() // Prevent duplicate runs
    ->runInBackground() // Run in background
    ->onSuccess(function () {
        Log::info('Auto-archive completed successfully');
    })
    ->onFailure(function () {
        Log::error('Auto-archive failed');
    });

// Alternative schedules (pilih salah satu):

// Setiap 30 menit
// Schedule::command('movies:auto-archive')->everyThirtyMinutes();

// Setiap hari jam 00:00
// Schedule::command('movies:auto-archive')->dailyAt('00:00');

// Setiap 6 jam
// Schedule::command('movies:auto-archive')->everySixHours();

// Setiap hari jam 01:00 dan 13:00
// Schedule::command('movies:auto-archive')->twiceDaily(1, 13);