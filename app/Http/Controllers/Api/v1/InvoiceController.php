<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Invoice;
use Illuminate\Support\Facades\Log;

class InvoiceController extends Controller
{
    private function formatPaymentType($paymentType)
    {
        $paymentTypes = [
            'credit_card' => 'Credit Card',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'qris' => 'QRIS',
            'bca_va' => 'BCA Virtual Account',
            'bni_va' => 'BNI Virtual Account',
            'bri_va' => 'BRI Virtual Account',
            'permata_va' => 'Permata Virtual Account',
            'echannel' => 'Mandiri Bill Payment',   
            'bank_transfer' => 'Bank Transfer',
            'cstore' => 'Convenience Store',
            'akulaku' => 'Akulaku',
        ];

        return $paymentTypes[$paymentType] ?? ucwords(str_replace('_', ' ', $paymentType ?? 'Unknown'));
    }

    public function myInvoices(Request $request)
    {
        try {
            $user = $request->user();

            $invoices = Invoice::with([
                'booking.schedule.movie',
                'booking.schedule.studio',
                'booking.bookingSeats.seat',
                'payment'
            ])
            ->whereHas('booking', function($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->orderBy('invoice_date', 'desc')
            ->get();

            $transformedInvoices = $invoices->map(function($invoice) {
                $booking = $invoice->booking;
                $schedule = $booking->schedule;

                return [
                    'id' => $invoice->invoice_number,
                    'movieTitle' => $schedule->movie->title,
                    'theater' => $schedule->studio->name ?? 'GGCinema',
                    'showtime' => $schedule->show_date . ' ' . substr($schedule->show_time, 0, 5),
                    'seats' => $booking->bookingSeats->map(function($bs) {
                        return $bs->seat->row_label . $bs->seat->seat_number;
                    })->toArray(),
                    'totalAmount' => (int) $invoice->total_amount,
                    'bookingDate' => $booking->created_at->format('Y-m-d H:i'),
                    'status' => $this->formatStatus($booking->status), // ✅ format status
                    'paymentMethod' => $this->formatPaymentType($invoice->payment->payment_type), // ✅ format payment type
                    'image' => $schedule->movie->poster_url ?? $schedule->movie->image_url,
                    'invoiceDate' => $invoice->invoice_date,
                    'paidAt' => $invoice->payment->paid_at ? $invoice->payment->paid_at->format('Y-m-d H:i') : null, // ✅ tambahkan paid_at
                ];
            });

            return response()->json([
                'status' => 'success',
                'data' => $transformedInvoices
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch invoices:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch invoices: ' . $e->getMessage()
            ], 500);
        }
    }

    private function formatStatus($status)
    {
        $statuses = [
            'pending' => 'Pending',
            'paid' => 'Completed',
            'cancelled' => 'Cancelled',
            'expired' => 'Expired'
        ];

        return $statuses[$status] ?? ucfirst($status);
    }

    public function show($id, Request $request)
    {
        try {
            $user = $request->user();

            $invoice = Invoice::with([
                'booking.schedule.movie',
                'booking.schedule.studio',
                'booking.bookingSeats.seat',
                'payment'
            ])
            ->where('invoice_number', $id)
            ->whereHas('booking', function($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->firstOrFail();

            return response()->json([
                'status' => 'success',
                'data' => $invoice
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch invoice detail:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Invoice not found'
            ], 404);
        }
    }

    public function getByBooking($bookingId, Request $request)
    {
        try {
            $user = $request->user();

            $invoice = Invoice::with([
                'booking.schedule.movie',
                'booking.schedule.studio',
                'booking.bookingSeats.seat',
                'payment'
            ])
            ->where('booking_id', $bookingId)
            ->whereHas('booking', function($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->firstOrFail();

            return response()->json([
                'status' => 'success',
                'data' => $invoice
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch invoice by booking:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Invoice not found'
            ], 404);
        }
    }
}
