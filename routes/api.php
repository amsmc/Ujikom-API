<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\v1\AuthController;
use App\Http\Controllers\Api\v1\MovieController;
use App\Http\Controllers\Api\v1\ScheduleController;
use App\Http\Controllers\Api\v1\BookingController;
use App\Http\Controllers\Api\v1\InvoiceController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\v1\GoogleController;
use App\Http\Controllers\Api\v1\MidtransController;
use App\Http\Controllers\Api\v1\TicketController;
use App\Http\Controllers\Api\v1\CashierController;
use App\Http\Controllers\Api\v1\OwnerController;

Route::prefix('v1')->group(function () {
    Route::post('/midtrans/callback', [MidtransController::class, 'callback']);
    Route::get('/midtrans/check-status/{orderId}', [MidtransController::class, 'checkStatus']);

    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    // Google OAuth Routes
    Route::get('/auth/google', [GoogleController::class, 'redirectToGoogle']);
    Route::get('/auth/google/callback', [GoogleController::class, 'handleGoogleCallback']);

    Route::get('/movies', [MovieController::class, 'index']);
    Route::get('/movies/playing-now', [MovieController::class, 'playingNow']);
    Route::get('/movies/coming-soon', [MovieController::class, 'comingSoon']);
    Route::get('/movies/archived', [MovieController::class, 'archived']);
    Route::get('/movies/{id}', [MovieController::class, 'show']);

    Route::get('/movies/{movieId}/schedules', [ScheduleController::class, 'getByMovie']);
    Route::get('/schedules/{id}', [ScheduleController::class, 'show']);
    Route::get('/schedules/{scheduleId}/seats', [ScheduleController::class, 'getAvailableSeats']);
});

Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/profile/photo', [AuthController::class, 'updatePhoto']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::get('/tickets', [TicketController::class, 'myTickets']);
    Route::get('/tickets/{ticketNumber}', [TicketController::class, 'show']);
    // Route::get('/tickets/{ticketNumber}/verify', [TicketController::class, 'verifyTicket']);
    // Route::post('/tickets/{ticketNumber}/scan', [TicketController::class, 'scanTicket']);

    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings', [BookingController::class, 'myBookings']);
    Route::get('/bookings/history', [BookingController::class, 'history']);
    Route::get('/bookings/{id}', [BookingController::class, 'show']);
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancel']);

    Route::get('/invoices', [InvoiceController::class, 'myInvoices']);
    Route::get('/invoices/{id}', [InvoiceController::class, 'show']);
    Route::get('/bookings/{bookingId}/invoice', [InvoiceController::class, 'getByBooking']);
});

// Cashier routes
Route::prefix('v1/cashier')->middleware('auth:sanctum')->group(function () {
     // Offline Booking RIMSVEK
    Route::post('/bookings', [CashierController::class, 'createOfflineBooking']);

    Route::get('/tickets/{ticketNumber}/verify', [CashierController::class, 'verifyTicket']);
    Route::post('/tickets/{ticketNumber}/scan', [CashierController::class, 'scanTicket']);
    Route::get('/schedules/{scheduleId}/tickets', [CashierController::class, 'getTicketsBySchedule']);
});

// Owner routes
Route::prefix('v1/owner')->middleware('auth:sanctum')->group(function () {
    Route::get('/revenue', [OwnerController::class, 'getRevenue']);
    Route::get('/revenue/movies', [OwnerController::class, 'getRevenueByMovie']);
    Route::get('/revenue/daily', [OwnerController::class, 'getDailyRevenue']);
});

// admin routes
Route::prefix('v1/admin')->middleware('auth:sanctum')->group(function () {
    // Movies
    Route::get('/movies', [AdminController::class, 'getMovies']);
    Route::post('/movies', [AdminController::class, 'createMovie']);
    Route::put('/movies/{id}', [AdminController::class, 'updateMovie']);
    Route::delete('/movies/{id}', [AdminController::class, 'deleteMovie']);
    Route::post('/movies/auto-archive', [MovieController::class, 'autoArchive']);

    // Schedules
    Route::get('/schedules', [AdminController::class, 'getSchedules']);
    Route::post('/schedules', [AdminController::class, 'createSchedule']);
    Route::put('/schedules/{id}', [AdminController::class, 'updateSchedule']);
    Route::delete('/schedules/{id}', [AdminController::class, 'deleteSchedule']);

    // Studios
    Route::get('/studios', [AdminController::class, 'getStudios']);
    Route::post('/studios', [AdminController::class, 'createStudio']);
    Route::put('/studios/{id}', [AdminController::class, 'updateStudio']);
    Route::delete('/studios/{id}', [AdminController::class, 'deleteStudio']);

    // Seats
    Route::get('/seats', [AdminController::class, 'getSeats']);
    Route::post('/seats', [AdminController::class, 'createSeat']);
    Route::post('/seats/bulk', [AdminController::class, 'bulkCreateSeats']);
    Route::put('/seats/{id}', [AdminController::class, 'updateSeat']);
    Route::delete('/seats/{id}', [AdminController::class, 'deleteSeat']);

    // Users
    Route::get('/users', [AdminController::class, 'getUsers']);
    Route::post('/users', [AdminController::class, 'createUser']);
    Route::put('/users/{id}', [AdminController::class, 'updateUser']);
    Route::delete('/users/{id}', [AdminController::class, 'deleteUser']);

    // Legacy endpoints
    Route::get('/customers', [AdminController::class, 'getCustomers']);
    Route::get('/cashiers', [AdminController::class, 'getCashiers']);
});
