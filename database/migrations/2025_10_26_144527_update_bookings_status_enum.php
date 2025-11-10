<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        // Update existing 'confirmed' to 'paid'
        DB::table('bookings')
            ->where('status', 'confirmed')
            ->update(['status' => 'pending']); // temp change
            
        Schema::table('bookings', function (Blueprint $table) {
            $table->enum('status', ['pending', 'paid', 'cancelled'])->default('pending')->change();
        });
    }

    public function down()
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->enum('status', ['confirmed', 'canceled', 'pending'])->default('pending')->change();
        });
    }
};