// resources/js/components/routePlanner/mapArea.tsx
import React, { useEffect, useState } from 'react';
import { MapContainer, TileLayer, Marker, Popup, Polyline, useMap } from 'react-leaflet';
import { LatLngExpression } from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { usePlanner } from '../../hooks/usePlanner';
import { useGpsTracking } from '../../hooks/useGpsTracking';
import { useRouteTracking } from '../../hooks/useRouteTracking';
import GpsMarker from './GpsMarker';
import GpsControls from './GpsControls';
import L from 'leaflet';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

// Fix voor Leaflet marker icons in bundlers
delete (L.Icon.Default.prototype as any)._getIconUrl;
L.Icon.Default.mergeOptions({
  iconRetinaUrl: markerIcon2x,
  iconUrl: markerIcon,
  shadowUrl: markerShadow,
});

// Custom icons voor verschillende POI types
const createPOIIcon = (type: string) => {
  const iconConfig = {
    iconSize: [30, 30] as [number, number],
    iconAnchor: [15, 30] as [number, number],
    popupAnchor: [0, -30] as [number, number],
  };

  // Emoji/HTML icons voor verschillende POI types
  const iconHTML = {
    'horeca': '🍴',
    'sights': '🏛️',
    'rest': '🪑',
    'viewpoint': '👁️',
    'nature': '🌲',
    'water': '💧',
    'park': '🌳',
  }[type] || '📍';

  return L.divIcon({
    ...iconConfig,
    className: 'custom-poi-icon',
    html: `<div style="
      font-size: 24px;
      text-align: center;
      filter: drop-shadow(0 2px 4px rgba(0,0,0,0.3));
    ">${iconHTML}</div>`,
  });
};

// POI type labels in Nederlands
const getPOITypeLabel = (type: string): string => {
  return {
    'horeca': 'Horeca',
    'sights': 'Bezienswaardigheid',
    'rest': 'Rustplek',
    'viewpoint': 'Uitzichtpunt',
    'nature': 'Natuurgebied',
    'water': 'Water',
    'park': 'Park',
  }[type] || 'POI';
};

// Component om de kaart te centreren op de route
function FitBounds({ route }: { route: [number, number][] }) {
  const map = useMap();
  
  useEffect(() => {
    if (route.length > 0) {
      const bounds = L.latLngBounds(route);
      map.fitBounds(bounds, { padding: [50, 50] });
    }
    
    setTimeout(() => {
      map.invalidateSize();
    }, 100);
  }, [route, map]);
  
  return null;
}

// Component to force map size recalculation
function MapSizeHandler() {
  const map = useMap();
  
  useEffect(() => {
    const timer = setTimeout(() => {
      map.invalidateSize();
    }, 200);
    
    return () => clearTimeout(timer);
  }, [map]);
  
  return null;
}

