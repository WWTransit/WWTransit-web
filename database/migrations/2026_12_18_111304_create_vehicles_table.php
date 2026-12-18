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
        Schema::create('vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->string('transport_mode', 20);
            $table->string('name');
            $table->unique(['transport_mode', 'name']);
            $table->timestamps();
        });

        Schema::create('vehicle_subtypes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_type_id')->constrained();
            $table->string('name');
            $table->unique(['vehicle_type_id', 'name']);
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained();
            $table->foreignId('vehicle_type_id')->constrained();
            $table->foreignId('vehicle_subtype_id')->nullable()->constrained();
            $table->string('fleet_number');
            $table->unsignedSmallInteger('year_built')->nullable();
            $table->string('brand')->nullable();
            $table->string('vehicle_class')->nullable();
            $table->string('propulsion')->nullable();
            $table->string('status')->nullable();
            $table->string('subcontractor')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('vehicle_subtypes');
        Schema::dropIfExists('vehicle_types');
    }
};
