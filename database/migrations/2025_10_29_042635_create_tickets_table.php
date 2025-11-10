<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained()->onDelete('cascade');
                $table->string('ticket_number')->unique(); // Format: TKT-YYYYMMDD-XXXXXX
                $table->string('qr_code')->nullable(); // Path/URL QR code
                $table->enum('verification_status', ['unverified', 'verified'])->default('unverified');
                $table->enum('status', ['active', 'used', 'expired', 'cancelled'])->default('active');
                $table->timestamp('valid_until')->nullable(); // Expired setelah showtime
                $table->timestamp('used_at')->nullable(); // Kapan tiket di-scan
                $table->timestamps();
            }
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
