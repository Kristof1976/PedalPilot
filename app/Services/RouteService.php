<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RouteService
{
    protected GraphHopperService $graphhopper;
    protected OverpassService $overpass;
    protected string $geocodeApiKey;

    public function __construct(GraphHopperService $graphhopper, OverpassService $overpass)
    {
        $this->graphhopper = $graphhopper;
        $this->overpass = $overpass;
        $this->geocodeApiKey = config('services.openroute.key'); // Keep ORS for geocoding
    }

    /**
     * Generate a cycling route based on criteria
     */
    public function generateRoute(array $criteria): array
    {
        $coordinates = $this->getCoordinates($criteria['startLocation']);

        if (!$coordinates) {
            throw new \Exception('Could not geocode start location');
        }

        // Convert from [lng, lat] to [lat, lng] for GraphHopper
        $startLatLon = [$coordinates[1], $coordinates[0]];

        // If it's a loop, use GraphHopper's native roundtrip
        if ($criteria['isLoop']) {
            return $this->generateLoopRoute($startLatLon, $criteria);
        }

        return $this->generatePointToPointRoute($startLatLon, $criteria);
    }

    /**
     * Public method to geocode a location
     */
    public function geocodeLocation(string $location): ?array
    {
        return $this->getCoordinates($location);
    }

    /**
     * Generate route from pre-geocoded coordinates
     */
    public function generateRouteFromCoordinates(?array $startCoords, ?array $endCoords, array $criteria): array
    {
        if (!$startCoords) {
            throw new \Exception('Invalid start coordinates');
        }

        // Convert from [lng, lat] to [lat, lng] for GraphHopper
        $startLatLon = [$startCoords[1], $startCoords[0]];

        // If it's a loop, use GraphHopper's native roundtrip
        if ($criteria['isLoop']) {
            return $this->generateLoopRoute($startLatLon, $criteria);
        }

        // Point-to-point route
        if ($endCoords) {
            $endLatLon = [$endCoords[1], $endCoords[0]];
            return $this->generateDirectRoute($startLatLon, $endLatLon, $criteria);
        }

        // Fallback: generate destination based on distance
        $distance = $criteria['distance'] ?? 10;
        $bearing = ($criteria['variantIndex'] ?? 0) * 90 + 45; // 45, 135, 225 degrees
        $destination = $this->calculateDestinationWithBearing($startLatLon, $distance, $bearing);
        
        return $this->generateDirectRoute($startLatLon, $destination, $criteria);
    }

    /**
     * Generate a loop route using GraphHopper's roundtrip algorithm
     * Now with intelligent waypoint selection based on user preferences
     */
    protected function generateLoopRoute(array $startLatLon, array $criteria): array
    {
        $distance = ($criteria['distance'] ?? 25) * 1000; // Convert km to meters
        $profile = $this->getGraphHopperProfile($criteria['routeType'] ?? 'recreatief');
        $preference = $criteria['routePreference'] ?? 'balanced';
        
        // Check if user specified waypoints (tussenstops) - THIS TAKES PRIORITY!
        $hasUserWaypoints = !empty($criteria['waypoints']) || !empty($criteria['waypointCoords']);
        
        // If user specified waypoints, geocode them (or use pre-geocoded) and create a multi-point route
        if ($hasUserWaypoints) {
            $waypointCoords = [];
            
            // Use pre-geocoded coordinates if available
            if (!empty($criteria['waypointCoords'])) {
                Log::info('🎯 Using pre-geocoded waypoints for loop', [
                    'waypoint_count' => count($criteria['waypointCoords']),
                ]);
                
                foreach ($criteria['waypointCoords'] as $coords) {
                    $waypointCoords[] = [$coords[1], $coords[0]]; // Convert from [lng, lat] to [lat, lng]
                }
            }
            // Fallback: geocode waypoints (slower)
            elseif (!empty($criteria['waypoints'])) {
                Log::info('🎯 User waypoints detected, geocoding...', ['waypoints' => $criteria['waypoints']]);
                
                foreach ($criteria['waypoints'] as $waypoint) {
                    Log::info('Geocoding waypoint', ['waypoint' => $waypoint]);
                    $coords = $this->geocodeWaypoint($waypoint);
                    if ($coords) {
                        Log::info('✅ Waypoint geocoded', ['waypoint' => $waypoint, 'coords' => $coords]);
                        $waypointCoords[] = [$coords[1], $coords[0]]; // Convert to [lat, lng]
                    } else {
                        Log::warning('❌ Failed to geocode waypoint', ['waypoint' => $waypoint]);
                    }
                }
            }
            
            // If we successfully geocoded waypoints, use them
            if (!empty($waypointCoords)) {
                return $this->generateLoopWithWaypoints($startLatLon, $waypointCoords, $distance, $profile, $criteria);
            } else {
                Log::warning('No waypoints could be geocoded, falling back to intelligent routing');
            }
        }
        
        // Check if we should use intelligent POI-based waypoints
        $useIntelligentWaypoints = $this->shouldUseIntelligentWaypoints($criteria);
        
        if ($useIntelligentWaypoints) {
            // Use POI-based routing for scenic routes or when preferences are set
            return $this->generateIntelligentLoopRoute($startLatLon, $distance, $profile, $criteria);
        }
        
        // Standard roundtrip with TRULY random seeds for maximum variety
        $variantIndex = $criteria['variantIndex'] ?? 0;
        
        // Use timestamp + variant index for truly unique seeds each time
        $baseSeed = time() + ($variantIndex * 100000);
        $seeds = [
            $baseSeed,
            $baseSeed + 50000,
            $baseSeed + 100000,
        ];
        $waypointCounts = [3, 4, 5]; // Vary waypoint count too
        
        $options = [
            'round_trip_points' => $waypointCounts[$variantIndex % 3],
            'seed' => $seeds[$variantIndex % 3],
        ];
        
        // Apply route preference optimizations
        $options = $this->applyRoutePreference($options, $preference, true);
        
        Log::info('GraphHopper roundtrip request', [
            'start' => $startLatLon,
            'distance_m' => $distance,
            'profile' => $profile,
            'preference' => $preference,
            'options' => $options,
        ]);
        
        $response = $this->graphhopper->roundtrip($startLatLon, $distance, $profile, $options);
        
        $route = $this->formatGraphHopperResponse($response, $criteria);
        
        // Only enrich FIRST variant with POIs to prevent timeout
        if (($criteria['variantIndex'] ?? 0) === 0 && !empty($criteria['preferences'])) {
            $route = $this->enrichRouteWithPOIs($route, $criteria['preferences']);
        }
        
        return $route;
    }
    
    /**
     * Generate a loop route that goes through user-specified waypoints
     */
    protected function generateLoopWithWaypoints(array $start, array $waypointCoords, int $targetDistance, string $profile, array $criteria): array
    {
        $variantIndex = $criteria['variantIndex'] ?? 0;
        
        // For loops with waypoints, we need to ensure the route is long enough
        // Strategy: Create a scenic detour that reaches target distance
        
        // Calculate distance if we just did start -> waypoints -> start
        $directDistance = $this->estimateRouteDistance($start, $waypointCoords);
        $needsDetour = ($directDistance < $targetDistance * 0.8); // Less than 80% of target
        
        // Create variation by changing waypoint order per variant
        $orderedWaypoints = $waypointCoords;
        if ($variantIndex === 1) {
            $orderedWaypoints = array_reverse($waypointCoords);
        } elseif ($variantIndex === 2 && count($waypointCoords) > 1) {
            // Shuffle for third variant
            shuffle($orderedWaypoints);
        }
        
        // Build route points
        $points = [$start];
        $points = array_merge($points, $orderedWaypoints);
        
        // Add scenic detour points if needed to reach target distance
        if ($needsDetour) {
            $detourCount = 1 + $variantIndex; // 1, 2, or 3 detour points for variation
            
            for ($i = 0; $i < $detourCount; $i++) {
                $lastPoint = end($points);
                $angle = (360 / ($detourCount + 1)) * ($i + 1) * (pi() / 180);
                $distance = 0.02; // ~2km in degrees
                
                $detourPoint = [
                    $lastPoint[0] + ($distance * cos($angle)),
                    $lastPoint[1] + ($distance * sin($angle)),
                ];
                
                $points[] = $detourPoint;
            }
        }
        
        $points[] = $start; // Close the loop
        
        Log::info('🔄 Generating loop with user waypoints (variant ' . $variantIndex . ')', [
            'start' => $start,
            'waypoints_count' => count($waypointCoords),
            'total_points' => count($points),
            'estimated_direct_distance' => $directDistance,
            'target_distance' => $targetDistance,
            'needs_detour' => $needsDetour,
            'variant' => $variantIndex,
        ]);
        
        // Use GraphHopper multi-point routing (without flexible mode for free tier)
        $preference = $criteria['routePreference'] ?? 'balanced';
        $options = $this->applyRoutePreference([], $preference, false);
        
        // Note: Free tier does NOT support alternative_route or ch.disable
        // Create variation through waypoint ordering instead
        
        $response = $this->graphhopper->route($points, $profile, $options);
        
        $route = $this->formatGraphHopperResponse($response, $criteria);
        
        // Enrich first variant with POIs
        if ($variantIndex === 0 && !empty($criteria['preferences'])) {
            $route = $this->enrichRouteWithPOIs($route, $criteria['preferences']);
        }
        
        return $route;
    }
    
    /**
     * Estimate total distance for a route through waypoints (rough calculation)
     */
    protected function estimateRouteDistance(array $start, array $waypoints): float
    {
        $totalDistance = 0;
        $currentPoint = $start;
        
        foreach ($waypoints as $waypoint) {
            $totalDistance += $this->calculateDistance($currentPoint, $waypoint);
            $currentPoint = $waypoint;
        }
        
        // Add distance back to start
        $totalDistance += $this->calculateDistance($currentPoint, $start);
        
        return $totalDistance;
    }

    /**
     * Determine if we should use intelligent POI-based waypoints
     */
    protected function shouldUseIntelligentWaypoints(array $criteria): bool
    {
        // Use intelligent waypoints for scenic routes
        if (($criteria['routePreference'] ?? 'balanced') === 'scenic') {
            return true;
        }
        
        // Use intelligent waypoints if user has specific preferences
        $preferences = $criteria['preferences'] ?? [];
        if (!empty($preferences['horeca']) || !empty($preferences['sights']) || !empty($preferences['rest'])) {
            return true;
        }
        
        // Use intelligent waypoints for terrain preferences
        $terrain = $criteria['terrain'] ?? [];
        if (!empty($terrain)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Generate loop route with intelligent waypoint selection based on POIs
     */
    protected function generateIntelligentLoopRoute(array $startLatLon, int $distance, string $profile, array $criteria): array
    {
        $preference = $criteria['routePreference'] ?? 'balanced';
        $searchRadius = (int) ($distance * 0.8); // Search within 80% for tighter clustering
        
        Log::info('🎯 Generating intelligent loop route', [
            'start' => $startLatLon,
            'distance_m' => $distance,
            'preference' => $preference,
            'search_radius' => $searchRadius,
            'criteria' => $criteria,
        ]);
        
        // Find strategic waypoints based on user preferences
        $waypoints = $this->findStrategicWaypoints($startLatLon, $searchRadius, $criteria);
        
        // ALWAYS use roundtrip for proper loop routes
        $variantIndex = $criteria['variantIndex'] ?? 0;
        
        // Use timestamp + variant index for truly unique seeds each time
        $baseSeed = time() + ($variantIndex * 100000);
        $seeds = [
            $baseSeed,
            $baseSeed + 50000,
            $baseSeed + 100000,
        ];
        $waypointCounts = [3, 4, 5]; // Vary waypoint count
        
        $options = [
            'round_trip_points' => $waypointCounts[$variantIndex % 3],
            'seed' => $seeds[$variantIndex % 3],
            'disable_cache' => true, // Force fresh routes every time
        ];
        $options = $this->applyRoutePreference($options, $preference, true);
        
        Log::info('Using GraphHopper roundtrip', [
            'distance' => $distance,
            'round_trip_points' => $options['round_trip_points'],
            'seed' => $options['seed'],
            'waypoints_found' => count($waypoints),
        ]);
        
        $response = $this->graphhopper->roundtrip($startLatLon, $distance, $profile, $options);
        
        $route = $this->formatGraphHopperResponse($response, $criteria);
        
        // Only enrich FIRST variant with POIs to prevent timeout (variants share same area anyway)
        if (($criteria['variantIndex'] ?? 0) === 0 && !empty($criteria['preferences'])) {
            Log::info('🔍 Enriching route with POIs (first variant only)', [
                'has_preferences' => !empty($criteria['preferences']),
                'preferences' => $criteria['preferences'] ?? [],
            ]);
            
            $route = $this->enrichRouteWithPOIs($route, $criteria['preferences']);
        } elseif (!empty($criteria['preferences'])) {
            Log::info('⏭️ Skipping POI enrichment for variant ' . ($criteria['variantIndex'] ?? 0) . ' (already enriched in first variant)');
        } else {
            Log::warning('⚠️ No preferences set, skipping POI enrichment');
        }
        
        // Add waypoint info to route
        if (!empty($waypoints)) {
            $route['strategic_waypoints'] = $waypoints;
            Log::info('✅ Added strategic waypoints to route', ['count' => count($waypoints)]);
        }
        
        return $route;
    }
    
    /**
     * Find strategic waypoints based on user preferences and terrain
     */
    protected function findStrategicWaypoints(array $center, int $searchRadius, array $criteria): array
    {
        $preference = $criteria['routePreference'] ?? 'balanced';
        $preferences = $criteria['preferences'] ?? [];
        $terrain = $criteria['terrain'] ?? [];
        $variantIndex = $criteria['variantIndex'] ?? 0;
        
        // Determine which POI types to search for
        $poiTypes = $this->determinePOITypes($preferences, $terrain, $preference);
        
        if (empty($poiTypes)) {
            return [];
        }
        
        try {
            // Find POIs using Overpass
            $pois = $this->overpass->findPOIsNearby($center, $searchRadius, $poiTypes);
            
            if (empty($pois)) {
                return [];
            }
            
            // Select best waypoints (well-distributed, prioritized by type)
            $numWaypoints = $this->getRoundTripPoints($preference) - 1; // -1 because start/end is same
            return $this->selectStrategicWaypoints($pois, $center, $numWaypoints, $variantIndex);
            
        } catch (\Exception $e) {
            Log::warning('Failed to find strategic waypoints', [
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }
    
    /**
     * Determine which POI types to search for based on preferences
     */
    protected function determinePOITypes(array $preferences, array $terrain, string $preference): array
    {
        $types = [];
        
        // User preference-based POI types
        if (!empty($preferences['horeca'])) {
            $types[] = 'horeca';
        }
        if (!empty($preferences['sights'])) {
            $types[] = 'sights';
        }
        if (!empty($preferences['rest'])) {
            $types[] = 'rest';
        }
        
        // Terrain-based POI types
        if (in_array('natuur', $terrain) || $preference === 'scenic') {
            $types[] = 'nature';
            $types[] = 'park';
            $types[] = 'viewpoint';
            $types[] = 'water';
        }
        
        if (in_array('stad', $terrain)) {
            $types[] = 'sights';
            $types[] = 'horeca';
        }
        
        if (in_array('gemengd', $terrain)) {
            $types[] = 'park';
            $types[] = 'viewpoint';
        }
        
        // For scenic routes, always add nature types
        if ($preference === 'scenic' && !in_array('nature', $types)) {
            $types[] = 'nature';
            $types[] = 'viewpoint';
        }
        
        return array_unique($types);
    }
    
    /**
     * Select best strategic waypoints from POIs
     */
    protected function selectStrategicWaypoints(array $pois, array $center, int $maxWaypoints, int $variantIndex = 0): array
    {
        if (empty($pois) || $maxWaypoints <= 0) {
            return [];
        }
        
        // Different priority for each variant to create variety
        $typePriorities = [
            // Variant 0: Prioritize viewpoints and nature
            0 => [
                'viewpoint' => 1,
                'nature' => 2,
                'water' => 3,
                'park' => 4,
                'sights' => 5,
                'horeca' => 6,
                'rest' => 7,
            ],
            // Variant 1: Prioritize sights and horeca
            1 => [
                'sights' => 1,
                'horeca' => 2,
                'viewpoint' => 3,
                'park' => 4,
                'nature' => 5,
                'water' => 6,
                'rest' => 7,
            ],
            // Variant 2: Balanced mix
            2 => [
                'water' => 1,
                'park' => 2,
                'horeca' => 3,
                'viewpoint' => 4,
                'nature' => 5,
                'sights' => 6,
                'rest' => 7,
            ],
        ];
        
        $typePriority = $typePriorities[$variantIndex % 3] ?? $typePriorities[0];
        
        // Sort by priority and distance
        usort($pois, function ($a, $b) use ($typePriority, $center) {
            $aPriority = $typePriority[$a['type']] ?? 99;
            $bPriority = $typePriority[$b['type']] ?? 99;
            
            if ($aPriority !== $bPriority) {
                return $aPriority <=> $bPriority;
            }
            
            // Same priority, sort by distance from center
            $distA = $this->calculateDistance($center, [$a['lat'], $a['lng']]);
            $distB = $this->calculateDistance($center, [$b['lat'], $b['lng']]);
            return $distA <=> $distB;
        });
        
        // Select waypoints ensuring good distribution
        $selected = [];
        // Use VERY different spacing strategies for each variant to create truly different routes
        $spacingStrategies = [
            0 => 0.5,  // Variant 1: tight clustering (50% of ideal spacing)
            1 => 0.7,  // Variant 2: medium spacing (70%)
            2 => 0.9,  // Variant 3: wide spacing (90%)
        ];
        $spacingMultiplier = $spacingStrategies[$variantIndex % 3];
        $targetDistance = 30000; // Base distance for spacing calculation
        $minDistanceBetweenPoints = max(2000, (int)($targetDistance / ($maxWaypoints + 1) * $spacingMultiplier));
        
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

    /**
     * Generate point-to-point route using GraphHopper
     */
    protected function generatePointToPointRoute(array $startLatLon, array $criteria): array
    {
        // If endLocation is provided, geocode it
        if (!empty($criteria['endLocation'])) {
            $endCoords = $this->getCoordinates($criteria['endLocation']);
            
            if (!$endCoords) {
                throw new \Exception('Could not geocode end location');
            }
            
            $endLatLon = [$endCoords[1], $endCoords[0]];
            return $this->generateDirectRoute($startLatLon, $endLatLon, $criteria);
        }
        
        // Fallback: generate destination based on distance
        $distance = $criteria['distance'] ?? 10;
        $bearing = ($criteria['variantIndex'] ?? 0) * 90 + 45;
        $destination = $this->calculateDestinationWithBearing($startLatLon, $distance, $bearing);
        
        return $this->generateDirectRoute($startLatLon, $destination, $criteria);
    }

    /**
     * Generate direct A->B route with optional waypoints for variation
     */
    protected function generateDirectRoute(array $start, array $end, array $criteria): array
    {
        $profile = $this->getGraphHopperProfile($criteria['routeType'] ?? 'recreatief');
        $preference = $criteria['routePreference'] ?? 'balanced';
        
        // Start with basic route points
        $points = [$start];
        
        $hasUserWaypoints = !empty($criteria['waypointCoords']) || !empty($criteria['waypoints']);
        
        // Add user-defined waypoints - check for pre-geocoded coordinates first
        if (!empty($criteria['waypointCoords'])) {
            // Use pre-geocoded coordinates (much faster!)
            Log::info('Using pre-geocoded waypoint coordinates', [
                'waypoint_count' => count($criteria['waypointCoords']),
                'coordinates' => $criteria['waypointCoords'],
            ]);
            
            foreach ($criteria['waypointCoords'] as $index => $coords) {
                // Convert from [lng, lat] to [lat, lng]
                $points[] = [$coords[1], $coords[0]];
                Log::info("  Waypoint {$index}: [{$coords[1]}, {$coords[0]}]");
            }
        }
        elseif (!empty($criteria['waypoints'])) {
            // Fallback: geocode waypoints (slower, only if not pre-geocoded)
            Log::info('Geocoding user waypoints for A→B route', [
                'waypoint_count' => count($criteria['waypoints']),
                'waypoints' => $criteria['waypoints'],
            ]);
            
            foreach ($criteria['waypoints'] as $index => $waypoint) {
                $startTime = microtime(true);
                $coords = $this->geocodeWaypoint($waypoint); // Use Nominatim-first geocoding
                $elapsed = round((microtime(true) - $startTime) * 1000);
                
                if ($coords) {
                    // Convert from [lng, lat] to [lat, lng]
                    $points[] = [$coords[1], $coords[0]];
                    Log::info('✅ Waypoint geocoded', [
                        'waypoint' => $waypoint,
                        'coords' => $coords,
                        'elapsed_ms' => $elapsed,
                    ]);
                } else {
                    Log::warning('❌ Failed to geocode waypoint', [
                        'waypoint' => $waypoint,
                        'elapsed_ms' => $elapsed,
                    ]);
                }
            }
        }
        
        // Add end point
        $points[] = $end;
        
        Log::info('Route points before distance adjustment', [
            'point_count' => count($points),
            'has_user_waypoints' => $hasUserWaypoints,
        ]);
        
        // Check if user wants a longer route (via distance parameter)
        $variantIndex = $criteria['variantIndex'] ?? 0;
        $requestedDistance = isset($criteria['distance']) && $criteria['distance'] > 0 ? $criteria['distance'] * 1000 : null;
        
        if ($requestedDistance && $hasUserWaypoints) {
            // Estimate current route distance through all waypoints
            $estimatedDistance = 0;
            for ($i = 0; $i < count($points) - 1; $i++) {
                $estimatedDistance += $this->calculateDistance($points[$i], $points[$i + 1]);
            }
            
            $wantsLongerRoute = $requestedDistance > $estimatedDistance * 1.15;
            
            Log::info('Distance check for user waypoint route', [
                'requested_km' => round($requestedDistance / 1000, 1),
                'estimated_km' => round($estimatedDistance / 1000, 1),
                'wants_longer' => $wantsLongerRoute,
            ]);
            
            // Add detour waypoints between user waypoints to extend the route
            // BUT: GraphHopper API has max 5 waypoints limit!
            if ($wantsLongerRoute) {
                $totalPoints = count($points);
                
                // Only add detours if we won't exceed GraphHopper's 5-point limit
                if ($totalPoints <= 3) {
                    // We can safely add 1 detour point (3 + 1 = 4, still under 5)
                    $p1 = $points[0]; // Start
                    $p2 = $points[1]; // First waypoint
                    
                    $midLat = ($p1[0] + $p2[0]) / 2;
                    $midLng = ($p1[1] + $p2[1]) / 2;
                    
                    $dx = $p2[1] - $p1[1];
                    $dy = $p2[0] - $p1[0];
                    
                    // Use different offset directions and magnitudes per variant
                    $offsetConfigs = [
                        ['multiplier' => 0.35, 'angle' => 90],   // Perpendicular right
                        ['multiplier' => 0.4, 'angle' => -90],   // Perpendicular left
                        ['multiplier' => 0.45, 'angle' => 60],   // Diagonal
                    ];
                    $config = $offsetConfigs[$variantIndex % 3];
                    
                    // Apply rotation to create different detour angles
                    $angleRad = deg2rad($config['angle']);
                    $offsetLng = (-$dy * cos($angleRad) - $dx * sin($angleRad)) * $config['multiplier'];
                    $offsetLat = (-$dy * sin($angleRad) + $dx * cos($angleRad)) * $config['multiplier'];
                    
                    $detourPoint = [$midLat + $offsetLat, $midLng + $offsetLng];
                    
                    // Insert detour after start point
                    array_splice($points, 1, 0, [$detourPoint]);
                    
                    Log::info('Added single detour waypoint to extend route', [
                        'variant' => $variantIndex,
                        'old_point_count' => $totalPoints,
                        'new_point_count' => count($points),
                    ]);
                } else {
                    Log::warning('Cannot add detours - already at/near GraphHopper 5-point limit', [
                        'current_points' => $totalPoints,
                        'max_allowed' => 5,
                    ]);
                }
            }
        }
        
        // If no user waypoints, decide whether to add intelligent or geometric waypoints
        elseif (!$hasUserWaypoints) {
            // Calculate direct distance
            $directDistance = $this->calculateDistance($start, $end);
            
            // Determine if user wants scenic route (longer than direct)
            $wantsLongerRoute = $requestedDistance && ($requestedDistance > $directDistance * 1.15);
            
            // Check if user wants intelligent waypoints (POI-based)
            $useIntelligentWaypoints = $this->shouldUseIntelligentWaypoints($criteria);
            
            // For "fastest" preference: NEVER add waypoints (direct route always)
            if ($preference === 'fastest') {
                Log::info('Direct A→B route - fastest preference, no waypoints', [
                    'variant' => $variantIndex,
                    'direct_distance_km' => round($directDistance / 1000, 1),
                ]);
            }
            // Use intelligent (POI-based) waypoints if user has preferences/terrain/scenic
            elseif ($useIntelligentWaypoints) {
                $points = $this->findIntelligentWaypointsForRoute($start, $end, $criteria);
                
                // If user wants a longer route AND we have intelligent waypoints,
                // add geometric waypoints to make the route longer while keeping POIs
                if ($wantsLongerRoute && count($points) < 4) {
                    // Insert geometric detour waypoint between start and first POI
                    $firstPOI = $points[1] ?? $end;
                    
                    $midLat = ($start[0] + $firstPOI[0]) / 2;
                    $midLng = ($start[1] + $firstPOI[1]) / 2;
                    
                    $dx = $firstPOI[1] - $start[1];
                    $dy = $firstPOI[0] - $start[0];
                    
                    $offsetMultipliers = [0.25, -0.3, 0.35];
                    $offsetMultiplier = $offsetMultipliers[$variantIndex % 3];
                    
                    $offsetLng = -$dy * $offsetMultiplier * 1.5; // Larger offset for scenic route
                    $offsetLat = $dx * $offsetMultiplier * 1.5;
                    
                    $detourPoint = [$midLat + $offsetLat, $midLng + $offsetLng];
                    
                    // Insert detour after start point
                    array_splice($points, 1, 0, [$detourPoint]);
                    
                    Log::info('Added geometric detour to intelligent waypoint route', [
                        'variant' => $variantIndex,
                        'requested_distance_km' => round($requestedDistance / 1000, 1),
                        'waypoint_count' => count($points),
                    ]);
                }
                
                Log::info('Using intelligent POI waypoints for A→B route', [
                    'variant' => $variantIndex,
                    'preference' => $preference,
                    'has_preferences' => !empty($criteria['preferences']),
                    'has_terrain' => !empty($criteria['terrain']),
                    'wants_longer_route' => $wantsLongerRoute,
                    'final_waypoint_count' => count($points),
                ]);
            }
            // Add geometric waypoints for variation (balanced routes or longer distance)
            elseif ($wantsLongerRoute || $preference === 'balanced') {
                // Determine waypoint count based on distance request
                $waypointCount = $wantsLongerRoute ? 2 : 1;
                
                // Calculate midpoint with perpendicular offset
                $midLat = ($start[0] + $end[0]) / 2;
                $midLng = ($start[1] + $end[1]) / 2;
                
                $dx = $end[1] - $start[1];
                $dy = $end[0] - $start[0];
                
                // DIFFERENT offsets for ALL 3 variants
                $offsetMultipliers = [0.15, -0.2, 0.25]; // Smaller offsets for subtle variation
                $offsetMultiplier = $offsetMultipliers[$variantIndex % 3];
                
                // Increase offset significantly if user wants longer route
                if ($wantsLongerRoute) {
                    $offsetMultiplier *= 2.0; // Double the offset for scenic detours
                }
                
                $offsetLng = -$dy * $offsetMultiplier;
                $offsetLat = $dx * $offsetMultiplier;
                
                $waypoint = [$midLat + $offsetLat, $midLng + $offsetLng];
                $points = [$start, $waypoint];
                
                // Add second waypoint for extra distance if needed
                if ($waypointCount > 1) {
                    $secondWaypoint = [
                        $midLat - $offsetLat * 0.6,
                        $midLng - $offsetLng * 0.6,
                    ];
                    $points[] = $secondWaypoint;
                }
                
                $points[] = $end;
                
                Log::info('Added geometric waypoints for route variation', [
                    'variant' => $variantIndex,
                    'waypoint_count' => $waypointCount,
                    'offset_multiplier' => $offsetMultiplier,
                    'direct_distance_km' => round($directDistance / 1000, 1),
                    'requested_distance_km' => $requestedDistance ? round($requestedDistance / 1000, 1) : 'none',
                    'wants_longer_route' => $wantsLongerRoute,
                    'preference' => $preference,
                ]);
            } else {
                // Default: direct route (no special criteria)
                Log::info('Direct A→B route - no special criteria', [
                    'variant' => $variantIndex,
                    'preference' => $preference,
                    'direct_distance_km' => round($directDistance / 1000, 1),
                ]);
            }
        }
        
        Log::info('GraphHopper point-to-point request', [
            'points' => $points,
            'user_waypoints' => $criteria['waypoints'] ?? [],
            'profile' => $profile,
            'preference' => $preference,
        ]);
        
        // Apply route preference options
        $options = $this->applyRoutePreference([], $preference, false);
        
        $response = $this->graphhopper->route($points, $profile, $options);
        
        $route = $this->formatGraphHopperResponse($response, $criteria);
        
        // Only enrich FIRST variant with POIs to prevent timeout
        if (($criteria['variantIndex'] ?? 0) === 0 && !empty($criteria['preferences'])) {
            $route = $this->enrichRouteWithPOIs($route, $criteria['preferences']);
        }
        
        return $route;
    }
    
    /**
     * Find intelligent waypoints for point-to-point routes
     */
    protected function findIntelligentWaypointsForRoute(array $start, array $end, array $criteria): array
    {
        // Calculate midpoint and search radius
        $midLat = ($start[0] + $end[0]) / 2;
        $midLng = ($start[1] + $end[1]) / 2;
        $midPoint = [$midLat, $midLng];
        
        // Calculate distance between start and end
        $totalDistance = $this->calculateDistance($start, $end);
        $searchRadius = (int) min($totalDistance * 0.4, 15000); // Max 15km search radius
        
        // Find strategic waypoints along the route
        $preferences = $criteria['preferences'] ?? [];
        $terrain = $criteria['terrain'] ?? [];
        $preference = $criteria['routePreference'] ?? 'balanced';
        
        $poiTypes = $this->determinePOITypes($preferences, $terrain, $preference);
        
        if (empty($poiTypes)) {
            return [$start, $end];
        }
        
        try {
            $pois = $this->overpass->findPOIsNearby($midPoint, $searchRadius, $poiTypes);
            
            if (empty($pois)) {
                return [$start, $end];
            }
            
            // Select 1-2 waypoints between start and end
            $maxWaypoints = $preference === 'scenic' ? 2 : 1;
            $waypoints = $this->selectWaypointsAlongPath($pois, $start, $end, $maxWaypoints);
            
            if (empty($waypoints)) {
                return [$start, $end];
            }
            
            // Build route: start -> waypoint(s) -> end
            $points = [$start];
            foreach ($waypoints as $waypoint) {
                $points[] = [$waypoint['lat'], $waypoint['lng']];
            }
            $points[] = $end;
            
            Log::info('Added intelligent waypoints to point-to-point route', [
                'waypoint_count' => count($waypoints),
                'types' => array_map(fn($w) => $w['type'], $waypoints),
            ]);
            
            return $points;
            
        } catch (\Exception $e) {
            Log::warning('Failed to find intelligent waypoints for route', [
                'error' => $e->getMessage(),
            ]);
            return [$start, $end];
        }
    }
    
    /**
     * Select waypoints that are roughly along the path from start to end
     */
    protected function selectWaypointsAlongPath(array $pois, array $start, array $end, int $maxWaypoints): array
    {
        if (empty($pois)) {
            return [];
        }
        
        // Filter POIs that are reasonably close to the line between start and end
        $validPois = [];
        foreach ($pois as $poi) {
            $poiPoint = [$poi['lat'], $poi['lng']];
            $distanceFromPath = $this->distanceFromLine($poiPoint, $start, $end);
            
            // Only consider POIs within 5km of the direct path
            if ($distanceFromPath < 5000) {
                $poi['distance_from_path'] = $distanceFromPath;
                $validPois[] = $poi;
            }
        }
        
        if (empty($validPois)) {
            return [];
        }
        
        // Sort by priority and distance from path
        $typePriority = [
            'viewpoint' => 1,
            'nature' => 2,
            'sights' => 3,
            'water' => 4,
            'park' => 5,
            'horeca' => 6,
            'rest' => 7,
        ];
        
        usort($validPois, function ($a, $b) use ($typePriority) {
            $aPriority = $typePriority[$a['type']] ?? 99;
            $bPriority = $typePriority[$b['type']] ?? 99;
            
            if ($aPriority !== $bPriority) {
                return $aPriority <=> $bPriority;
            }
            
            return $a['distance_from_path'] <=> $b['distance_from_path'];
        });
        
        return array_slice($validPois, 0, $maxWaypoints);
    }
    
    /**
     * Calculate perpendicular distance from a point to a line (defined by two points)
     */
    protected function distanceFromLine(array $point, array $lineStart, array $lineEnd): float
    {
        [$px, $py] = $point;
        [$x1, $y1] = $lineStart;
        [$x2, $y2] = $lineEnd;
        
        // Calculate the perpendicular distance using the cross product formula
        $numerator = abs(($y2 - $y1) * $px - ($x2 - $x1) * $py + $x2 * $y1 - $y2 * $x1);
        $denominator = sqrt(pow($y2 - $y1, 2) + pow($x2 - $x1, 2));
        
        if ($denominator == 0) {
            return $this->calculateDistance($point, $lineStart);
        }
        
        // Convert from degrees to approximate meters (rough approximation)
        $distanceInDegrees = $numerator / $denominator;
        return $distanceInDegrees * 111320; // 1 degree ≈ 111.32km
    }

    /**
     * Calculate destination point with bearing
     */
    protected function calculateDestinationWithBearing(array $start, float $distance, float $bearing): array
    {
        [$lat, $lng] = $start;
        
        // Convert to radians
        $latRad = deg2rad($lat);
        $lngRad = deg2rad($lng);
        $bearingRad = deg2rad($bearing);
        
        // Earth radius in km
        $earthRadius = 6371;
        
        // Calculate new latitude
        $newLatRad = asin(
            sin($latRad) * cos($distance / $earthRadius) +
            cos($latRad) * sin($distance / $earthRadius) * cos($bearingRad)
        );
        
        // Calculate new longitude
        $newLngRad = $lngRad + atan2(
            sin($bearingRad) * sin($distance / $earthRadius) * cos($latRad),
            cos($distance / $earthRadius) - sin($latRad) * sin($newLatRad)
        );
        
        return [rad2deg($newLatRad), rad2deg($newLngRad)];
    }

    /**
     * Get GraphHopper profile based on route type
     * Free GraphHopper Cloud supports: bike, foot, car
     * Premium profiles (mtb, racingbike, etc.) require paid plan
     */
    protected function getGraphHopperProfile(string $routeType): string
    {
        // All cycling types use 'bike' profile in free tier
        return match ($routeType) {
            'sport', 'mtb', 'recreatief', 'sightseeing', 'familie' => 'bike',
            default => 'bike',
        };
    }

    /**
     * Format GraphHopper response to our frontend format
     */
    protected function formatGraphHopperResponse(array $response, array $criteria): array
    {
        if (!isset($response['paths'][0])) {
            throw new \Exception('No route found in GraphHopper response');
        }

        $path = $response['paths'][0];
        
        // GraphHopper returns coordinates already in [lat, lng] format for Leaflet
        $coordinates = $path['points']['coordinates'] ?? [];
        
        // Convert from [lng, lat] to [lat, lng] for Leaflet
        $routeCoordinates = array_map(function ($coord) {
            return [$coord[1], $coord[0]];
        }, $coordinates);

        return [
            'coordinates' => $routeCoordinates,
            'distance' => round($path['distance'] / 1000, 2), // meters to km
            'duration' => round($path['time'] / 60000, 0), // milliseconds to minutes
            'ascent' => $path['ascend'] ?? null,
            'descent' => $path['descend'] ?? null,
            'difficulty' => $criteria['difficulty'] ?? 'medium',
            'routeType' => $criteria['routeType'] ?? 'recreatief',
        ];
    }

    /**
     * Geocode a location string to coordinates using ORS geocoding
     */
    protected function getCoordinates(string $location): ?array
    {
        // Check if location is already coordinates (format: "lat, lng" or "lat,lng")
        if (preg_match('/^(-?\d+\.?\d*)\s*,\s*(-?\d+\.?\d*)$/', trim($location), $matches)) {
            $lat = (float) $matches[1];
            $lng = (float) $matches[2];
            
            // Validate coordinates
            if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                Log::info('Using direct coordinates', ['location' => $location, 'lat' => $lat, 'lng' => $lng]);
                return [$lng, $lat]; // [lng, lat] format
            }
        }

        // Use OpenRouteService Geocoding API
        $url = "https://api.openrouteservice.org/geocode/search";

        try {
            $response = Http::withHeaders([
                'Authorization' => $this->geocodeApiKey,
            ])->get($url, [
                'text' => $location,
                'size' => 1,
                'boundary.country' => 'BE', // Focus on Belgium
            ]);

            if ($response->successful()) {
                $data = $response->json();
                
                Log::info('Geocoding response', [
                    'location' => $location,
                    'found' => !empty($data['features']),
                ]);
                
                if (!empty($data['features'])) {
                    $coords = $data['features'][0]['geometry']['coordinates'];
                    return [$coords[0], $coords[1]]; // [lng, lat]
                }
            } else {
                Log::error('Geocoding API error', [
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Geocoding failed', ['location' => $location, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Search for a location using Nominatim (better for POI names)
     */
    protected function searchNominatim(string $query): ?array
    {
        try {
            // First try: with ", België" suffix and countrycodes
            $searchQuery = $query;
            if (stripos($query, 'België') === false && stripos($query, 'Belgium') === false) {
                $searchQuery = $query . ', België';
            }
            
            // 5 second timeout for first attempt
            $response = Http::timeout(5)->get('https://nominatim.openstreetmap.org/search', [
                'q' => $searchQuery,
                'format' => 'json',
                'limit' => 1,
                'addressdetails' => 1,
                'countrycodes' => 'be',
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (!empty($data)) {
                    $result = $data[0];
                    return [(float)$result['lon'], (float)$result['lat']]; // [lng, lat]
                }
            }
        } catch (\Exception $e) {
            // If timeout or error, try again WITHOUT ", België" suffix (faster)
            if (str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'timeout')) {
                Log::warning('Nominatim timeout with suffix, retrying without', ['query' => $query]);
                
                try {
                    $response = Http::timeout(5)->get('https://nominatim.openstreetmap.org/search', [
                        'q' => $query, // Original query without suffix
                        'format' => 'json',
                        'limit' => 1,
                        'addressdetails' => 1,
                        'countrycodes' => 'be',
                    ]);

                    if ($response->successful()) {
                        $data = $response->json();
                        if (!empty($data)) {
                            $result = $data[0];
                            Log::info('✅ Nominatim success on retry', ['query' => $query]);
                            return [(float)$result['lon'], (float)$result['lat']];
                        }
                    }
                } catch (\Exception $retryError) {
                    Log::error('Nominatim retry also failed', ['query' => $query, 'error' => $retryError->getMessage()]);
                }
            } else {
                Log::error('Nominatim search failed', ['query' => $query, 'error' => $e->getMessage()]);
            }
        }

        return null;
    }

    /**
     * Geocode with fallback to Nominatim for waypoints
     * Public method to allow pre-geocoding in controller
     */
    public function geocodeWaypoint(string $location): ?array
    {
        // First try Nominatim (better for POI names)
        $coords = $this->searchNominatim($location);
        
        if (!$coords) {
            // Fallback to ORS geocoding
            $coords = $this->getCoordinates($location);
        }
        
        return $coords;
    }

    /**
     * Get number of roundtrip waypoints based on route preference
     */
    protected function getRoundTripPoints(string $preference): int
    {
        return match ($preference) {
            'fastest' => 3,    // Was 2, meer punten = langere route
            'balanced' => 5,   // Was 3, meer punten voor betere afstand
            'scenic' => 7,     // Was 4, meer variatie
            default => 5,
        };
    }

    /**
     * Apply route preference optimizations to GraphHopper options
     */
    protected function applyRoutePreference(array $options, string $preference, bool $isLoop = false): array
    {
        // Note: Free GraphHopper package doesn't support ch.disable=true or custom weighting
        // We use seed offsets and waypoint count for variation instead
        
        switch ($preference) {
            case 'fastest':
                // Fastest route: minimize time, fewer waypoints
                // No seed offset needed (uses 0, 1, 2)
                break;
                
            case 'scenic':
                // Scenic route: more waypoints = more variation
                // Use large seed offset to get different routes
                if (isset($options['seed'])) {
                    $options['seed'] = $options['seed'] * 1000 + 500; // Seeds: 500, 1500, 2500
                }
                break;
                
            case 'balanced':
            default:
                // Balanced: moderate waypoints and seed offset
                if (isset($options['seed'])) {
                    $options['seed'] = $options['seed'] * 100 + 50; // Seeds: 50, 150, 250
                }
                break;
        }
        
        return $options;
    }
    
    /**
     * Enrich route with POIs along the path
     */
    protected function enrichRouteWithPOIs(array $route, array $preferences): array
    {
        Log::info('📍 Starting POI enrichment', [
            'route_points' => count($route['coordinates'] ?? []),
            'preferences' => $preferences,
        ]);
        
        if (empty($route['coordinates'])) {
            Log::warning('⚠️ No coordinates in route, cannot enrich with POIs');
            return $route;
        }
        
        try {
            $pois = $this->overpass->findPOIsAlongRoute($route['coordinates'], $preferences);
            
            if (!empty($pois)) {
                $route['pois'] = $pois;
                
                Log::info('✅ Route enriched with POIs', [
                    'poi_count' => count($pois),
                    'types' => array_count_values(array_column($pois, 'type')),
                ]);
            } else {
                Log::warning('⚠️ No POIs found along route');
            }
        } catch (\Exception $e) {
            Log::error('❌ Failed to enrich route with POIs', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
        
        return $route;
    }
}
