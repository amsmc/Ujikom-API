<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Movie;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class AutoArchiveMoviesMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // Run only once per hour using cache
        $cacheKey = 'auto_archive_last_run';
        $lastRun = Cache::get($cacheKey);
        
        if (!$lastRun || Carbon::parse($lastRun)->diffInMinutes(now()) >= 60) {
            try {
                $this->autoArchive();
                Cache::put($cacheKey, now(), now()->addHour());
            } catch (\Exception $e) {
                Log::error('Auto-archive middleware failed:', [
                    'error' => $e->getMessage()
                ]);
            }
        }

        return $next($request);
    }

    private function autoArchive()
    {
        $now = Carbon::now();

        // Delete past schedules without active bookings
        $pastSchedules = Schedule::where(function($query) use ($now) {
            $query->where('date', '<', $now->toDateString())
                  ->orWhere(function($q) use ($now) {
                      $q->where('date', '=', $now->toDateString())
                        ->where('showtime', '<', $now->toTimeString());
                  });
        })->get();

        foreach ($pastSchedules as $schedule) {
            $hasActiveBookings = DB::table('bookings')
                ->where('schedule_id', $schedule->id)
                ->whereIn('status', ['pending', 'paid'])
                ->exists();

            if (!$hasActiveBookings) {
                $schedule->delete();
            }
        }

        // Archive movies without future schedules
        $playingMovies = Movie::where('status', 'playing_now')->get();

        foreach ($playingMovies as $movie) {
            $hasFutureSchedules = Schedule::where('movie_id', $movie->id)
                ->where(function($query) use ($now) {
                    $query->where('date', '>', $now->toDateString())
                          ->orWhere(function($q) use ($now) {
                              $q->where('date', '=', $now->toDateString())
                                ->where('showtime', '>=', $now->toTimeString());
                          });
                })
                ->exists();

            if (!$hasFutureSchedules) {
                $movie->update(['status' => 'archived']);
            }
        }
    }
}