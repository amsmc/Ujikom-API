<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Booking_seat;
use App\Models\Schedule;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;
use Carbon\Carbon;

class BookingController extends Controller
{
    public function __construct()
    {
        // Set Midtrans configuration
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized = config('services.midtrans.is_sanitized');
        Config::$is3ds = config('services.midtrans.is_3ds');
    }

    private function generateTicket($booking)
    {
        try {
            // Generate ticket number
            $ticketNumber = 'TKT-' . date('Ymd') . '-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT);

            // Generate QR Code data
            $qrCodeData = json_encode([
                'ticket_number' => $ticketNumber,
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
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

            // ✅ FIX: Gunakan Carbon untuk parsing date dan time dengan benar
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

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'schedule_id' => 'required|exists:schedules,id',
            'seat_ids' => 'required|array|min:1',
            'seat_ids.*' => 'required|exists:seats,id',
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
            $user = $request->user();
            $scheduleId = $request->schedule_id;
            $seatIds = $request->seat_ids;

            // Cek apakah kursi sudah dipesan
            $bookedSeats = DB::table('booking_seats')
                ->join('bookings', 'booking_seats.booking_id', '=', 'bookings.id')
                ->where('bookings.schedule_id', $scheduleId)
                ->whereIn('bookings.status', ['pending', 'paid']) // Ini REAL YGY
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

            // Buat booking
            $booking = Booking::create([
                'user_id' => $user->id,
                'schedule_id' => $scheduleId,
                'status' => 'paid'
            ]);

            // Simpan seat yang dipesan
            foreach ($seatIds as $seatId) {
                Booking_seat::create([
                    'booking_id' => $booking->id,
                    'seat_id' => $seatId
                ]);
            }

            // Hitung total harga
            $schedule = Schedule::with('movie')->find($scheduleId);
            $pricePerSeat = $schedule->getCurrentPrice();
            $totalAmount = $pricePerSeat * count($seatIds);

            // Generate order ID untuk Midtrans
            $orderId = 'ORDER-' . date('Ymd') . '-' . str_pad($booking->id, 6, '0', STR_PAD_LEFT);

            // Create Payment record
            $payment = Payment::create([
                'booking_id' => $booking->id,
                'order_id' => $orderId,
                'gross_amount' => $totalAmount,
                'status' => 'paid'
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

            // ✅ Load schedule relation before generating ticket
            $booking->load('schedule');

            // ✅ Generate ticket setelah invoice dibuat
            $ticket = $this->generateTicket($booking);

            // Prepare Midtrans transaction details
            $transactionDetails = [
                'order_id' => $orderId,
                'gross_amount' => $totalAmount,
            ];

            // Get seat details for item details
            $seats = DB::table('seats')
                ->whereIn('id', $seatIds)
                ->get();

            $itemDetails = [];
            foreach ($seats as $seat) {
                $itemDetails[] = [
                    'id' => 'SEAT-' . $seat->id,
                    'price' => $pricePerSeat,
                    'quantity' => 1,
                    'name' => "Seat {$seat->row_label}{$seat->seat_number} - {$schedule->movie->title}"
                ];
            }

            $customerDetails = [
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '08123456789',
            ];

            $midtransParams = [
                'transaction_details' => $transactionDetails,
                'item_details' => $itemDetails,
                'customer_details' => $customerDetails,
                'enabled_payments' => ['credit_card', 'gopay', 'shopeepay', 'bca_va', 'bni_va', 'bri_va', 'permata_va'],
                'expiry' => [
                    'duration' => 15,
                    'unit' => 'minute'
                ]
            ];

            // Get Snap Token from Midtrans
            $snapToken = Snap::getSnapToken($midtransParams);

            // Update payment with snap token
            $payment->update(['snap_token' => $snapToken]);

            DB::commit();

            // Load relationships
            $booking->load(['schedule.movie', 'schedule.studio', 'bookingSeats.seat']);

            Log::info('Booking created successfully:', [
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'ticket_number' => $ticket->ticket_number
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Booking created successfully',
                'data' => [
                    'booking' => $booking,
                    'invoice' => $invoice,
                    'payment' => $payment,
                    'ticket' => $ticket, // ✅ Tambahkan ticket ke response
                    'snap_token' => $snapToken,
                    'total_amount' => $totalAmount,
                    'total_seats' => count($seatIds),
                    'price_per_seat' => $pricePerSeat
                ]
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Booking failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Booking failed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function myBookings(Request $request)
    {
        try {
            $user = $request->user();
            $status = $request->query('status');

            $query = Booking::with(['schedule.movie', 'schedule.studio', 'bookingSeats.seat', 'invoice', 'ticket'])
                ->where('user_id', $user->id);

            if ($status) {
                $query->where('status', $status);
            }

            $bookings = $query->orderBy('created_at', 'desc')->get();

            return response()->json([
                'status' => 'success',
                'data' => $bookings
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch bookings:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch bookings: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show($id, Request $request)
    {
        try {
            $user = $request->user();

            $booking = Booking::with([
                'schedule.movie',
                'schedule.studio',
                'bookingSeats.seat',
                'invoice',
                'payment',
                'ticket' // ✅ Tambahkan ticket relationship
            ])->where('user_id', $user->id)
              ->findOrFail($id);

            return response()->json([
                'status' => 'success',
                'data' => $booking
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch booking detail:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found'
            ], 404);
        }
    }

    public function cancel($id, Request $request)
    {
        DB::beginTransaction();
        try {
            $user = $request->user();

            $booking = Booking::where('user_id', $user->id)
                ->where('id', $id)
                ->where('status', 'pending')
                ->firstOrFail();

            $booking->update(['status' => 'cancelled']);

            // ✅ Cancel ticket juga
            if ($booking->ticket) {
                $booking->ticket->update(['status' => 'cancelled']);
            }

            DB::commit();

            Log::info('Booking cancelled:', ['booking_id' => $booking->id, 'user_id' => $user->id]);

            return response()->json([
                'status' => 'success',
                'message' => 'Booking cancelled successfully',
                'data' => $booking
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to cancel booking:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to cancel booking: ' . $e->getMessage()
            ], 500);
        }
    }

    public function history(Request $request)
    {
        try {
            $user = $request->user();

            $bookings = Booking::with([
                'schedule.movie',
                'schedule.studio',
                'bookingSeats.seat',
                'invoice',
                'ticket' // ✅ Tambahkan ticket
            ])
            ->where('user_id', $user->id)
            ->whereIn('status', ['paid', 'cancelled']) // ieu nu REAL YGY
            ->orderBy('created_at', 'desc')
            ->get();

            return response()->json([
                'status' => 'success',
                'data' => $bookings
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch booking history:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch booking history: ' . $e->getMessage()
            ], 500);
        }
    }
}
