<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Venue suggestions for the request form, from Google Places API (New): Autocomplete
 * while the customer types, then Place Details for the one they pick (its address and
 * coordinates).
 *
 * The calls run on the server, so the key stays out of the browser. A Maps Demo Key
 * allows about 100 calls a day per API, so:
 *  - suggestions are cached for a day per search text, so a repeated search costs nothing;
 *  - the form asks only after 3 letters and a short pause in typing;
 *  - the autocomplete calls and the details call share one session token, so Google
 *    counts them as one session.
 * Without a key, or when Google refuses (quota reached, network), the answer is empty
 * and the venue stays a plain text box.
 */
class VenuePlaces
{
    private const AUTOCOMPLETE_URL = 'https://places.googleapis.com/v1/places:autocomplete';

    private const DETAILS_URL = 'https://places.googleapis.com/v1/places/';

    /** Results lean toward Metro Manila, within the Philippines. */
    private const BIAS = ['latitude' => 14.5995, 'longitude' => 120.9842, 'radius' => 50000.0];

    /** Google takes a session token of up to 36 URL-safe characters; anything else is left out. */
    private static function token(string $session): ?string
    {
        return preg_match('/^[A-Za-z0-9_-]{1,36}$/', $session) ? $session : null;
    }

    public static function enabled(): bool
    {
        return filled(config('services.google_maps.key'));
    }

    /**
     * Up to five suggestions for what the customer typed.
     *
     * @return list<array{placeId: string, name: string, address: string}>
     */
    public function suggest(string $input, string $session): array
    {
        $input = trim(preg_replace('/\s+/', ' ', $input));
        if (! self::enabled() || mb_strlen($input) < 3) {
            return [];
        }

        $key = 'venue-suggest:'.md5(mb_strtolower($input));
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'X-Goog-Api-Key' => config('services.google_maps.key'),
                    'X-Goog-FieldMask' => 'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.text',
                ])
                ->post(self::AUTOCOMPLETE_URL, [
                    'input' => $input,
                    'includedRegionCodes' => ['ph'],
                    'locationBias' => ['circle' => [
                        'center' => ['latitude' => self::BIAS['latitude'], 'longitude' => self::BIAS['longitude']],
                        'radius' => self::BIAS['radius'],
                    ]],
                    ...(self::token($session) ? ['sessionToken' => self::token($session)] : []),
                ]);
        } catch (Throwable $e) {
            Log::warning('Venue suggestions failed: '.$e->getMessage());

            return [];
        }

        if (! $response->successful()) {
            // Google's own reason (e.g. PERMISSION_DENIED, RESOURCE_EXHAUSTED), for the log.
            Log::warning('Venue suggestions refused', ['status' => $response->status(), 'error' => $response->json('error.status'), 'message' => $response->json('error.message')]);

            return [];
        }

        $suggestions = collect($response->json('suggestions', []))
            ->map(fn (array $s) => $s['placePrediction'] ?? null)
            ->filter(fn ($p) => is_array($p) && ! empty($p['placeId']))
            ->map(fn (array $p) => [
                'placeId' => (string) $p['placeId'],
                'name' => (string) ($p['structuredFormat']['mainText']['text'] ?? $p['text']['text'] ?? ''),
                // The address part may be missing; the full text then stands alone.
                'address' => (string) ($p['structuredFormat']['secondaryText']['text'] ?? ''),
            ])
            ->values()
            ->all();

        Cache::put($key, $suggestions, now()->addDay());

        return $suggestions;
    }

    /**
     * The picked place: its name, full address and coordinates, or null when Google
     * can't be reached.
     *
     * @return array{placeId: string, name: string, address: string, latitude: float, longitude: float}|null
     */
    public function details(string $placeId, string $session): ?array
    {
        if (! self::enabled() || ! preg_match('/^[A-Za-z0-9_-]{10,255}$/', $placeId)) {
            return null;
        }

        $key = 'venue-place:'.$placeId;
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'X-Goog-Api-Key' => config('services.google_maps.key'),
                    'X-Goog-FieldMask' => 'id,displayName,formattedAddress,location',
                ])
                ->get(self::DETAILS_URL.$placeId, self::token($session) ? ['sessionToken' => self::token($session)] : []);
        } catch (Throwable $e) {
            Log::warning('Venue details failed: '.$e->getMessage());

            return null;
        }

        if (! $response->successful() || $response->json('location.latitude') === null) {
            Log::warning('Venue details refused', ['status' => $response->status(), 'error' => $response->json('error.status'), 'message' => $response->json('error.message')]);

            return null;
        }

        $place = [
            'placeId' => (string) ($response->json('id') ?? $placeId),
            'name' => (string) $response->json('displayName.text', ''),
            'address' => (string) $response->json('formattedAddress', ''),
            'latitude' => round((float) $response->json('location.latitude'), 7),
            'longitude' => round((float) $response->json('location.longitude'), 7),
        ];

        Cache::put($key, $place, now()->addDays(30));

        return $place;
    }
}
