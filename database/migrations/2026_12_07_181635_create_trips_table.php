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
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_stop_id')->constrained('stops')->restrictOnDelete();
            $table->foreignId('destination_stop_id')->constrained('stops')->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('origin_name');
            $table->string('destination_name');
            $table->string('transport_mode');
            $table->string('operator_name')->nullable();
            $table->string('line_name');
            $table->string('trip_number')->nullable();
            $table->dateTime('scheduled_departure_at');
            $table->dateTime('scheduled_arrival_at');
            $table->string('departure_timezone');
            $table->string('arrival_timezone');
            $table->text('transitous_itinerary_id')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'scheduled_departure_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
