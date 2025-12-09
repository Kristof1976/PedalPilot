// usePlanner.ts
import { createContext, useContext, useState, useEffect } from 'react';

type RouteType = 'recreatief' | 'sport' | 'mtb' | 'sightseeing' | 'familie' | '';
type Difficulty = 'easy' | 'medium' | 'hard' | '';
type Terrain = 'natuur' | 'stad' | 'gemengd';
type RoutePreference = 'fastest' | 'balanced' | 'scenic';

interface Preferences {
  horeca: boolean;
  sights: boolean;
  rest: boolean;
}

interface POI {
  id: number;
  type: string;
  name: string | null;
  lat: number;
  lng: number;
  tags?: Record<string, any>;
}

interface RouteVariant {
  id: number;
  title: string;
  description: string;
  highlights: string;
  suitability: string;
  route: {
    coordinates: [number, number][];
    distance: number;
    duration: number;
    ascent?: number;
    descent?: number;
    pois?: POI[];
    strategic_waypoints?: POI[];
  };
  user_waypoints?: { lat: number; lng: number }[]; // User-provided waypoints (tussenstops)
}

interface PlannerContextType {
  // Location & Route Config
  startLocation: string;
  setStartLocation: (value: string) => void;
  endLocation: string;
  setEndLocation: (value: string) => void;
  isLoop: boolean;
  setIsLoop: (value: boolean) => void;
  
  // Waypoints
  waypoints: string[];
  setWaypoints: (value: string[]) => void;
  
  // Route Parameters
  distance: number | '' | null;
  setDistance: (value: number | '' | null) => void;
  duration: number | '';
  setDuration: (value: number | '') => void;
  difficulty: Difficulty;
  setDifficulty: (value: Difficulty) => void;
  
  // Route Type
  routeType: RouteType;
  setRouteType: (value: RouteType) => void;
  
  // Terrain
  terrain: Terrain[];
  setTerrain: (value: Terrain[]) => void;
  
  // Route Preference (optimization)
  routePreference: RoutePreference;
  setRoutePreference: (value: RoutePreference) => void;
  
  // Preferences
  preferences: Preferences;
  setPreferences: (value: Preferences) => void;
  
  // Route Data
  routes: RouteVariant[];
  selectedRoute: RouteVariant | null;
  setSelectedRoute: (route: RouteVariant | null) => void;
  
  // Actions
  generateRoutes: () => void;
  loading: boolean;
}

export const PlannerContext = createContext<PlannerContextType | null>(null);

export function usePlanner() {
  const context = useContext(PlannerContext);
  if (!context) {
    throw new Error('usePlanner must be used within PlannerProvider');
  }
  return context;
}

export function usePlannerState() {
  // Location & Route Config
  const [startLocation, setStartLocation] = useState<string>('');
  const [endLocation, setEndLocation] = useState<string>('');
  const [isLoop, setIsLoop] = useState<boolean>(true);
  
  // Waypoints
  const [waypoints, setWaypoints] = useState<string[]>([]);
  
  // Route Parameters - distance defaults to 25 for loops, null for A→B
  const [distance, setDistance] = useState<number | '' | null>(25);
  const [duration, setDuration] = useState<number | ''>('');
  const [difficulty, setDifficulty] = useState<Difficulty>('');
  
  // Route Type
  const [routeType, setRouteType] = useState<RouteType>('');
  
  // Terrain
  const [terrain, setTerrain] = useState<Terrain[]>([]);
  
  // Route Preference
  const [routePreference, setRoutePreference] = useState<RoutePreference>('balanced');
  
  // Preferences
  const [preferences, setPreferences] = useState<Preferences>({
    horeca: false,
    sights: false,
    rest: false,
  });
  
  // Route Data
  const [routes, setRoutes] = useState<RouteVariant[]>([]);
  const [selectedRoute, setSelectedRoute] = useState<RouteVariant | null>(null);
  const [loading, setLoading] = useState<boolean>(false);

  // Effect: Reset distance when switching between loop and A→B
  // Only trigger on isLoop change, NOT on distance change to avoid interfering with toggle button
  useEffect(() => {
    if (isLoop) {
      setDistance(25); // Default for loops
    } else {
      setDistance(null); // Clear for A→B (user can add via toggle button)
    }
  }, [isLoop]); // Only depend on isLoop, not distance!

  const generateRoutes = async () => {
    const criteria: any = {
      startLocation,
      endLocation: !isLoop ? endLocation : null,
      waypoints: waypoints.filter(w => w.trim() !== ''), // Only non-empty waypoints
      duration,
      difficulty,
      routeType,
      terrain,
      routePreference,
      preferences,
      isLoop,
    };

    // Only include distance if it has a value
    if (distance !== null && distance !== '' && distance !== undefined) {
      criteria.distance = distance;
    }

    console.log('🚴 Generating route with:', criteria);
    
    setLoading(true);
    
    try {
      // Get CSRF token from meta tag
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
      
      const response = await fetch('/api/plan', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfToken || '',
        },
        body: JSON.stringify(criteria),
      });

      if (!response.ok) {
        const errorData = await response.json().catch(() => ({}));
        throw new Error(errorData.message || `HTTP error! status: ${response.status}`);
      }

      const data = await response.json();
      
      if (data.success && data.routes) {
        setRoutes(data.routes);
        // Auto-select first route
        if (data.routes.length > 0) {
          setSelectedRoute(data.routes[0]);
          console.log('✅ First route details:', {
            coordsCount: data.routes[0].route?.coordinates?.length,
            first3Coords: data.routes[0].route?.coordinates?.slice(0, 3),
            last3Coords: data.routes[0].route?.coordinates?.slice(-3),
            distance: data.routes[0].route?.distance,
          });
        }
        console.log('✅ Routes generated:', data.routes);
      } else {
        console.error('❌ Route generation failed:', data.message);
        alert('Route generatie mislukt: ' + (data.message || 'Onbekende fout'));
      }
    } catch (error) {
      console.error('❌ Error generating routes:', error);
      alert('Er is een fout opgetreden bij het genereren van de routes: ' + (error instanceof Error ? error.message : 'Onbekende fout'));
    } finally {
      setLoading(false);
    }
  };

  return {
    startLocation,
    setStartLocation,
    endLocation,
    setEndLocation,
    isLoop,
    setIsLoop,
    waypoints,
    setWaypoints,
    distance,
    setDistance,
    duration,
    setDuration,
    difficulty,
    setDifficulty,
    routeType,
    setRouteType,
    terrain,
    setTerrain,
    routePreference,
    setRoutePreference,
    preferences,
    setPreferences,
    routes,
    selectedRoute,
    setSelectedRoute,
    generateRoutes,
    loading,
  };
}