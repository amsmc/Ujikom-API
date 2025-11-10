<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Ticket;
use Illuminate\Support\Facades\Log;

class TicketController extends Controller
{
    public function myTickets(Request $request)
    {
        try {
            $user = $request->user();
            $status = $request->query('status', 'active');

            $query = Ticket::with([
                'booking.schedule.movie',
                'booking.schedule.studio',
                'booking.bookingSeats.seat',
                'booking.invoice'
            ])
            ->whereHas('booking', function($q) use ($user) {
                $q->where('user_id', $user->id);
            });

            if ($status) {
                $query->where('status', $status);
            }

            $tickets = $query->orderBy('created_at', 'desc')->get();

            $transformedTickets = $tickets->map(function($ticket) {
                // ✅ Add null checks
                $booking = $ticket->booking;
                if (!$booking) {
                    Log::warning('Ticket has no booking:', ['ticket_id' => $ticket->id]);
                    return null;
                }

                $schedule = $booking->schedule;
                if (!$schedule) {
                    Log::warning('Booking has no schedule:', ['booking_id' => $booking->id]);
                    return null;
                }

                $movie = $schedule->movie;
                if (!$movie) {
                    Log::warning('Schedule has no movie:', ['schedule_id' => $schedule->id]);
                    return null;
                }

                return [
                    'id' => $ticket->ticket_number,
                    'movieTitle' => $movie->title ?? 'Unknown Movie',
                    'theater' => 'GGCinema',
                    'screen' => $schedule->studio->name ?? 'Studio', // ✅ Add null coalescing
                    'showtime' => $schedule->date . ' ' . $schedule->showtime,
                    'seats' => $booking->bookingSeats->map(function($bs) {
                        return $bs->seat ? $bs->seat->row_label . $bs->seat->seat_number : 'N/A';
                    })->filter()->toArray(), // ✅ Filter out null values
                    'bookingId' => 'BK-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT),
                    'qrCode' => $ticket->qr_code ?? '',
                    'image' => $movie->poster ?? $movie->image_url ?? null,
                    'duration' => $this->formatDuration($movie->duration ?? 0),
                    'genre' => $movie->genre ?? 'N/A',
                    'status' => $ticket->status,
                    'validUntil' => $ticket->valid_until,
                    'usedAt' => $ticket->used_at
                ];
            })->filter(); // ✅ Remove null items

            return response()->json([
                'status' => 'success',
                'data' => $transformedTickets->values() // ✅ Reset array keys
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch tickets:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch tickets: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show($ticketNumber, Request $request)
    {
        try {
            $user = $request->user();

            $ticket = Ticket::with([
                'booking.schedule.movie',
                'booking.schedule.studio',
                'booking.bookingSeats.seat',
                'booking.invoice',
                'booking.user'
            ])
            ->where('ticket_number', $ticketNumber)
            ->whereHas('booking', function($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->firstOrFail();

            // ✅ Add null checks
            $booking = $ticket->booking;
            $schedule = $booking->schedule ?? null;
            $movie = $schedule->movie ?? null;

            if (!$booking || !$schedule || !$movie) {
                throw new \Exception('Incomplete ticket data');
            }

            $ticketData = [
                'ticket_number' => $ticket->ticket_number,
                'status' => $ticket->status,
                'qr_code' => $ticket->qr_code,
                'valid_until' => $ticket->valid_until,
                'used_at' => $ticket->used_at,
                'movie' => [
                    'title' => $movie->title,
                    'poster' => $movie->poster,
                    'duration' => $movie->duration,
                    'genre' => $movie->genre,
                ],
                'schedule' => [
                    'date' => $schedule->date,
                    'showtime' => $schedule->showtime,
                    'studio' => $schedule->studio->name ?? 'Studio',
                ],
                'seats' => $booking->bookingSeats->map(function($bs) {
                    if (!$bs->seat) return null;
                    return [
                        'row' => $bs->seat->row_label,
                        'number' => $bs->seat->seat_number,
                        'type' => $bs->seat->type
                    ];
                })->filter()->values(),
                'booking' => [
                    'id' => $booking->id,
                    'booking_code' => 'BK-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT),
                    'created_at' => $booking->created_at,
                ],
                'user' => [
                    'name' => $booking->user->name ?? 'Guest',
                    'email' => $booking->user->email ?? 'N/A',
                ]
            ];

            return response()->json([
                'status' => 'success',
                'data' => $ticketData
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch ticket detail:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Ticket not found'
            ], 404);
        }
    }

    public function verifyTicket(Request $request, $ticketNumber)
    {
        try {
            $ticket = Ticket::with(['booking.schedule'])
                ->where('ticket_number', $ticketNumber)
                ->firstOrFail();

            $isValid = $ticket->isValid();
            $message = $isValid ? 'Ticket is valid' : 'Ticket is invalid or expired';

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => [
                    'ticket_number' => $ticket->ticket_number,
                    'is_valid' => $isValid,
                    'ticket_status' => $ticket->status,
                    'valid_until' => $ticket->valid_until,
                    'booking_status' => $ticket->booking->status ?? 'unknown'
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ticket not found'
            ], 404);
        }
    }

    public function scanTicket(Request $request, $ticketNumber)
    {
        try {
            $ticket = Ticket::where('ticket_number', $ticketNumber)->firstOrFail();

            if (!$ticket->isValid()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Ticket is not valid or already used'
                ], 400);
            }

            $ticket->markAsUsed();

            return response()->json([
                'status' => 'success',
                'message' => 'Ticket scanned successfully',
                'data' => $ticket
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to scan ticket'
            ], 500);
        }
    }

    private function formatDuration($minutes)
    {
        if (!$minutes) return 'N/A';
        $hours = floor($minutes / 60);
        $mins = $minutes % 60;
        return "{$hours}h {$mins}m";
    }
}
