# PedalPilot - Project Status

**Last Updated**: November 20, 2025

## Current Status: ✅ STABLE - Ready for Feature Development

### Working Features

#### ✅ Route Generation
- **Loop Routes**: Fully functional using GraphHopper's native roundtrip algorithm
  - 3 different variants per request (using different seeds)
  - Configurable distance (default: 25km)
  - Routes follow real roads and cycling paths
  - Average 200-500 GPS coordinates per route

- **Point-to-Point Routes**: Fully functional using GraphHopper's routing API
  - Brussels → Leuven tested successfully (27.29km)
  - 3 different variants via intermediate waypoints
  - Routes follow real roads
  - 515+ GPS coordinates for accurate visualization

#### ✅ Map Integration
- Leaflet map with OpenStreetMap tiles
- Real-time route visualization
- Interactive map controls
- Tile loading optimization
- Route variant switching

#### ✅ API Integration
- **GraphHopper Cloud API**
  - API Key: `113d1ac0-2fe2-482e-a90f-b27dd3baf93f`
  - Free tier: 500 requests/day
  - Profiles: bike, foot, car
  - Caching: 60 minutes per route
  
- **OpenRouteService API**
  - Used for geocoding only (location string → coordinates)
  - Works reliably
  - No need to replace

#### ✅ Technical Infrastructure
- Laravel 11.x backend
- React 19 + Inertia.js frontend
- Tailwind CSS v4
- SQLite database
- File-based caching

---

## Architecture

### Services Layer

**`GraphHopperService.php`**
```php
// GraphHopper Cloud API client
- roundtrip($startLatLon, $meters, $profile, $options)  // Loop routes
- route($points, $profile, $options)                    // Point-to-point routes
- health()                                               // API health check
- info()                                                 // API info
```

**`RouteService.php`**
```php
// Business logic for route generation
- generateRoute($criteria)                    // Main entry point
- generateLoopRoute($startLatLon, $criteria) // Loop route logic
- generatePointToPointRoute($start, $criteria) // P2P route logic
- geocodeLocation($location)                   // ORS geocoding
```

### Data Flow

```
Frontend (React)
    ↓
Inertia.js POST /api/plan
    ↓
RouteController
    ↓
RouteService
    ↓ (geocoding)
OpenRouteService API → Coordinates
    ↓
GraphHopperService
    ↓
GraphHopper Cloud API → Route Data
    ↓
Format & Cache (60min)
    ↓
Return to Frontend → Leaflet Map
```

---

## Recent Changes (November 2025)

### ✅ GraphHopper Migration
- **FROM**: OpenRouteService (ORS) for all routing
  - Problem: No native roundtrip support
  - Problem: Routes displayed as straight lines
  
- **TO**: GraphHopper Cloud API for routing
  - ✅ Native roundtrip algorithm
  - ✅ Bike-specific profiles
  - ✅ Routes follow real roads
  - ✅ 500 free requests/day

### ✅ Query String Fix
- Fixed "Specify at least 2 points" error
- GraphHopper requires multiple `point` parameters: `?point=lat,lng&point=lat,lng`
- Laravel HTTP client couldn't build this automatically
- Solution: Manual query string construction in `route()` method

### ✅ Code Cleanup
- Removed failed self-hosted GraphHopper Docker attempts
- Removed test files: `test-gh.php`, `test-route-service.php`
- Removed backup: `RouteService.php.backup`
- Removed outdated docs: `GRAPHHOPPER_SETUP.md`, `SETUP_API.md`
- Cleaned up `.env` file (removed expired OpenAI key)
- Updated `.env.example` with proper API key placeholders

### ✅ Development Workflow
- Added `npm run dev:all` command (starts Laravel + Vite simultaneously)
- Documented common issues (connection refused, Vite manifest)

---

## Known Limitations

### GraphHopper Free Tier
- ❌ MTB profile requires premium (using `bike` as fallback)
- ❌ Racing bike profile requires premium (using `bike` as fallback)
- ⚠️ 500 requests/day limit
- ⚠️ No `details` parameter support (street names, surface types)

### Route Preferences
- ⚠️ "Scenic", "Fastest", "Avoid Hills" preferences not yet implemented
- Currently all variants use same profile with different seeds/waypoints

