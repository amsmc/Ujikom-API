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
        Schema::create('movies', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->integer('duration'); // kanjut kuda
            $table->string('genre')->nullable();
            $table->enum('age_rating', ['G', 'PG', 'PG-13', 'R', 'NC-17'])->nullable();
            $table->date('release_date')->nullable();
            $table->enum('status', ['upcoming', 'playing_now', 'archived'])->default('upcoming');
            $table->string('poster')->nullable();
            $table->string('trailer_url')->nullable();
            $table->string('director')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movies');
    }
};
