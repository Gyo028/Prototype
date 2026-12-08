<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\VenuePlaces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer > Request New Service: the venue suggestions while the customer types, and the
 * address and coordinates of the one they pick (VenuePlaces, Google Places).
 */
class VenueController extends Controller
{
    public function suggest(Request $request, VenuePlaces $places): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:120'],
            'session' => ['required', 'string', 'max:64'],
        ]);

        return response()->json(['suggestions' => $places->suggest($data['q'], $data['session'])]);
    }

    public function show(Request $request, string $placeId, VenuePlaces $places): JsonResponse
    {
        $data = $request->validate(['session' => ['required', 'string', 'max:64']]);

        $place = $places->details($placeId, $data['session']);

        return $place ? response()->json(['place' => $place]) : response()->json(['place' => null], 404);
    }
}
