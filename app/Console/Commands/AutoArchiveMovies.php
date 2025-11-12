<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Movie;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AutoArchiveMovies extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'movies:auto-archive {--dry-run : Show what would be archived without making changes}';

    /**
     * The console command description.
     */
    protected $description = 'Automatically archive movies and clean up past schedules';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->info('🔍 DRY RUN MODE - No changes will be made');
        }

        $this->info('🎬 Starting auto-archive process...');

        $archivedMovies = $this->archiveMovies($isDryRun);
        $deletedSchedules = $this->cleanupPastSchedules($isDryRun);

        $this->newLine();
        $this->info("✅ Process completed!");
        $this->info("📁 Movies archived: {$archivedMovies}");
        $this->info("🗑️  Past schedules cleaned: {$deletedSchedules}");

        return Command::SUCCESS;
    }

    /**
     * Archive movies that have no future schedules
     */
    private function archiveMovies($isDryRun = false)
    {
        $now = Carbon::now();
        $archivedCount = 0;

        $this->info('🔍 Checking movies for archival...');

        $playingMovies = Movie::where('status', 'playing_now')->get();

        if ($playingMovies->isEmpty()) {
            $this->warn('No movies with "playing_now" status found.');
            return 0;
        }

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
                if ($isDryRun) {
                    $this->line("  📦 Would archive: {$movie->title}");
                } else {
                    $movie->update(['status' => 'archived']);
                    $this->line("  📦 Archived: {$movie->title}");
                }
                $archivedCount++;
            }
        }

        if ($archivedCount === 0) {
            $this->info('  ✨ No movies need archiving.');
        }

        return $archivedCount;
    }

    /**
     * Clean up past schedules without active bookings
     */
    private function cleanupPastSchedules($isDryRun = false)
    {
        $now = Carbon::now();
        $deletedCount = 0;

        $this->info('🧹 Cleaning up past schedules...');

        $pastSchedules = Schedule::where(function($query) use ($now) {
            $query->where('date', '<', $now->toDateString())
                  ->orWhere(function($q) use ($now) {
                      $q->where('date', '=', $now->toDateString())
                        ->where('showtime', '<', $now->toTimeString());
                  });
        })->get();

        if ($pastSchedules->isEmpty()) {
            $this->info('  ✨ No past schedules found.');
            return 0;
        }

        foreach ($pastSchedules as $schedule) {
            $hasActiveBookings = DB::table('bookings')
                ->where('schedule_id', $schedule->id)
                ->whereIn('status', ['pending', 'paid'])
                ->exists();

            if (!$hasActiveBookings) {
                if ($isDryRun) {
                    $this->line("  🗑️  Would delete schedule: {$schedule->date} {$schedule->showtime}");
                } else {
                    $schedule->delete();
                    $this->line("  🗑️  Deleted schedule: {$schedule->date} {$schedule->showtime}");
                }
                $deletedCount++;
            } else {
                $this->line("  ⚠️  Keeping schedule {$schedule->date} {$schedule->showtime} (has active bookings)");
            }
        }

        return $deletedCount;
    }
}