export default function MapArea() {
  const { selectedRoute } = usePlanner();
  const defaultPosition: LatLngExpression = [50.8503, 4.3517]; // Brussel
  const [autoCenter, setAutoCenter] = useState(false);
  
  // GPS tracking
  const {
    position: gpsPosition,
    error: gpsError,
    isTracking,
    isSupported,
    startTracking,
    stopTracking,
  } = useGpsTracking({
    enableHighAccuracy: true,
    watch: true,
  });
  
  const route = selectedRoute?.route.coordinates || [];
  const pois = selectedRoute?.route.pois || [];
  const strategicWaypoints = selectedRoute?.route.strategic_waypoints || [];
  const userWaypoints = selectedRoute?.user_waypoints || []; // User-provided waypoints
  const [mapError, setMapError] = React.useState<string | null>(null);

  // Track position relative to route
  const routeTracking = useRouteTracking(gpsPosition, route, 50); // 50m threshold

  const handleToggleTracking = () => {
    if (isTracking) {
      stopTracking();
      setAutoCenter(false);
    } else {
      startTracking();
    }
  };

  const handleToggleAutoCenter = () => {
    setAutoCenter(prev => !prev);
  };



  return (
    <div className="map-area">
      {mapError && (
        <div style={{ 
          position: 'absolute', 
          top: '10px', 
          left: '10px', 
          right: '10px',
          background: 'rgba(239, 68, 68, 0.9)', 
          color: 'white', 
          padding: '10px', 
          borderRadius: '6px',
          zIndex: 1000 
        }}>
          {mapError}
        </div>
      )}
      <MapContainer
        center={defaultPosition}
        zoom={13}
        className="leaflet-container"
        style={{ height: '100%', width: '100%' }}
      >
        <MapSizeHandler />
        <TileLayer
          url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
          attribution="&copy; <a href='https://www.openstreetmap.org/copyright'>OpenStreetMap</a> contributors"
          eventHandlers={{
            tileerror: (error) => {
              console.error('Tile load error:', error);
              setMapError('Kaart tiles kunnen niet geladen worden');
            },
            tileload: () => {
              setMapError(null);
            }
          }}
        />
        
        {/* Toon route indien beschikbaar */}
        {route.length > 0 && (
          <>
            <Polyline 
              positions={route} 
              color="#3b82f6" 
              weight={4}
              opacity={0.7}
            />
            
            {/* Start marker */}
            <Marker position={route[0]}>
              <Popup><strong>Start 🚴</strong></Popup>
            </Marker>
            
            {/* Eind marker */}
            {route.length > 1 && (
              <Marker position={route[route.length - 1]}>
                <Popup><strong>Finish 🏁</strong></Popup>
              </Marker>
            )}
            
            {/* User waypoints (tussenstops) */}
            {userWaypoints.length > 0 && userWaypoints.map((waypoint, index) => (
              <Marker 
                key={`user-waypoint-${index}`}
                position={[waypoint.lat, waypoint.lng]}
              >
                <Popup>
                  <strong>Tussenstop {index + 1} 📍</strong>
                </Popup>
              </Marker>
            ))}
            
            {/* Toon POIs langs de route */}
            {pois.length > 0 && pois.map((poi) => (
              <Marker 
                key={`poi-${poi.id}`}
                position={[poi.lat, poi.lng]}
                icon={createPOIIcon(poi.type)}
              >
                <Popup>
                  <div style={{ minWidth: '150px' }}>
                    <strong>{poi.name || getPOITypeLabel(poi.type)}</strong>
                    <div style={{ fontSize: '0.9em', color: '#64748b', marginTop: '4px' }}>
                      {getPOITypeLabel(poi.type)}
                    </div>
                  </div>
                </Popup>
              </Marker>
            ))}
            
            {/* Toon strategic waypoints (gebruikt voor route generatie) */}
            {strategicWaypoints.length > 0 && strategicWaypoints.map((waypoint) => (
              <Marker 
                key={`waypoint-${waypoint.id}`}
                position={[waypoint.lat, waypoint.lng]}
                icon={createPOIIcon(waypoint.type)}
                opacity={0.8}
              >
                <Popup>
                  <div style={{ minWidth: '150px' }}>
                    <strong>🎯 Waypoint</strong>
                    <div style={{ marginTop: '4px' }}>
                      {waypoint.name || getPOITypeLabel(waypoint.type)}
                    </div>
                    <div style={{ fontSize: '0.85em', color: '#64748b', marginTop: '4px' }}>
                      Route gaat langs dit punt
                    </div>
                  </div>
                </Popup>
              </Marker>
            ))}
            
            {/* Auto-fit naar route (alleen als GPS niet auto-center) */}
            {!autoCenter && <FitBounds route={route} />}
          </>
        )}
        
        {/* GPS Position Marker */}
        {gpsPosition && (
          <GpsMarker 
            position={gpsPosition} 
            autoCenter={autoCenter}
            showAccuracyCircle={true}
          />
        )}
        
        {/* Default marker als er geen route is */}
        {route.length === 0 && (
          <Marker position={defaultPosition}>
            <Popup>📍 Brussel - Klik op "Genereer routes" om te beginnen!</Popup>
          </Marker>
        )}
      </MapContainer>

      {/* GPS Controls */}
      <GpsControls
        isTracking={isTracking}
        isSupported={isSupported}
        error={gpsError}
        autoCenter={autoCenter}
        onToggleTracking={handleToggleTracking}
        onToggleAutoCenter={handleToggleAutoCenter}
        distanceToRoute={route.length > 0 ? routeTracking.distanceToRoute : undefined}
        isOnRoute={route.length > 0 ? routeTracking.isOnRoute : undefined}
      />
    </div>
  );
}