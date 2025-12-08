import React, { useEffect, useState } from 'react';
import { MapContainer, TileLayer, Marker, Popup, Polyline, useMap } from 'react-leaflet';
import L from 'leaflet';
import { usePlanner } from '../../hooks/usePlanner';
import { useGpsTracking } from '../../hooks/useGpsTracking';
import { useRouteTracking } from '../../hooks/useRouteTracking';
import GpsMarker from './GpsMarker';
import GpsControls from './GpsControls';

// Fix voor Leaflet marker icons in bundlers
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

// @ts-ignore
delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({
  iconUrl: markerIcon,
  iconRetinaUrl: markerIcon2x,
  shadowUrl: markerShadow,
});

// Component om de kaart te centreren op de route
function FitBounds({ route }: { route: [number, number][] }) {
  const map = useMap();
  
  useEffect(() => {
    if (route.length > 0) {
      const bounds = L.latLngBounds(route);
      map.fitBounds(bounds, { padding: [50, 50] });
    }
  }, [route, map]);
  
  return null;
}

export default function Map() {
  const { selectedRoute } = usePlanner();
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
  
  // Default center (Brussels, Belgium)
  const defaultCenter: [number, number] = [50.8503, 4.3517];
  const center = route.length > 0 ? route[0] : defaultCenter;

  return (
    <div className="map-area relative">
      <MapContainer
        center={center}
        zoom={13}
        style={{ height: '100%', width: '100%' }}
        className="leaflet-container"
      >
        <TileLayer
          attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
          url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
        />
        
        {route.length > 0 && (
          <>
            {/* Toon route lijn */}
            <Polyline 
              positions={route} 
              color="#3b82f6" 
              weight={4}
              opacity={0.7}
            />
            
            {/* Start marker */}
            <Marker position={route[0]}>
              <Popup>
                <strong>Start</strong>
              </Popup>
            </Marker>
            
            {/* Eind marker */}
            {route.length > 1 && (
              <Marker position={route[route.length - 1]}>
                <Popup>
                  <strong>Finish</strong>
                </Popup>
              </Marker>
            )}
            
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
