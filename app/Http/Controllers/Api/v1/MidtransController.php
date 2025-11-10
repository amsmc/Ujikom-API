<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Payment;
use App\Models\Booking;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Notification;

class MidtransController extends Controller
{
    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
    }

    public function callback(Request $request)
    {
        try {
            // Log raw request untuk debugging
            Log::info('Midtrans Raw Callback:', $request->all());

            $notification = new Notification();

            $transactionStatus = $notification->transaction_status;
            $orderId = $notification->order_id;
            $fraudStatus = $notification->fraud_status ?? 'accept';

            Log::info('Midtrans Parsed Callback:', [
                'order_id' => $orderId,
                'transaction_status' => $transactionStatus,
                'fraud_status' => $fraudStatus,
                'payment_type' => $notification->payment_type ?? null,
            ]);

            // Find payment
            $payment = Payment::where('order_id', $orderId)->first();

            if (!$payment) {
                Log::error('Payment not found for order_id: ' . $orderId);
                return response()->json(['status' => 'error', 'message' => 'Payment not found'], 404);
            }

            $booking = $payment->booking;

            if (!$booking) {
                Log::error('Booking not found for payment_id: ' . $payment->id);
                return response()->json(['status' => 'error', 'message' => 'Booking not found'], 404);
            }

            // Update payment data
            $payment->transaction_id = $notification->transaction_id ?? null;
            $payment->payment_type = $notification->payment_type ?? null;
            $payment->midtrans_response = json_encode($notification);

            // Update status based on transaction status
            if ($transactionStatus == 'capture') {
                if ($fraudStatus == 'accept') {
                    $payment->status = 'success';
                    $payment->paid_at = now();
                    $booking->status = 'paid';
                    Log::info('Payment captured and accepted', ['booking_id' => $booking->id]);
                }
            } elseif ($transactionStatus == 'settlement') {
                $payment->status = 'success';
                $payment->paid_at = now();
                $booking->status = 'paid';
                Log::info('Payment settled', ['booking_id' => $booking->id]);
            } elseif ($transactionStatus == 'pending') {
                $payment->status = 'pending';
                $booking->status = 'pending';
                Log::info('Payment pending', ['booking_id' => $booking->id]);
            } elseif (in_array($transactionStatus, ['deny', 'expire', 'cancel'])) {
                $payment->status = 'failed';
                $booking->status = 'cancelled';
                Log::info('Payment failed/cancelled', ['booking_id' => $booking->id, 'status' => $transactionStatus]);
            }

            $payment->save();
            $booking->save();

            Log::info('Callback processed successfully', [
                'order_id' => $orderId,
                'payment_status' => $payment->status,
                'booking_status' => $booking->status
            ]);

            return response()->json(['status' => 'success']);

        } catch (\Exception $e) {
            Log::error('Midtrans callback error:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // Tambahkan method untuk manual check status
    public function checkStatus($orderId)
    {
        try {
            Config::$serverKey = config('services.midtrans.server_key');
            Config::$isProduction = config('services.midtrans.is_production');

            $status = \Midtrans\Transaction::status($orderId);

            Log::info('Manual status check:', [
                'order_id' => $orderId,
                'status' => $status
            ]);

            return response()->json([
                'status' => 'success',
                'data' => $status
            ]);

        } catch (\Exception $e) {
            Log::error('Status check error:', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
