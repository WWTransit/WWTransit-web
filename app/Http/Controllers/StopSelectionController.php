<?php

namespace App\Http\Controllers;

use App\Services\StopRegistry;
use App\Services\StopSelectionToken;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StopSelectionController extends Controller
{
    public function __invoke(Request $request, StopSelectionToken $tokens, StopRegistry $registry): JsonResponse
    {
        $validated = $request->validate([
            'selection' => ['required', 'string', 'max:8192'],
        ]);
        $selected = $tokens->read($validated['selection']);

        try {
            $stop = $registry->register($selected);
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'Opslaan is even druk. Probeer je haltekeuze opnieuw.'], 503);
        }

        return response()->json(['data' => [
            'id' => $stop->id,
            'name' => $stop->name,
        ]])->header('Cache-Control', 'no-store');
    }
}
