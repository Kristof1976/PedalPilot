<?php // app/Http/Controllers/RouteController.php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\RouteService;
use App\Services\OpenAIService;
use App\Services\GpxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RouteController extends Controller
{
    public function __construct(
        protected RouteService $routeService,
        protected OpenAIService $openAIService,
        protected GpxService $gpxService
    ) {}

    public function plan(Request $request)
    {
        // Increase execution time for complex routes with waypoints
        set_time_limit(120); // 2 minutes
        
        $startTime = microtime(true);
        Log::info('🚴 Route planning started');
        
        $validated = $request->validate([
            'startLocation' => 'required|string|max:255',
            'endLocation' => 'nullable|string|max:255',
            'waypoints' => 'nullable|array',
            'waypoints.*' => 'string|max:255',
            'distance' => 'nullable|numeric|min:0|max:200',
            'duration' => 'nullable|numeric|min:15|max:480',
            'difficulty' => 'nullable|in:easy,medium,hard',
            'routeType' => 'nullable|in:recreatief,sport,mtb,sightseeing,familie',
            'routePreference' => 'nullable|in:fastest,balanced,scenic',
            'terrain' => 'nullable|array',
            'terrain.*' => 'in:natuur,stad,gemengd',
            'preferences' => 'nullable|array',
            'preferences.horeca' => 'boolean',
            'preferences.sights' => 'boolean',
            'preferences.rest' => 'boolean',
            'isLoop' => 'required|boolean',
        ]);
        
        // Set default routeType if not provided
        if (empty($validated['routeType'])) {
            $validated['routeType'] = 'recreatief';
        }

        // Validate that endLocation is required when isLoop is false
        if (!$validated['isLoop'] && empty($validated['endLocation'])) {
            return response()->json([
                'success' => false,
                'message' => 'Eindbestemming is verplicht voor een punt-naar-punt route.',
            ], 422);
        }

        // For loop routes, distance is required
        if ($validated['isLoop'] && empty($validated['distance'])) {
            return response()->json([
                'success' => false,
                'message' => 'Afstand is verplicht voor een lusroute.',
            ], 422);
        }

        try {
            // Step 1: Pre-geocode locations AND waypoints once to avoid repeated API calls
            $startCoords = $this->routeService->geocodeLocation($validated['startLocation']);
            $endCoords = null;
            
            if (!$validated['isLoop'] && !empty($validated['endLocation'])) {
                $endCoords = $this->routeService->geocodeLocation($validated['endLocation']);
            }

            // Pre-geocode all waypoints ONCE
            $waypointCoords = [];
            if (!empty($validated['waypoints'])) {
                Log::info('Pre-geocoding waypoints once for all variants', [
                    'waypoint_count' => count($validated['waypoints']),
                ]);
                
                foreach ($validated['waypoints'] as $index => $waypoint) {
                    $coords = $this->routeService->geocodeWaypoint($waypoint);
                    if ($coords) {
                        // Check for exact duplicates (same coordinates to 6 decimals = ~10cm precision)
                        // This catches geocoding errors but allows nearby POIs
                        $isDuplicate = false;
                        $duplicateIndex = -1;
                        foreach ($waypointCoords as $existingIndex => $existing) {
                            $latDiff = abs($existing['coords'][0] - $coords[0]);
                            $lngDiff = abs($existing['coords'][1] - $coords[1]);
                            
                            // Only skip if EXACTLY the same (geocoding returned same result)
                            if ($latDiff < 0.000001 && $lngDiff < 0.000001) {
                                $isDuplicate = true;
                                $duplicateIndex = $existingIndex;
                                Log::warning('⚠️ Skipping duplicate waypoint (exact same coordinates)', [
                                    'waypoint' => $waypoint,
                                    'coords' => $coords,
                                    'duplicate_of' => $existing['coords'],
                                    'duplicate_of_name' => $existing['name'],
                                ]);
                                break;
                            }
                        }
                        
                        if (!$isDuplicate) {
                            $waypointCoords[] = [
                                'name' => $waypoint,
                                'coords' => $coords,
                            ];
                            Log::info('✅ Waypoint pre-geocoded', ['waypoint' => $waypoint, 'coords' => $coords]);
                        }
                    } else {
                        Log::warning('❌ Failed to pre-geocode waypoint', ['waypoint' => $waypoint]);
                    }
                }
                
                // Extract only coordinates for route service
                $coordsOnly = array_map(function($item) {
                    return $item['coords'];
                }, $waypointCoords);
                
                // Replace waypoints with pre-geocoded coordinates (no duplicates)
                $validated['waypointCoords'] = $coordsOnly;
                unset($validated['waypoints']); // Remove text waypoints to avoid re-geocoding
            }

            // Step 2: Generate actual routes for each suggestion (with POIs)
            $routes = [];
            $allPOIs = []; // Collect POIs from all routes
            $sharedPOIs = null; // POIs from first variant to share with others
            
            foreach (range(0, 2) as $index) { // Generate 3 variants
                try {
                    // Modify criteria slightly for each variation
                    $variantCriteria = $this->getVariantCriteria($validated, $index);
                    $variantCriteria['variantIndex'] = $index; // Pass variant index for waypoint generation
                    
                    // Pass pre-geocoded coordinates to avoid repeated geocoding
                    $route = $this->routeService->generateRouteFromCoordinates(
                        $startCoords, 
                        $endCoords, 
                        $variantCriteria
                    );
                    
                    // First variant: collect POIs to share with other variants
                    if ($index === 0 && isset($route['pois'])) {
                        $sharedPOIs = $route['pois'];
                        $allPOIs = array_merge($allPOIs, $route['pois']);
                    }
                    // Other variants: reuse POIs from first variant (same area)
                    elseif ($index > 0 && $sharedPOIs !== null && !isset($route['pois'])) {
                        $route['pois'] = $sharedPOIs;
                        $allPOIs = array_merge($allPOIs, $sharedPOIs);
                    }
                    // Collect any POIs if available
                    elseif (isset($route['pois'])) {
                        $allPOIs = array_merge($allPOIs, $route['pois']);
                    }
                    
                    $routes[] = $route;
                } catch (\Exception $e) {
                    Log::warning("Failed to generate route variant {$index}", [
                        'error' => $e->getMessage()
                    ]);
                    // Continue with other variants
                }
            }

            if (empty($routes)) {
                throw new \Exception('Geen routes kunnen genereren');
            }
            
            // Step 3: Get AI suggestions (now with POI context)
            $suggestions = $this->openAIService->generateRouteSuggestions($validated, $allPOIs);
            
            // Step 4: Combine routes with suggestions
            $finalRoutes = [];
            foreach ($routes as $index => $route) {
                $suggestion = $suggestions[$index] ?? [
                    'title' => "Route variant " . ($index + 1),
                    'description' => 'Een mooie fietsroute.',
                    'highlights' => '',
                    'suitability' => '',
                ];
                
                // Add user waypoints as markers if they were provided
                $userWaypointMarkers = [];
                if (!empty($coordsOnly)) {
                    foreach ($coordsOnly as $coords) {
                        $userWaypointMarkers[] = [
                            'lat' => $coords[1],
                            'lng' => $coords[0],
                        ];
                    }
                }
                
                $finalRoutes[] = [
                    'id' => $index,
                    'title' => $suggestion['title'],
                    'description' => $suggestion['description'],
                    'highlights' => $suggestion['highlights'] ?? '',
                    'suitability' => $suggestion['suitability'] ?? '',
                    'route' => $route,
                    'user_waypoints' => $userWaypointMarkers, // Add waypoint coordinates for map markers
                ];
            }

            $totalTime = round((microtime(true) - $startTime) * 1000);
            Log::info('✅ Route planning completed', [
                'total_time_ms' => $totalTime,
                'route_count' => count($finalRoutes),
            ]);

            return response()->json([
                'success' => true,
                'routes' => $finalRoutes,
                'criteria' => $validated,
                'performance' => [
                    'total_time_ms' => $totalTime,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Route planning failed', [
                'error' => $e->getMessage(),
                'criteria' => $validated,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Route generatie mislukt: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create variant criteria for different route suggestions
     * Variants differ by waypoint bearing (direction), NOT by route preference
     */
    protected function getVariantCriteria(array $baseCriteria, int $variantIndex): array
    {
        $criteria = $baseCriteria;

        // Variants ONLY differ in waypoint direction (bearing)
        // All other criteria (difficulty, terrain, etc.) remain the same
        // The bearing is handled by variantIndex in RouteService

        return $criteria;
    }

    /**
     * Reverse geocode: convert GPS coordinates to place name
     */
    public function reverseGeocode(Request $request)
    {
        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
        ]);

        try {
            $url = "https://api.openrouteservice.org/geocode/reverse";
            $apiKey = config('services.openroute.key');

            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'Authorization' => $apiKey,
            ])->get($url, [
                'point.lon' => $validated['lon'],
                'point.lat' => $validated['lat'],
                'size' => 1,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                
                if (!empty($data['features'])) {
                    $place = $data['features'][0]['properties'];
                    // Gebruik locality (stad/dorp) of name als fallback
                    $locationName = $place['locality'] ?? $place['name'] ?? null;
                    
                    if ($locationName) {
                        return response()->json([
                            'success' => true,
                            'location' => $locationName,
                        ]);
                    }
                }
            }

            // Fallback: return coordinates as string
            return response()->json([
                'success' => true,
                'location' => number_format($validated['lat'], 4) . ', ' . number_format($validated['lon'], 4),
            ]);

        } catch (\Exception $e) {
            Log::error('Reverse geocoding failed', [
                'error' => $e->getMessage(),
                'lat' => $validated['lat'],
                'lon' => $validated['lon'],
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Kon locatie niet omzetten',
            ], 500);
        }
    }

    /**
     * Export route to GPX format
     */
    public function exportGpx(Request $request)
    {
        $validated = $request->validate([
            'coordinates' => 'required|array',
            'coordinates.*' => 'array|size:2',
            'distance' => 'required|numeric',
            'duration' => 'required|numeric',
            'name' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        try {
            $routeName = $validated['name'] ?? 'PedalPilot Route ' . now()->format('Y-m-d H:i');
            
            $gpxContent = $this->gpxService->generateGpx([
                'coordinates' => $validated['coordinates'],
                'distance' => $validated['distance'],
                'duration' => $validated['duration'],
                'description' => $validated['description'] ?? '',
            ], $routeName);

            $fileName = $this->sanitizeFileName($routeName) . '.gpx';

            return response($gpxContent, 200)
                ->header('Content-Type', 'application/gpx+xml')
                ->header('Content-Disposition', 'attachment; filename="' . $fileName . '"');

        } catch (\Exception $e) {
            Log::error('GPX export failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Kon GPX bestand niet genereren',
            ], 500);
        }
    }

    /**
     * Sanitize filename for safe file downloads
     */
    private function sanitizeFileName(string $name): string
    {
        // Remove special characters and spaces
        $name = preg_replace('/[^a-zA-Z0-9\s\-_]/', '', $name);
        $name = preg_replace('/\s+/', '_', $name);
        $name = trim($name, '_-');
        
        return $name ?: 'PedalPilot_Route';
    }
}
