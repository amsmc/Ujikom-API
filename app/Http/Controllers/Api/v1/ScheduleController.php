<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ScheduleController extends Controller
{
   public function getByMovie($movieId, Request $request)
{
    try {
        $date = $request->query('date');

        $query = Schedule::with(['studio', 'movie'])
            ->where('movie_id', $movieId);

        if ($date) {
            // Jika ada filter tanggal spesifik, tetap tampilkan semua jadwal di tanggal tersebut
            // tapi beri flag untuk yang sudah expired
            $query->whereDate('date', $date);
        } else {
            // Default: hanya tampilkan jadwal yang masih available
            $query->available();
        }

        $schedules = $query->orderBy('date')
            ->orderBy('showtime')
            ->get();

        // Tambahkan flag is_available untuk setiap schedule
        $schedules->each(function($schedule) {
            $schedule->is_available = $schedule->isAvailable();
        });

        return response()->json([
            'status' => 'success',
            'data' => $schedules
        ]);

    } catch (\Exception $e) {
        Log::error('Failed to fetch schedules:', ['error' => $e->getMessage()]);
        return response()->json([
            'status' => 'error',
            'message' => 'Failed to fetch schedules: ' . $e->getMessage()
        ], 500);
    }
}

    public function show($id)
    {
        try {
            $schedule = Schedule::with(['studio.seats', 'movie'])->findOrFail($id);

            $bookedSeats = DB::table('booking_seats')
                ->join('bookings', 'booking_seats.booking_id', '=', 'bookings.id')
                ->where('bookings.schedule_id', $id)
                ->whereIn('bookings.status', ['pending', 'paid'])
                ->pluck('booking_seats.seat_id')
                ->toArray();

            $schedule->studio->seats->each(function($seat) use ($bookedSeats) {
                $seat->is_booked = in_array($seat->id, $bookedSeats);
            });

            return response()->json([
                'status' => 'success',
                'data' => $schedule
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch schedule detail:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Schedule not found'
            ], 404);
        }
    }

    public function getAvailableSeats($scheduleId)
    {
        try {
            $schedule = Schedule::with('studio.seats')->findOrFail($scheduleId);

            // Get booked seat IDs
            $bookedSeats = DB::table('booking_seats')
                ->join('bookings', 'booking_seats.booking_id', '=', 'bookings.id')
                ->where('bookings.schedule_id', $scheduleId)
                ->whereIn('bookings.status', ['pending', 'paid'])
                ->pluck('booking_seats.seat_id')
                ->toArray();

            // Map seats with booking status
            $seats = $schedule->studio->seats->map(function($seat) use ($bookedSeats) {
                return [
                    'id' => $seat->id,
                    'row_label' => $seat->row_label,
                    'seat_number' => $seat->seat_number,
                    'type' => $seat->type ?? 'regular',
                    'is_booked' => in_array($seat->id, $bookedSeats)
                ];
            })->values(); // ← Important: reset array keys

            return response()->json([
                'status' => 'success',
                'data' => $seats, // ← Direct array of seats
                'meta' => [
                    'schedule_id' => $scheduleId,
                    'studio_name' => $schedule->studio->name,
                    'total_seats' => $seats->count(),
                    'available_seats' => $seats->where('is_booked', false)->count(),
                    'booked_seats' => count($bookedSeats)
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch available seats:', [
                'schedule_id' => $scheduleId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch seats: ' . $e->getMessage()
            ], 500);
        }
    }
}
