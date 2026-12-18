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
        Schema::create('buses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('license_plate')->nullable();
            $table->unsignedSmallInteger('number_of_doors')->nullable();
            $table->string('emission_class')->nullable();
            $table->timestamps();
        });

        Schema::create('trams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number_of_carriages')->nullable();
            $table->unsignedSmallInteger('track_gauge_mm')->nullable();
            $table->timestamps();
        });

        Schema::create('metros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number_of_carriages')->nullable();
            $table->unsignedSmallInteger('track_gauge_mm')->nullable();
            $table->timestamps();
        });

        Schema::create('trains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number_of_carriages')->nullable();
            $table->unsignedSmallInteger('track_gauge_mm')->nullable();
            $table->string('european_vehicle_number')->nullable();
            $table->unsignedSmallInteger('maximum_speed_kmh')->nullable();
            $table->timestamps();
        });

        Schema::create('boats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('imo_number')->nullable();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('boats');
        Schema::dropIfExists('trains');
        Schema::dropIfExists('metros');
        Schema::dropIfExists('trams');
        Schema::dropIfExists('buses');
    }
};
