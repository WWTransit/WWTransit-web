<?php

namespace App\Http\Controllers;

use App\Models\Stop;
use App\Models\StopIdentifier;
use App\Services\AdminStopLinkToken;
use App\Services\NearbyStopSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

class AdminStopController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = $validated['q'] ?? '';
        $stops = Stop::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhereHas('identifiers', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', '%'.$search.'%')
                                ->orWhere('external_id', 'like', '%'.$search.'%');
                        });
                });
            })
            ->withCount('identifiers')
            ->orderBy('name')->orderBy('id')
            ->paginate(25)->withQueryString();

        return view('admin.stops.index', ['stops' => $stops, 'search' => $search]);
    }

    public function edit(Request $request, Stop $stop, NearbyStopSearch $search, AdminStopLinkToken $tokens): Response
    {
        $validated = $request->validate([
            'nearby' => ['sometimes', 'boolean'],
            'nearby_name' => ['nullable', 'string', 'max:100'],
            'mode' => ['nullable', Rule::in(array_keys(NearbyStopSearch::MODE_LABELS))],
        ]);
        $stop->load('identifiers');
        $searched = $request->boolean('nearby');
        $nameFilter = $validated['nearby_name'] ?? '';
        $mode = $validated['mode'] ?? null;
        $candidates = collect();
        $existingLinks = collect();
        $error = null;

        if ($searched) {
            try {
                $candidates = collect($search->find($stop))
                    ->filter(fn (array $candidate): bool => ($nameFilter === '' || collect($candidate['names'])
                        ->contains(fn (string $name): bool => mb_stripos($name, $nameFilter) !== false))
                        && ($mode === null || in_array($mode, $candidate['modes'], true)))
                    ->values();
                $lookupIds = $candidates->pluck('member_ids')->flatten()->merge($candidates->pluck('id'))->unique();
                $existingLinks = StopIdentifier::query()->with('stop')
                    ->where('source', 'transitous')
                    ->whereIn('external_id', $lookupIds)
                    ->get()->keyBy('external_id');
                $candidates = $candidates->map(function (array $candidate) use ($existingLinks, $tokens, $stop, $request): array {
                    $ids = array_unique([$candidate['id'], ...$candidate['member_ids']]);
                    $candidate['linked_stops'] = $existingLinks->toBase()->only($ids)->pluck('stop')->unique('id')->values();
                    $candidate['selection'] = $tokens->create($stop, $request->user(), array_intersect_key($candidate, array_flip([
                        'id', 'name', 'member_ids', 'latitude', 'longitude', 'timezone',
                    ])));

                    return $candidate;
                });
            } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
                Log::warning('Transitous nearby stop search unavailable.', ['exception' => $exception::class]);
                $error = 'Haltes in de omgeving zijn tijdelijk niet beschikbaar. Probeer het opnieuw.';
            }
        }

        return response()->view('admin.stops.edit', [
            'stop' => $stop, 'candidates' => $candidates, 'existingLinks' => $existingLinks,
            'searched' => $searched, 'nameFilter' => $nameFilter, 'mode' => $mode,
            'modeLabels' => NearbyStopSearch::MODE_LABELS, 'error' => $error,
        ], $error === null ? 200 : 503);
    }

    public function update(Request $request, Stop $stop): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:255']], [
            'name.required' => 'Vul een naam voor de halte in.',
            'name.string' => 'De haltenaam moet tekst zijn.',
            'name.max' => 'Gebruik maximaal 255 tekens voor de haltenaam.',
        ]);

        $stop->update(['name' => $validated['name']]);

        return redirect()->route('admin.stops.edit', $stop)->with('status', 'De haltenaam is opgeslagen.');
    }

    public function destroy(Stop $stop): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($stop): bool {
            $lockedStop = Stop::query()->lockForUpdate()->findOrFail($stop->id);

            if ($lockedStop->identifiers()->exists()) {
                return false;
            }

            return $lockedStop->delete();
        });

        if (! $deleted) {
            return redirect()->route('admin.stops.index')->withErrors([
                'stop' => 'Deze halte heeft nog bronverwijzingen en kan niet worden verwijderd.',
            ]);
        }

        return redirect()->route('admin.stops.index')->with('status', 'De halte is verwijderd.');
    }
}
