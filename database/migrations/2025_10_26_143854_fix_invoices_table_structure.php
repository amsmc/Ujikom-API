<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('invoices', function (Blueprint $table) {
            // // Add missing columns
            // $table->foreignId('booking_id')->after('id')->constrained()->onDelete('cascade');

            // // Make payment_id nullable (karena payment dibuat bersamaan)
            // $table->foreignId('payment_id')->nullable()->change();

            // // Make invoice_date nullable dengan default now
            // $table->date('invoice_date')->nullable()->default(now())->change();
        });
    }

    public function down()
    {
        Schema::table('invoices', function (Blueprint $table) {
            // $table->dropForeign(['booking_id']);
            // $table->dropColumn('booking_id');
        });
    }
};
