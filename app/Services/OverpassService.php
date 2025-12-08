<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class OverpassService
{
    protected string $baseUrl = 'https://overpass-api.de/api/interpreter';
    
    /**
     * Find POIs (Points of Interest) within a radius around coordinates
     * 
     * @param array $center [lat, lng]
     * @param int $radiusMeters Search radius in meters
     * @param array $types POI types to search for
     * @return array
     */
    public function findPOIsNearby(array $center, int $radiusMeters = 5000, array $types = []): array
    {
        [$lat, $lng] = $center;
        
        // Cache key based on location and types
        $cacheKey = 'overpass_poi_' . md5("{$lat},{$lng},{$radiusMeters}_" . implode(',', $types));
        
        return Cache::remember($cacheKey, 3600, function () use ($lat, $lng, $radiusMeters, $types) {
            $query = $this->buildPOIQuery($lat, $lng, $radiusMeters, $types);
            
            try {
                Log::info('Overpass API request', [
                    'center' => [$lat, $lng],
                    'radius' => $radiusMeters,
                    'types' => $types,
                ]);
                
                // Overpass API expects query as form data with 'data' parameter
                $response = Http::timeout(30)
                    ->asForm()
                    ->post($this->baseUrl, [
                        'data' => $query,
                    ]);
                
                if ($response->successful()) {
                    $data = $response->json();
                    $pois = $this->formatPOIs($data['elements'] ?? []);
                    
                    Log::info('Overpass API success', [
                        'pois_found' => count($pois),
                    ]);
                    
                    return $pois;
                }
                
                Log::error('Overpass API error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                
            } catch (\Exception $e) {
                Log::error('Overpass API exception', [
                    'error' => $e->getMessage(),
                ]);
            }
            
            return [];
        });
    }
    
    /**
     * Find scenic waypoints for a route
     * Looks for natural features, viewpoints, and quiet areas
     * 
     * @param array $center [lat, lng]
     * @param int $radiusMeters
     * @param string $preference Route preference (scenic, balanced, fastest)
     * @return array
     */
    public function findScenicWaypoints(array $center, int $radiusMeters = 10000, string $preference = 'balanced'): array
    {
        if ($preference === 'fastest') {
            return []; // No scenic waypoints for fastest routes
        }
        
        $types = match ($preference) {
            'scenic' => ['nature', 'viewpoint', 'water', 'park'],
            'balanced' => ['park', 'viewpoint'],
            default => [],
        };
        
        $pois = $this->findPOIsNearby($center, $radiusMeters, $types);
        
        // Return up to 3-4 well-distributed points
        return $this->selectBestWaypoints($pois, $center, $preference === 'scenic' ? 4 : 2);
    }
    
    /**
     * Find POIs along a route for enrichment
     * 
     * @param array $routeCoordinates Array of [lat, lng] points
     * @param array $preferences User preferences (horeca, sights, rest)
     * @return array
     */
    public function findPOIsAlongRoute(array $routeCoordinates, array $preferences = []): array
    {
        if (empty($routeCoordinates)) {
            return [];
        }
        
        // Sample points along the route (every ~8km to reduce API calls and prevent timeout)
        // Larger radius (3km) compensates for fewer sample points
        $samplePoints = $this->sampleRoutePoints($routeCoordinates, 8000);
        
        $allPOIs = [];
        $types = $this->getTypesFromPreferences($preferences);
        
        // Limit to max 4 sample points to prevent timeout (4 API calls instead of 8+)
        $samplePoints = array_slice($samplePoints, 0, 4);
        
        foreach ($samplePoints as $point) {
            $pois = $this->findPOIsNearby($point, 3000, $types); // 3km radius for wider coverage
            $allPOIs = array_merge($allPOIs, $pois);
        }
        
        // Remove duplicates and limit to 50 total POIs
        return array_slice($this->deduplicatePOIs($allPOIs), 0, 50);
    }
    
    /**
     * Build Overpass QL query for POIs
     */
    protected function buildPOIQuery(float $lat, float $lng, int $radius, array $types): string
    {
        $queries = [];
        
        foreach ($types as $type) {
            switch ($type) {
                case 'nature':
                    $queries[] = 'node["natural"="wood"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'way["natural"="wood"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'node["landuse"="forest"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'way["landuse"="forest"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    break;
                case 'viewpoint':
                    $queries[] = 'node["tourism"="viewpoint"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    break;
                case 'water':
                    $queries[] = 'node["natural"="water"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'way["natural"="water"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'node["waterway"="river"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'way["waterway"="river"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    break;
                case 'park':
                    $queries[] = 'node["leisure"="park"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'way["leisure"="park"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    break;
                case 'horeca':
                    $queries[] = 'node["amenity"~"cafe|restaurant|bar|pub|fast_food|food_court|biergarten"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'node["shop"="bakery"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'node["cuisine"="friture"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'node["amenity"="cafe"]["cuisine"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    break;
                case 'sights':
                    $queries[] = 'node["tourism"~"attraction|museum|castle|monument"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'node["historic"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    break;
                case 'rest':
                    $queries[] = 'node["amenity"="bench"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    $queries[] = 'node["leisure"="picnic_table"](around:' . $radius . ',' . $lat . ',' . $lng . ');';
                    break;
            }
        }
        
        if (empty($queries)) {
            return '';
        }
        
        $queryString = implode("\n  ", $queries);
        
        return '[out:json][timeout:25];
(
  ' . $queryString . '
);
out body center;';
    }
    
    /**
     * Format Overpass API response to simplified POI structure
     */
    protected function formatPOIs(array $elements): array
    {
        $pois = [];
        
        foreach ($elements as $element) {
            // Get coordinates (node has lat/lon, way/relation has center)
            if ($element['type'] === 'node') {
                $lat = $element['lat'];
                $lng = $element['lon'];
            } elseif (isset($element['center'])) {
                $lat = $element['center']['lat'];
                $lng = $element['center']['lon'];
            } else {
                continue; // Skip if no coordinates
            }
            
            $tags = $element['tags'] ?? [];
            
            $pois[] = [
                'id' => $element['id'],
                'type' => $this->determinePOIType($tags),
                'name' => $tags['name'] ?? null,
                'lat' => $lat,
                'lng' => $lng,
                'tags' => $tags,
            ];
        }
        
        return $pois;
    }
    
    /**
     * Determine POI type from OSM tags
     */
    protected function determinePOIType(array $tags): string
    {
        if (isset($tags['natural'])) {
            if (in_array($tags['natural'], ['wood', 'forest'])) return 'nature';
            if ($tags['natural'] === 'water') return 'water';
        }
        
        if (isset($tags['tourism'])) {
            if ($tags['tourism'] === 'viewpoint') return 'viewpoint';
            return 'sights';
        }
        
        if (isset($tags['leisure'])) {
            if ($tags['leisure'] === 'park') return 'park';
        }
        
        if (isset($tags['amenity'])) {
            if (in_array($tags['amenity'], ['cafe', 'restaurant', 'bar'])) return 'horeca';
            if ($tags['amenity'] === 'bench') return 'rest';
        }
        
        if (isset($tags['historic'])) {
            return 'sights';
        }
        
        return 'unknown';
    }
    
    /**
     * Select best waypoints from POIs, well-distributed around center
     */
    protected function selectBestWaypoints(array $pois, array $center, int $maxWaypoints = 3): array
    {
        if (empty($pois)) {
            return [];
        }
        
        // Prioritize viewpoints and nature
        usort($pois, function ($a, $b) {
            $priority = ['viewpoint' => 1, 'nature' => 2, 'water' => 3, 'park' => 4];
            $aPriority = $priority[$a['type']] ?? 99;
            $bPriority = $priority[$b['type']] ?? 99;
            return $aPriority <=> $bPriority;
        });
        
        $selected = [];
        $minDistanceBetweenPoints = 2000; // Minimum 2km between waypoints
        
        foreach ($pois as $poi) {
            // Check if far enough from already selected points
            $tooClose = false;
            foreach ($selected as $selectedPoi) {
                $distance = $this->calculateDistance(
                    [$poi['lat'], $poi['lng']],
                    [$selectedPoi['lat'], $selectedPoi['lng']]
                );
                if ($distance < $minDistanceBetweenPoints) {
                    $tooClose = true;
                    break;
                }
            }
            
            if (!$tooClose) {
                $selected[] = $poi;
            }
            
            if (count($selected) >= $maxWaypoints) {
                break;
            }
        }
        
        return $selected;
    }
    
    /**
     * Sample points along a route at regular intervals
     */
    protected function sampleRoutePoints(array $coordinates, int $intervalMeters = 5000): array
    {
        $samples = [];
        $totalDistance = 0;
        $lastSampleDistance = 0;
        
        for ($i = 1; $i < count($coordinates); $i++) {
            $segmentDistance = $this->calculateDistance($coordinates[$i - 1], $coordinates[$i]);
            $totalDistance += $segmentDistance;
            
            if ($totalDistance - $lastSampleDistance >= $intervalMeters) {
                $samples[] = $coordinates[$i];
                $lastSampleDistance = $totalDistance;
            }
        }
        
        return $samples;
    }
    
    /**
     * Get POI types from user preferences
     */
    protected function getTypesFromPreferences(array $preferences): array
    {
        $types = [];
        
        if ($preferences['horeca'] ?? false) {
            $types[] = 'horeca';
        }
        
        if ($preferences['sights'] ?? false) {
            $types[] = 'sights';
        }
        
        if ($preferences['rest'] ?? false) {
            $types[] = 'rest';
        }
        
        return $types;
    }
    
    /**
     * Remove duplicate POIs (same location or very close)
     */
    protected function deduplicatePOIs(array $pois): array
    {
        $unique = [];
        $minDistance = 50; // 50m minimum distance
        
        foreach ($pois as $poi) {
            $isDuplicate = false;
            
            foreach ($unique as $uniquePoi) {
                $distance = $this->calculateDistance(
                    [$poi['lat'], $poi['lng']],
                    [$uniquePoi['lat'], $uniquePoi['lng']]
                );
                
                if ($distance < $minDistance) {
                    $isDuplicate = true;
                    break;
                }
            }
            
            if (!$isDuplicate) {
                $unique[] = $poi;
            }
        }
        
        return $unique;
    }
    
    /**
     * Calculate distance between two points in meters (Haversine formula)
     */
    protected function calculateDistance(array $point1, array $point2): float
    {
        [$lat1, $lng1] = $point1;
        [$lat2, $lng2] = $point2;
        
        $earthRadius = 6371000; // meters
        
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        
        return $earthRadius * $c;
    }
}
