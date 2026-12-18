<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'operator_id', 'vehicle_type_id', 'vehicle_subtype_id', 'fleet_number', 'year_built',
    'brand', 'vehicle_class', 'propulsion', 'status', 'subcontractor',
])]
class Vehicle extends Model
{
    public const MODES = ['bus' => 'Bus', 'tram' => 'Tram', 'metro' => 'Metro', 'train' => 'Trein', 'boat' => 'Boot'];

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function vehicleSubtype(): BelongsTo
    {
        return $this->belongsTo(VehicleSubtype::class);
    }

    public function bus(): HasOne
    {
        return $this->hasOne(Bus::class);
    }

    public function tram(): HasOne
    {
        return $this->hasOne(Tram::class);
    }

    public function metro(): HasOne
    {
        return $this->hasOne(Metro::class);
    }

    public function train(): HasOne
    {
        return $this->hasOne(Train::class);
    }

    public function boat(): HasOne
    {
        return $this->hasOne(Boat::class);
    }
}
