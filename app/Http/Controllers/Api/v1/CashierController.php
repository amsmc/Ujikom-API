<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Ticket;
use App\Models\Booking;
use App\Models\Booking_seat;
use App\Models\Schedule;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class CashierController extends Controller
{
    /**
     * Create offline booking by cashier
     */
    public function createOfflineBooking(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'schedule_id' => 'required|exists:schedules,id',
            'seat_ids' => 'required|array|min:1',
            'seat_ids.*' => 'required|exists:seats,id',
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:20',
            'payment_method' => 'required|in:cash,debit,credit'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $cashier = $request->user(); // Kasir yang login
            $scheduleId = $request->schedule_id;
            $seatIds = $request->seat_ids;
            $customerName = $request->customer_name;
            $customerPhone = $request->customer_phone;
            $paymentMethod = $request->payment_method;

            // Cek apakah kursi sudah dipesan
            $bookedSeats = DB::table('booking_seats')
                ->join('bookings', 'booking_seats.booking_id', '=', 'bookings.id')
                ->where('bookings.schedule_id', $scheduleId)
                ->whereIn('bookings.status', ['pending', 'paid'])
                ->whereIn('booking_seats.seat_id', $seatIds)
                ->pluck('booking_seats.seat_id')
                ->toArray();

            if (count($bookedSeats) > 0) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Beberapa kursi sudah dipesan',
                    'booked_seats' => $bookedSeats
                ], 400);
            }

            // Cek apakah schedule masih available
            $schedule = Schedule::with('movie')->find($scheduleId);
            
            $now = Carbon::now();
            $scheduleDate = Carbon::parse($schedule->date);
            $showtime = Carbon::parse($schedule->showtime);
            $scheduleDateTime = Carbon::create(
                $scheduleDate->year,
                $scheduleDate->month,
                $scheduleDate->day,
                $showtime->hour,
                $showtime->minute
            );

            if ($scheduleDateTime <= $now) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Showtime sudah lewat atau tidak tersedia'
                ], 400);
            }

            // Buat booking dengan user_id kasir (offline booking)
            // Simpan info customer di notes
            $booking = Booking::create([
                'user_id' => $cashier->id, // Gunakan ID kasir yang login
                'schedule_id' => $scheduleId,
                'status' => 'paid', // Langsung paid karena bayar cash
                'notes' => json_encode([
                    'customer_name' => $customerName,
                    'customer_phone' => $customerPhone,
                    'cashier_id' => $cashier->id,
                    'cashier_name' => $cashier->name,
                    'payment_method' => $paymentMethod,
                    'booking_type' => 'offline'
                ])
            ]);

            // Simpan seat yang dipesan
            foreach ($seatIds as $seatId) {
                Booking_seat::create([
                    'booking_id' => $booking->id,
                    'seat_id' => $seatId
                ]);
            }

            // Hitung total harga
            $pricePerSeat = $schedule->getCurrentPrice();
            $totalAmount = $pricePerSeat * count($seatIds);

            // Generate order ID
            $orderId = 'CASH-' . date('Ymd') . '-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT);

            // Create Payment record
            $payment = Payment::create([
                'booking_id' => $booking->id,
                'order_id' => $orderId,
                'gross_amount' => $totalAmount,
                'status' => 'settlement', // Langsung settlement
                'payment_type' => 'cash',
                'transaction_time' => Carbon::now(),
                'settlement_time' => Carbon::now()
            ]);

            // Generate invoice
            $invoiceNumber = 'INV-' . date('Ymd') . '-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT);

            $invoice = Invoice::create([
                'booking_id' => $booking->id,
                'payment_id' => $payment->id,
                'invoice_number' => $invoiceNumber,
                'invoice_date' => now(),
                'total_amount' => $totalAmount
            ]);

            // Load schedule relation before generating ticket
            $booking->load('schedule');

            // Generate ticket
            $ticket = $this->generateTicket($booking);

            DB::commit();

            // Load relationships untuk response
            $booking->load(['schedule.movie', 'schedule.studio', 'bookingSeats.seat']);

            Log::info('Offline booking created successfully:', [
                'booking_id' => $booking->id,
                'cashier_id' => $cashier->id,
                'customer_name' => $customerName,
                'ticket_number' => $ticket->ticket_number
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Offline booking created successfully',
                'data' => [
                    'booking' => $booking,
                    'invoice' => $invoice,
                    'payment' => $payment,
                    'ticket' => $ticket,
                    'customer' => [
                        'name' => $customerName,
                        'phone' => $customerPhone
                    ],
                    'total_amount' => $totalAmount,
                    'total_seats' => count($seatIds),
                    'price_per_seat' => $pricePerSeat
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Offline booking failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Booking failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate ticket (sama seperti di BookingController)
     */
    private function generateTicket($booking)
    {
        try {
            // Generate ticket number
            $ticketNumber = 'TKT-' . date('Ymd') . '-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT);

            // Generate QR Code data
            $qrCodeData = json_encode([
                'ticket_number' => $ticketNumber,
                'booking_id' => $booking->id,
                'booking_type' => 'offline',
                'generated_at' => now()->toIso8601String()
            ]);

            // Encode untuk URL
            $encodedData = urlencode($qrCodeData);

            // Generate QR Code URL menggunakan API gratis
            $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={$encodedData}";

            // Calculate valid_until (showtime + 3 hours)
            $schedule = $booking->schedule;

            if (!$schedule) {
                throw new \Exception('Schedule not found for booking ID: ' . $booking->id);
            }

            // Gunakan Carbon untuk parsing date dan time dengan benar
            $showDateTime = Carbon::parse($schedule->date)->format('Y-m-d') . ' ' . Carbon::parse($schedule->showtime)->format('H:i:s');
            $validUntil = Carbon::parse($showDateTime)->addHours(3);

            Log::info('Generating ticket:', [
                'schedule_date' => $schedule->date,
                'schedule_showtime' => $schedule->showtime,
                'combined_datetime' => $showDateTime,
                'valid_until' => $validUntil
            ]);

            // Create ticket
            $ticket = Ticket::create([
                'booking_id' => $booking->id,
                'ticket_number' => $ticketNumber,
                'qr_code' => $qrCodeUrl,
                'status' => 'active',
                'valid_until' => $validUntil
            ]);

            Log::info('Ticket generated successfully:', [
                'ticket_number' => $ticketNumber,
                'booking_id' => $booking->id
            ]);

            return $ticket;
        } catch (\Exception $e) {
            Log::error('Failed to generate ticket:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    public function verifyTicket(Request $request, $ticketNumber)
    {
        try {
            $ticket = Ticket::with([
                'booking.schedule.movie',
                'booking.schedule.studio',
                'booking.bookingSeats.seat',
                'booking.user'
            ])
            ->where('ticket_number', $ticketNumber)
            ->first();

            if (!$ticket) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Ticket not found'
                ], 404);
            }

            $booking = $ticket->booking;
            $schedule = $booking->schedule;
            $movie = $schedule->movie;

            // Check ticket validity
            $isValid = $ticket->status === 'active' && 
                      $booking->status === 'paid' &&
                      Carbon::now()->lte($ticket->valid_until);

            // Get customer info (handle offline booking)
            $customerInfo = null;
            $notes = json_decode($booking->notes, true);
            
            if ($notes && isset($notes['booking_type']) && $notes['booking_type'] === 'offline') {
                // Offline booking - ambil dari notes
                $customerInfo = [
                    'name' => $notes['customer_name'] ?? 'Guest',
                    'phone' => $notes['customer_phone'] ?? '-',
                    'type' => 'offline'
                ];
            } else {
                // Online booking - ambil dari user
                $customerInfo = [
                    'name' => $booking->user->name,
                    'email' => $booking->user->email,
                    'type' => 'online'
                ];
            }

            $ticketData = [
                'ticket_number' => $ticket->ticket_number,
                'is_valid' => $isValid,
                'status' => $ticket->status,
                'used_at' => $ticket->used_at,
                'valid_until' => $ticket->valid_until,
                'movie' => [
                    'title' => $movie->title,
                    'poster' => $movie->poster
                ],
                'schedule' => [
                    'date' => $schedule->date,
                    'showtime' => $schedule->showtime,
                    'studio' => $schedule->studio->name
                ],
                'seats' => $booking->bookingSeats->map(function($bs) {
                    return $bs->seat->row_label . $bs->seat->seat_number;
                }),
                'customer' => $customerInfo,
                'booking_status' => $booking->status
            ];

            return response()->json([
                'status' => 'success',
                'data' => $ticketData
            ]);

        } catch (\Exception $e) {
            Log::error('Ticket verification failed:', ['error' => $e->getMessage()]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to verify ticket'
            ], 500);
        }
    }

    public function scanTicket(Request $request, $ticketNumber)
    {
        try {
            $ticket = Ticket::with([
                'booking.schedule.movie',
                'booking.schedule.studio',
                'booking.bookingSeats.seat'
            ])
            ->where('ticket_number', $ticketNumber)
            ->first();

            if (!$ticket) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Ticket not found'
                ], 404);
            }

            // Check if ticket is already used
            if ($ticket->status === 'used') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Ticket already used',
                    'data' => [
                        'used_at' => $ticket->used_at
                    ]
                ], 400);
            }

            // Check if ticket is valid
            $isValid = $ticket->status === 'active' && 
                      $ticket->booking->status === 'paid' &&
                      Carbon::now()->lte($ticket->valid_until);

            if (!$isValid) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Ticket is invalid or expired'
                ], 400);
            }

            // Mark ticket as used
            $ticket->update([
                'status' => 'used',
                'used_at' => Carbon::now()
            ]);

            Log::info('Ticket scanned successfully:', [
                'ticket_number' => $ticketNumber,
                'scanned_at' => Carbon::now()
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Ticket scanned successfully',
                'data' => [
                    'ticket_number' => $ticket->ticket_number,
                    'scanned_at' => $ticket->used_at,
                    'movie_title' => $ticket->booking->schedule->movie->title,
                    'showtime' => $ticket->booking->schedule->date . ' ' . $ticket->booking->schedule->showtime
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Ticket scan failed:', ['error' => $e->getMessage()]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to scan ticket'
            ], 500);
        }
    }

    public function getTicketsBySchedule(Request $request, $scheduleId)
    {
        try {
            $tickets = Ticket::with([
                'booking.schedule.movie',
                'booking.bookingSeats.seat',
                'booking.user'
            ])
            ->whereHas('booking', function($q) use ($scheduleId) {
                $q->where('schedule_id', $scheduleId)
                  ->where('status', 'paid');
            })
            ->get();

            $ticketData = $tickets->map(function($ticket) {
                $booking = $ticket->booking;
                
                // Handle customer info untuk offline booking
                $notes = json_decode($booking->notes, true);
                
                if ($notes && isset($notes['booking_type']) && $notes['booking_type'] === 'offline') {
                    // Offline booking
                    $customerName = $notes['customer_name'] ?? 'Guest';
                } else {
                    // Online booking
                    $customerName = $booking->user->name;
                }
                
                return [
                    'ticket_number' => $ticket->ticket_number,
                    'status' => $ticket->status,
                    'customer_name' => $customerName,
                    'seats' => $booking->bookingSeats->map(function($bs) {
                        return $bs->seat->row_label . $bs->seat->seat_number;
                    }),
                    'used_at' => $ticket->used_at
                ];
            });

            return response()->json([
                'status' => 'success',
                'data' => $ticketData
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch tickets by schedule:', ['error' => $e->getMessage()]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch tickets'
            ], 500);
        }
    }
}