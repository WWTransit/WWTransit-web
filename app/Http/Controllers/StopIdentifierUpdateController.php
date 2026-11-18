<?php

namespace App\Http\Controllers;

use App\Models\StopIdentifier;
use App\Services\StopSelectionToken;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StopIdentifierUpdateController extends Controller
{
    public function __invoke(Request $request, StopSelectionToken $tokens): Response
    {
        $validated = $request->validate([
            'selection' => ['required', 'string', 'max:8192'],
        ]);
        $selected = $tokens->read($validated['selection']);

        $identifier = StopIdentifier::query()
            ->where('source', 'transitous')
            ->where('external_id', $selected['id'])
            ->firstOrFail();

        $identifier->fill([
            'name' => $selected['name'],
            'latitude' => $selected['lat'],
            'longitude' => $selected['lon'],
        ]);

        if (isset($selected['tz'])) {
            $identifier->timezone = $selected['tz'];
        }

        $identifier->save();

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
