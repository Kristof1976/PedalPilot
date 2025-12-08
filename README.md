# PedalPilot 🚴‍♂️

A Laravel + React application for generating intelligent cycling routes using GraphHopper API.

## Features

- 🗺️ **Loop Routes**: Generate circular cycling routes starting and ending at the same location
- 🎯 **Point-to-Point Routes**: Create routes between two locations
- 🔄 **Multiple Variants**: Get 3 different route options for each request
- 🚴 **Bike Profiles**: Support for different cycling types (sport, MTB, recreational)
- 📍 **Real Road Following**: All routes follow actual roads and cycling paths
- 🌍 **Interactive Map**: Leaflet-based map with full route visualization

## Tech Stack

- **Backend**: Laravel 11.x
- **Frontend**: React 19 + Inertia.js
- **Styling**: Tailwind CSS v4
- **Map**: Leaflet + React Leaflet
- **Routing API**: GraphHopper Cloud API
- **Geocoding API**: OpenRouteService API

## Prerequisites

- PHP 8.3 or higher
- Composer
- Node.js 20 or higher
- npm
- SQLite (or MySQL/PostgreSQL)

## Installation

1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd PedalPilot
   ```

2. **Install PHP dependencies**
   ```bash
   composer install
   ```

3. **Install Node.js dependencies**
   ```bash
   npm install
   ```

4. **Copy environment file**
   ```bash
   cp .env.example .env
   ```

5. **Generate application key**
   ```bash
   php artisan key:generate
   ```

6. **Configure API keys in `.env`**
   ```env
   # OpenRouteService - Free tier, used for geocoding only
   OPENROUTE_API_KEY=your_ors_api_key_here
   
   # GraphHopper Cloud API - Free tier: 500 requests/day
   GRAPHHOPPER_URL=https://graphhopper.com/api/1
   GRAPHHOPPER_API_KEY=your_graphhopper_api_key_here
   ```

   **Get API Keys:**
   - OpenRouteService: https://openrouteservice.org/dev/#/signup
   - GraphHopper: https://www.graphhopper.com/dashboard/#/api-keys

7. **Run migrations**
   ```bash
   php artisan migrate
   ```

8. **Build frontend assets**
   ```bash
   npm run build
   ```

## Development

Start both Laravel and Vite development servers:

```bash
npm run dev:all
```

Or start them separately:

```bash
# Terminal 1: Laravel backend
php artisan serve

# Terminal 2: Vite frontend
npm run dev
```

Visit: http://localhost:8000

## API Architecture

### Routing Flow

```
User Input → RouteService → GraphHopperService → GraphHopper Cloud API
     ↓
  Geocoding (ORS API) → Coordinates
     ↓
  Loop Route: roundtrip() method
  Point-to-Point: route() method
     ↓
  3 Variants with different seeds/waypoints
```

### Services

- **`RouteService`**: Main business logic for route generation
- **`GraphHopperService`**: GraphHopper API client with caching
- **`GpxService`**: GPX file generation for route export

### API Endpoints

- `POST /api/plan` - Generate route based on criteria
- `GET /api/routes/{id}` - Get saved route details

## GraphHopper Configuration

**Free Tier Limits:**
- 500 requests per day
- Available profiles: `bike`, `foot`, `car`
- Premium profiles (MTB, racingbike) require paid plan

**Current Profile Mapping:**
- Sport → `bike`
- MTB → `bike` (free tier fallback)
- Recreational → `bike`

All profiles use the `bike` profile on free tier. Upgrade to premium for specialized bike profiles.

## Docker Setup (Optional)

For production deployment, Docker configuration is available:

```bash
docker-compose up -d
```

Services:
- **app**: Laravel application (PHP-FPM)
- **nginx**: Web server (port 8000)
- **mysql**: Database (port 3307)
- **redis**: Cache (port 6380)
- **node**: Vite dev server (port 5173)

## Project Structure

```
app/
├── Http/Controllers/     # API controllers
├── Models/              # Eloquent models
└── Services/            # Business logic
    ├── GraphHopperService.php  # GraphHopper API client
    ├── RouteService.php        # Route generation logic
    └── GpxService.php          # GPX export functionality

resources/
├── js/
│   ├── components/      # React components
│   ├── hooks/          # Custom React hooks
│   └── pages/          # Inertia pages
└── css/                # Tailwind styles

routes/
├── web.php             # Web routes
└── api.php             # API routes
```

## Cache Management

Routes are cached for 60 minutes. Clear cache:

```bash
php artisan cache:clear
```

## Contributing

1. Create feature branch
2. Make changes
3. Run tests: `php artisan test`
4. Run linting: `npm run lint`
5. Format code: `npm run format`
6. Submit pull request

## License

This project is private and proprietary.

## Support

For issues or questions, contact the development team.
