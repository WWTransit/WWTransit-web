<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'origin_stop_id', 'destination_stop_id', 'operator_id',
    'origin_name', 'destination_name', 'transport_mode',
    'operator_name', 'line_name', 'trip_number',
    'scheduled_departure_at', 'scheduled_arrival_at',
    'departure_timezone', 'arrival_timezone', 'transitous_itinerary_id',
])]
class Trip extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function originStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'origin_stop_id');
    }

    public function destinationStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'destination_stop_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scheduled_departure_at' => 'immutable_datetime',
            'scheduled_arrival_at' => 'immutable_datetime',
        ];
    }
}
