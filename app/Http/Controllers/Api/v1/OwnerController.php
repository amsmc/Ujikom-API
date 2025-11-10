<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Movie;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OwnerController extends Controller
{
    public function getRevenue(Request $request)
    {
        try {
            $period = $request->get('period', 'month');
            $startDate = $request->get('start_date');
            $endDate = $request->get('end_date');

            // ✅ Query dari invoices, join dengan bookings untuk filter status
            $query = Invoice::join('bookings', 'invoices.booking_id', '=', 'bookings.id')
                ->where('bookings.status', 'paid');

            // Set date range based on period
            if ($startDate && $endDate) {
                $query->whereBetween('invoices.created_at', [$startDate, $endDate]);
            } else {
                switch ($period) {
                    case 'day':
                        $query->whereDate('invoices.created_at', Carbon::today());
                        break;
                    case 'week':
                        $query->whereBetween('invoices.created_at', [
                            Carbon::now()->startOfWeek(),
                            Carbon::now()->endOfWeek()
                        ]);
                        break;
                    case 'month':
                        $query->whereMonth('invoices.created_at', Carbon::now()->month)
                              ->whereYear('invoices.created_at', Carbon::now()->year);
                        break;
                    case 'year':
                        $query->whereYear('invoices.created_at', Carbon::now()->year);
                        break;
                }
            }

            // ✅ Ambil dari invoices.total_amount
            $totalRevenue = $query->sum('invoices.total_amount');
            $totalBookings = $query->distinct('invoices.booking_id')->count('invoices.booking_id');

            // ✅ Hitung total tickets dari booking_seats
            $bookingIds = $query->pluck('invoices.booking_id');
            $totalTickets = DB::table('booking_seats')
                ->whereIn('booking_id', $bookingIds)
                ->count();

            return response()->json([
                'status' => 'success',
                'data' => [
                    'total_revenue' => (float) $totalRevenue,
                    'total_bookings' => $totalBookings,
                    'total_tickets' => $totalTickets,
                    'period' => $period,
                    'date_range' => [
                        'start' => $startDate ?: $this->getPeriodStart($period),
                        'end' => $endDate ?: $this->getPeriodEnd($period)
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Owner Revenue Error: ' . $e->getMessage());
            Log::error($e->getTraceAsString());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch revenue data',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    public function getRevenueByMovie(Request $request)
    {
        try {
            $period = $request->get('period', 'month');

            // ✅ Query dari invoices dengan join
            $query = Invoice::join('bookings', 'invoices.booking_id', '=', 'bookings.id')
                ->join('schedules', 'bookings.schedule_id', '=', 'schedules.id')
                ->join('movies', 'schedules.movie_id', '=', 'movies.id')
                ->where('bookings.status', 'paid');

            switch ($period) {
                case 'day':
                    $query->whereDate('invoices.created_at', Carbon::today());
                    break;
                case 'week':
                    $query->whereBetween('invoices.created_at', [
                        Carbon::now()->startOfWeek(),
                        Carbon::now()->endOfWeek()
                    ]);
                    break;
                case 'month':
                    $query->whereMonth('invoices.created_at', Carbon::now()->month)
                          ->whereYear('invoices.created_at', Carbon::now()->year);
                    break;
                case 'year':
                    $query->whereYear('invoices.created_at', Carbon::now()->year);
                    break;
            }

            $revenueByMovie = $query->select(
                    'movies.title as movie_title',
                    DB::raw('SUM(invoices.total_amount) as total_revenue'),
                    DB::raw('COUNT(DISTINCT invoices.booking_id) as total_bookings'),
                    DB::raw('(SELECT COUNT(*) FROM booking_seats WHERE booking_id IN (
                        SELECT id FROM bookings WHERE schedule_id IN (
                            SELECT id FROM schedules WHERE movie_id = movies.id
                        ) AND status = "paid"
                    )) as total_tickets')
                )
                ->groupBy('movies.id', 'movies.title')
                ->orderByDesc('total_revenue')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => $revenueByMovie
            ]);

        } catch (\Exception $e) {
            Log::error('Owner Revenue By Movie Error: ' . $e->getMessage());
            Log::error($e->getTraceAsString());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch movie revenue data',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    public function getDailyRevenue(Request $request)
    {
        try {
            $days = $request->get('days', 30);

            // ✅ Query dari invoices
            $dailyRevenue = Invoice::join('bookings', 'invoices.booking_id', '=', 'bookings.id')
                ->where('bookings.status', 'paid')
                ->where('invoices.created_at', '>=', Carbon::now()->subDays($days))
                ->select(
                    DB::raw('DATE(invoices.created_at) as date'),
                    DB::raw('SUM(invoices.total_amount) as revenue'),
                    DB::raw('COUNT(DISTINCT invoices.booking_id) as bookings')
                )
                ->groupBy('date')
                ->orderBy('date')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => $dailyRevenue
            ]);

        } catch (\Exception $e) {
            Log::error('Owner Daily Revenue Error: ' . $e->getMessage());
            Log::error($e->getTraceAsString());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch daily revenue data',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    private function getPeriodStart($period)
    {
        switch ($period) {
            case 'day':
                return Carbon::today()->toDateString();
            case 'week':
                return Carbon::now()->startOfWeek()->toDateString();
            case 'month':
                return Carbon::now()->startOfMonth()->toDateString();
            case 'year':
                return Carbon::now()->startOfYear()->toDateString();
            default:
                return Carbon::now()->startOfMonth()->toDateString();
        }
    }

    private function getPeriodEnd($period)
    {
        switch ($period) {
            case 'day':
                return Carbon::today()->toDateString();
            case 'week':
                return Carbon::now()->endOfWeek()->toDateString();
            case 'month':
                return Carbon::now()->endOfMonth()->toDateString();
            case 'year':
                return Carbon::now()->endOfYear()->toDateString();
            default:
                return Carbon::now()->endOfMonth()->toDateString();
        }
    }
}
