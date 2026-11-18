<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

class StopSelectionToken
{
    /** @param array<string, mixed> $stop */
    public function create(array $stop): ?string
    {
        $validator = Validator::make($stop, $this->rules());

        if ($validator->fails()) {
            return null;
        }

        return Crypt::encryptString(json_encode([
            'purpose' => 'stop-selection',
            'expires_at' => now()->addMinutes(15)->timestamp,
            'stop' => $validator->validated(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array{id: string, name: string, country?: ?string, tz?: ?string, lat: float|int|string, lon: float|int|string} */
    public function read(string $token): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalidSelection();
        }

        if (! is_array($payload)
            || ($payload['purpose'] ?? null) !== 'stop-selection'
            || ! is_int($payload['expires_at'] ?? null)
            || $payload['expires_at'] <= now()->timestamp
            || ! is_array($payload['stop'] ?? null)) {
            throw $this->invalidSelection();
        }

        $validator = Validator::make($payload['stop'], $this->rules());

        if ($validator->fails()) {
            throw $this->invalidSelection();
        }

        return $validator->validated();
    }

    /** @return array<string, array<int, string>> */
    private function rules(): array
    {
        return [
            'id' => ['required', 'string', 'max:512'],
            'name' => ['required', 'string', 'max:255', 'regex:/[\p{L}\p{N}]/u'],
            'country' => ['nullable', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'tz' => ['nullable', 'string', 'timezone'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    private function invalidSelection(): ValidationException
    {
        return ValidationException::withMessages([
            'selection' => 'Deze haltekeuze is ongeldig of verlopen. Zoek de halte opnieuw.',
        ]);
    }
}
