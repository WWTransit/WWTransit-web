<?php

namespace App\Http\Controllers;

use App\Models\Stop;
use App\Models\StopIdentifier;
use App\Services\AdminStopLinkToken;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminStopLinkController extends Controller
{
    public function create(Request $request, Stop $stop, AdminStopLinkToken $tokens): View|RedirectResponse
    {
        try {
            $validated = $request->validate(['selection' => ['required', 'string', 'max:262144']]);
            $choice = $tokens->read($validated['selection'], $stop, $request->user());
        } catch (ValidationException $exception) {
            return $this->invalidRequest($request, $stop, $exception);
        }

        $candidate = $choice['candidate'];
        $registrations = $this->registrations($candidate);
        $current = $registrations->firstWhere('external_id', $candidate['id']);

        return view('admin.stops.link', [
            'stop' => $stop, 'candidate' => $candidate, 'current' => $current,
            'registrations' => $registrations->where('external_id', '!=', $candidate['id']),
            'alreadyLinked' => $current?->stop_id === $stop->id,
            'selection' => $tokens->create($stop, $request->user(), $candidate, $this->snapshot($registrations)),
        ]);
    }

    public function store(Request $request, Stop $stop, AdminStopLinkToken $tokens): RedirectResponse
    {
        try {
            $validated = $request->validate(['selection' => ['required', 'string', 'max:262144'], 'confirmed' => ['accepted']], [
                'confirmed.accepted' => 'Bevestig dat je deze broncode aan de gekozen halte wilt koppelen.',
            ]);
            $choice = $tokens->read($validated['selection'], $stop, $request->user(), confirmation: true);

            Cache::lock('stops:register', 10)->block(3, fn () => DB::transaction(function () use ($choice, $stop): void {
                $candidate = $choice['candidate'];
                $registrations = $this->registrations($candidate, lock: true);

                if ($this->snapshot($registrations) !== $choice['registrations']) {
                    throw ValidationException::withMessages([
                        'selection' => 'De registraties zijn intussen gewijzigd. Zoek de halte opnieuw en controleer de koppeling.',
                    ]);
                }

                $identifier = $registrations->firstWhere('external_id', $candidate['id']);

                if ($identifier !== null) {
                    if ($identifier->stop_id !== $stop->id) {
                        $identifier->stop()->associate($stop);
                        $identifier->save();
                    }

                    return;
                }

                $stop->identifiers()->create([
                    'source' => 'transitous', 'external_id' => $candidate['id'], 'name' => $candidate['name'],
                    'latitude' => $candidate['latitude'], 'longitude' => $candidate['longitude'],
                    'timezone' => $candidate['timezone'] ?? null,
                ]);
            }));
        } catch (ValidationException $exception) {
            return $this->invalidRequest($request, $stop, $exception);
        } catch (LockTimeoutException) {
            return redirect()->route('admin.stops.edit', $stop)->withErrors([
                'selection' => 'Opslaan is even druk. Zoek de halte opnieuw en probeer het nogmaals.',
            ]);
        }

        return redirect()->route('admin.stops.edit', $stop)->with('status', 'De broncode is aan deze halte gekoppeld.');
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return Collection<int, StopIdentifier>
     */
    private function registrations(array $candidate, bool $lock = false): Collection
    {
        $query = StopIdentifier::query()->with('stop')->where('source', 'transitous')
            ->whereIn('external_id', array_unique([$candidate['id'], ...$candidate['member_ids']]))->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, StopIdentifier>  $registrations
     * @return list<array{id: int, external_id: string, stop_id: int}>
     */
    private function snapshot(Collection $registrations): array
    {
        return $registrations->map(fn (StopIdentifier $identifier): array => [
            'id' => $identifier->id, 'external_id' => $identifier->external_id, 'stop_id' => $identifier->stop_id,
        ])->values()->all();
    }

    private function invalidRequest(Request $request, Stop $stop, ValidationException $exception): RedirectResponse
    {
        if ($request->expectsJson()) {
            throw $exception;
        }

        return redirect()->route('admin.stops.edit', $stop)->withErrors($exception->errors());
    }
}