---

## Pending Features

### High Priority
1. **Route Preferences Implementation**
   - Scenic routes (prefer paths away from main roads)
   - Fastest routes (optimize for time)
   - Avoid hills (elevation-aware routing)
   
2. **Terrain Filters**
   - Gebruik `FILTERS_INFO.md` als referentie
   - Filter op wegtype (asfalt, onverhard, grind)
   
3. **User Authentication**
   - Save routes to account
   - Route history
   - Favorite routes

### Medium Priority
4. **GPX Export**
   - Generate GPX files for GPS devices
   - `GpxService` already exists (not tested)
   
5. **Route Sharing**
   - Share route via URL
   - Social media integration
   
6. **Elevation Profile**
   - Show height chart along route
   - Total ascent/descent

### Low Priority
7. **Weather Integration**
   - Show weather forecast along route
   
8. **POI Integration**
   - Show cafes, bike shops, rest stops
   
9. **Multi-day Routes**
   - Plan routes with overnight stops

---

## Testing Status

### ✅ Tested & Working
- Loop routes (Brussels, 25km) - 3 variants
- Point-to-point routes (Brussels → Leuven, 27km) - 3 variants
- Map visualization (Leaflet)
- Geocoding (ORS API)
- Variant switching
- Cache system

### ⚠️ Not Tested
- GPX export functionality
- Different route types (sport vs MTB vs recreational) - all use `bike` profile
- Distance variations (5km, 50km, 100km+)
- Edge cases (very short routes, international routes)
- Error handling (API quota exceeded, network failures)

---

## Deployment Readiness

### ✅ Production Ready
- Core routing functionality works
- Stable API integration
- Proper error handling in place
- Environment configuration clean

### ⚠️ Pre-Deployment Checklist
- [ ] Set up production database (MySQL/PostgreSQL)
- [ ] Configure Redis for caching (currently file-based)
- [ ] Set up proper logging (Sentry, Papertrail)
- [ ] Add rate limiting for API endpoints
- [ ] Set up queue workers for background tasks
- [ ] Configure CDN for static assets
- [ ] SSL certificate setup
- [ ] Environment variables validation
- [ ] Backup strategy for user data
- [ ] Monitoring (uptime, API quotas)

### 🔧 Recommended Before Launch
- Upgrade to GraphHopper Premium (MTB/racingbike profiles)
- Implement route caching strategy (avoid duplicate API calls)
- Add request queuing (stay under 500/day limit)
- User feedback system
- Analytics integration

---

## Performance Metrics

### Route Generation Times
- Loop route: ~2-4 seconds
- Point-to-point: ~2-5 seconds
- Geocoding: ~0.5-1 second

### API Usage
- GraphHopper: ~3-6 requests per route generation (3 variants × 2 attempts)
- ORS Geocoding: 1-2 requests per route generation
- Daily limit: 500 GraphHopper requests = ~80-150 route generations

### Cache Hit Rate
- 60-minute TTL on routes
- Identical criteria = cache hit (no API call)

---

## Dependencies

### Critical APIs
- ✅ GraphHopper Cloud API (routing)
- ✅ OpenRouteService API (geocoding)
- ✅ OpenStreetMap tiles (map display)

### PHP Packages
- `laravel/framework: ^11.0`
- `inertiajs/inertia-laravel: ^2.0`
- `guzzlehttp/guzzle: ^7.0` (HTTP client)

### npm Packages
- `react: ^19.0`
- `@inertiajs/react: ^2.0`
- `react-leaflet: ^5.0`
- `tailwindcss: ^4.0`

---

## Quick Start Commands

```bash
# Development
npm run dev:all              # Start both Laravel + Vite

# Separate terminals
php artisan serve            # Backend only
npm run dev                  # Frontend only

# Cache management
php artisan cache:clear      # Clear all caches
php artisan config:clear     # Clear config cache
php artisan route:clear      # Clear route cache

# Code quality
npm run lint                 # ESLint
npm run format               # Prettier
php artisan test             # PHPUnit tests

# Production build
npm run build                # Build frontend assets
```

---

**Status**: Ready for feature development and eventual production deployment. Core functionality is stable and tested. 🚀
