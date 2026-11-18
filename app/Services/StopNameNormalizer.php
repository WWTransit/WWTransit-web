<?php

namespace App\Services;

use Illuminate\Support\Str;

class StopNameNormalizer
{
    public function displayName(string $name, ?string $countryCode = null): string
    {
        $name = Str::squish($name);

        if ($countryCode !== null && preg_match('/^[A-Za-z]{2}$/D', $countryCode) === 1) {
            $name = preg_replace('/\s+\('.preg_quote($countryCode, '/').'\)$/iu', '', $name) ?? $name;
        }

        $parts = explode(',', $name, 2);

        if (count($parts) === 2) {
            $prefix = $this->comparisonKey($parts[0]);
            $suffix = $this->comparisonKey($parts[1]);

            if ($prefix !== '' && str_starts_with($suffix, $prefix.' ')) {
                return trim($parts[1]);
            }
        }

        return $name;
    }

    public function normalize(string $name, ?string $countryCode = null): string
    {
        return $this->comparisonKey($this->displayName($name, $countryCode));
    }

    private function comparisonKey(string $name): string
    {
        return Str::squish(preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::lower($name)) ?? '');
    }
}
