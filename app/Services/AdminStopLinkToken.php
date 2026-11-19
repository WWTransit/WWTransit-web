<?php

namespace App\Services;

use App\Models\Stop;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

class AdminStopLinkToken
{
    /**
     * @param  array<string, mixed>  $candidate
     * @param  list<array{id: int, external_id: string, stop_id: int}>|null  $registrations
     */
    public function create(Stop $stop, User $user, array $candidate, ?array $registrations = null): ?string
    {
        $validator = Validator::make(['candidate' => $candidate, 'registrations' => $registrations ?? []], $this->rules());

        if ($validator->fails()) {
            return null;
        }

        return Crypt::encryptString(json_encode([
            'purpose' => 'admin-stop-link',
            'stage' => $registrations === null ? 'selection' : 'confirmation',
            'stop_id' => $stop->id, 'user_id' => $user->id,
            'expires_at' => now()->addMinutes(15)->timestamp,
            'data' => $validator->validated(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return array{candidate: array{id: string, name: string, member_ids: list<string>, latitude: float|int|string, longitude: float|int|string, timezone?: ?string}, registrations: list<array{id: int, external_id: string, stop_id: int}>}
     */
    public function read(string $token, Stop $stop, User $user, bool $confirmation = false): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw $this->invalidSelection();
        }

        if (! is_array($payload)
            || ($payload['purpose'] ?? null) !== 'admin-stop-link'
            || ($payload['stage'] ?? null) !== ($confirmation ? 'confirmation' : 'selection')
            || ($payload['stop_id'] ?? null) !== $stop->id
            || ($payload['user_id'] ?? null) !== $user->id
            || ! is_int($payload['expires_at'] ?? null) || $payload['expires_at'] <= now()->timestamp
            || ! is_array($payload['data'] ?? null)) {
            throw $this->invalidSelection();
        }

        $validator = Validator::make($payload['data'], $this->rules());

        if ($validator->fails()) {
            throw $this->invalidSelection();
        }

        return $validator->validated();
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return [
            'candidate' => ['required', 'array:id,name,member_ids,latitude,longitude,timezone'],
            'candidate.id' => ['required', 'string', 'max:512'],
            'candidate.name' => ['required', 'string', 'max:255'],
            'candidate.member_ids' => ['required', 'array', 'min:1', 'max:500'],
            'candidate.member_ids.*' => ['required', 'string', 'max:512', 'distinct'],
            'candidate.latitude' => ['required', 'numeric', 'between:-90,90'],
            'candidate.longitude' => ['required', 'numeric', 'between:-180,180'],
            'candidate.timezone' => ['nullable', 'string', 'timezone'],
            'registrations' => ['present', 'array', 'max:501'],
            'registrations.*' => ['required', 'array:id,external_id,stop_id'],
            'registrations.*.id' => ['required', 'integer', 'min:1'],
            'registrations.*.external_id' => ['required', 'string', 'max:512', 'distinct'],
            'registrations.*.stop_id' => ['required', 'integer', 'min:1'],
        ];
    }

    private function invalidSelection(): ValidationException
    {
        return ValidationException::withMessages([
            'selection' => 'Deze koppelkeuze is ongeldig of verlopen. Zoek de halte opnieuw.',
        ]);
    }
}
