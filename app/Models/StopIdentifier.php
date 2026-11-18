<?php

namespace App\Models;

use Database\Factories\StopIdentifierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stop_id', 'source', 'external_id', 'name', 'latitude', 'longitude', 'timezone'])]
class StopIdentifier extends Model
{
    /** @use HasFactory<StopIdentifierFactory> */
    use HasFactory;

    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }
}
