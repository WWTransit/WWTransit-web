<?php

namespace App\Models;

use Database\Factories\StopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'normalized_name', 'country_code', 'latitude', 'longitude'])]
class Stop extends Model
{
    /** @use HasFactory<StopFactory> */
    use HasFactory;

    public function identifiers(): HasMany
    {
        return $this->hasMany(StopIdentifier::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }
}
