<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class GraphHopperService
{
    protected string $baseUrl;
    protected ?string $apiKey;

    public function __construct()
    {
        $this->baseUrl = config('services.graphhopper.url', 'https://graphhopper.com/api/1');
        $this->apiKey = config('services.graphhopper.api_key');
    }

    /**
     * Generate a roundtrip (loop) route from a starting point
     * 
     * @param array $startLatLon [lat, lon]
     * @param int $meters Distance in meters
     * @param string $profile 'bike', 'mtb', 'racingbike', 'car', 'foot'
     * @param array $options Additional options (points, seed, etc.)
     * @return array GraphHopper response
     */
    public function roundtrip(array $startLatLon, int $meters, string $profile = 'bike', array $options = []): array
    {
        $lat = $startLatLon[0];
        $lon = $startLatLon[1];

        // Skip caching if seed is provided (for route variety)
        $seed = $options['seed'] ?? null;
        $shouldCache = ($seed === null || $seed === 0);
        
        if ($shouldCache) {
            $cacheKey = "graphhopper:roundtrip:{$lat}:{$lon}:{$meters}:{$profile}:" . md5(json_encode($options));
            return Cache::remember($cacheKey, now()->addMinutes(60), function () use ($lat, $lon, $meters, $profile, $options) {
                return $this->executeRoundtripRequest($lat, $lon, $meters, $profile, $options);
            });
        }
        
        // No caching - execute request directly for variety
        return $this->executeRoundtripRequest($lat, $lon, $meters, $profile, $options);
    }
    
    /**
     * Execute the actual GraphHopper roundtrip request
     */
    protected function executeRoundtripRequest(float $lat, float $lon, int $meters, string $profile, array $options): array
    {
            $params = array_merge([
                'key' => $this->apiKey,
                'point' => "{$lat},{$lon}",
                'profile' => $profile,
                'algorithm' => 'round_trip',
                'round_trip.distance' => $meters,
                'round_trip.points' => $options['round_trip_points'] ?? 3,
                'round_trip.seed' => $options['seed'] ?? rand(1, 1000000),
                'points_encoded' => $options['points_encoded'] ?? 'false',
                'elevation' => $options['elevation'] ?? 'false',
                'instructions' => $options['instructions'] ?? 'true',
                'calc_points' => 'true',
            ], $options);

            Log::info('GraphHopper roundtrip request', [
                'start' => [$lat, $lon],
                'distance_m' => $meters,
                'profile' => $profile,
                'params' => $params,
            ]);

            $response = Http::timeout(30)->get("{$this->baseUrl}/route", $params);

            if ($response->failed()) {
                $error = $response->json();
                Log::error('GraphHopper roundtrip error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'error' => $error,
                ]);
                throw new \Exception('GraphHopper error: ' . ($error['message'] ?? $response->body()));
            }

            $data = $response->json();

            Log::info('GraphHopper roundtrip success', [
                'paths_count' => count($data['paths'] ?? []),
                'distance_km' => isset($data['paths'][0]) ? round($data['paths'][0]['distance'] / 1000, 2) : null,
                'time_min' => isset($data['paths'][0]) ? round($data['paths'][0]['time'] / 60000, 2) : null,
            ]);

            return $data;
    }

    /**
     * Generate a route from point A to B (with optional waypoints)
     * 
     * @param array $points Array of [lat, lon] coordinates
     * @param string $profile 'bike', 'mtb', 'racingbike', 'car', 'foot'
     * @param array $options Additional options
     * @return array GraphHopper response
     */
    public function route(array $points, string $profile = 'bike', array $options = []): array
    {
        $cacheKey = "graphhopper:route:" . md5(json_encode($points) . $profile . json_encode($options));
        
        return Cache::remember($cacheKey, now()->addMinutes(60), function () use ($points, $profile, $options) {
            // Build URL with multiple point parameters
            $url = "{$this->baseUrl}/route";
            $queryParams = [];
            
            // Add key
            $queryParams[] = "key={$this->apiKey}";
            
            // Add profile
            $queryParams[] = "profile={$profile}";
            
            // Add all points as separate parameters
            foreach ($points as $point) {
                $queryParams[] = "point={$point[0]},{$point[1]}";
            }
            
            // Add other parameters
            $queryParams[] = "points_encoded=false";
            $queryParams[] = "elevation=false";
            $queryParams[] = "instructions=true";
            $queryParams[] = "calc_points=true";
            
            // Add custom options from RouteService
            foreach ($options as $key => $value) {
                if (!in_array($key, ['points_encoded', 'elevation', 'instructions', 'calc_points', 'seed', 'round_trip_points'])) {
                    if (is_bool($value)) {
                        $queryParams[] = "{$key}=" . ($value ? 'true' : 'false');
                    } else {
                        $queryParams[] = "{$key}=" . urlencode($value);
                    }
                }
            }
            
            $fullUrl = $url . '?' . implode('&', $queryParams);

            Log::info('GraphHopper route request', [
                'points_count' => count($points),
                'profile' => $profile,
                'start' => $points[0] ?? null,
                'end' => $points[count($points) - 1] ?? null,
            ]);

            $response = Http::timeout(30)->get($fullUrl);

            if ($response->failed()) {
                $error = $response->json();
                Log::error('GraphHopper route error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'error' => $error,
                ]);
                throw new \Exception('GraphHopper route error: ' . ($error['message'] ?? $response->body()));
            }

            $data = $response->json();

            Log::info('GraphHopper route success', [
                'paths_count' => count($data['paths'] ?? []),
                'distance_km' => isset($data['paths'][0]) ? round($data['paths'][0]['distance'] / 1000, 2) : null,
                'time_min' => isset($data['paths'][0]) ? round($data['paths'][0]['time'] / 60000, 2) : null,
            ]);

            return $data;
        });
    }

    /**
     * Check if GraphHopper is healthy
     */
    public function health(): bool
    {
        try {
            $response = Http::timeout(5)->get("{$this->baseUrl}/health");
            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('GraphHopper health check failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Get info about GraphHopper instance
     */
    public function info(): ?array
    {
        try {
            $response = Http::timeout(5)->get("{$this->baseUrl}/info");
            return $response->successful() ? $response->json() : null;
        } catch (\Exception $e) {
            Log::warning('GraphHopper info failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Clear cache for specific parameters
     */
    public function clearCache(?string $pattern = null): void
    {
        if ($pattern) {
            Cache::flush(); // In production, use Redis SCAN to delete specific keys
        } else {
            Cache::flush();
        }
    }
}
