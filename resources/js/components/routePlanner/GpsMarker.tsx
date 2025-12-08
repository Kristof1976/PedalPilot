import React, { useEffect } from 'react';
import { Circle, CircleMarker, useMap } from 'react-leaflet';
import { GpsPosition } from '../../hooks/useGpsTracking';
import L from 'leaflet';

interface GpsMarkerProps {
  position: GpsPosition;
  autoCenter?: boolean;
  showAccuracyCircle?: boolean;
}

export default function GpsMarker({ 
  position, 
  autoCenter = false,
  showAccuracyCircle = true 
}: GpsMarkerProps) {
  const map = useMap();

  // Auto-center map on user location
  useEffect(() => {
    if (autoCenter && position) {
      map.setView([position.lat, position.lng], map.getZoom(), {
        animate: true,
        duration: 0.5,
      });
    }
  }, [position, autoCenter, map]);

  if (!position) return null;

  const gpsLatLng: [number, number] = [position.lat, position.lng];

  return (
    <>
      {/* Accuracy circle */}
      {showAccuracyCircle && (
        <Circle
          center={gpsLatLng}
          radius={position.accuracy}
          pathOptions={{
            color: '#4285F4',
            fillColor: '#4285F4',
            fillOpacity: 0.15,
            weight: 1,
          }}
        />
      )}

      {/* GPS position marker (pulsing blue dot) */}
      <CircleMarker
        center={gpsLatLng}
        radius={10}
        pathOptions={{
          color: 'white',
          fillColor: '#4285F4',
          fillOpacity: 1,
          weight: 3,
        }}
        className="gps-marker-pulse"
      />

      {/* Heading indicator (if available) */}
      {position.heading !== null && (
        <div
          style={{
            position: 'absolute',
            transform: `rotate(${position.heading}deg)`,
            transformOrigin: 'center',
          }}
        >
          {/* Arrow pointing in heading direction */}
        </div>
      )}
    </>
  );
}
