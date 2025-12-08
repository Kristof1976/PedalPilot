import { useMemo } from 'react';
import { GpsPosition } from './useGpsTracking';

export interface RouteTrackingResult {
  isOnRoute: boolean;
  distanceToRoute: number;
  nearestPointIndex: number;
  nearestPoint: [number, number] | null;
  progressPercent: number;
}

/**
 * Calculate distance between two points using Haversine formula
 * Returns distance in meters
 */
function calculateDistance(
  lat1: number,
  lng1: number,
  lat2: number,
  lng2: number
): number {
  const R = 6371000; // Earth's radius in meters
  const dLat = toRad(lat2 - lat1);
  const dLng = toRad(lng2 - lng1);
  
  const a =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
    Math.sin(dLng / 2) * Math.sin(dLng / 2);
  
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  return R * c;
}

function toRad(degrees: number): number {
  return degrees * (Math.PI / 180);
}

/**
 * Calculate perpendicular distance from point to line segment
 */
function pointToSegmentDistance(
  px: number,
  py: number,
  x1: number,
  y1: number,
  x2: number,
  y2: number
): number {
  const A = px - x1;
  const B = py - y1;
  const C = x2 - x1;
  const D = y2 - y1;

  const dot = A * C + B * D;
  const lenSq = C * C + D * D;
  let param = -1;

  if (lenSq !== 0) {
    param = dot / lenSq;
  }

  let xx: number, yy: number;

  if (param < 0) {
    xx = x1;
    yy = y1;
  } else if (param > 1) {
    xx = x2;
    yy = y2;
  } else {
    xx = x1 + param * C;
    yy = y1 + param * D;
  }

  return calculateDistance(px, py, xx, yy);
}

/**
 * Hook to track user position relative to route
 */
export function useRouteTracking(
  userPosition: GpsPosition | null,
  routeCoordinates: [number, number][],
  offRouteThreshold: number = 50 // meters
): RouteTrackingResult {
  return useMemo(() => {
    if (!userPosition || !routeCoordinates || routeCoordinates.length === 0) {
      return {
        isOnRoute: false,
        distanceToRoute: Infinity,
        nearestPointIndex: -1,
        nearestPoint: null,
        progressPercent: 0,
      };
    }

    let minDistance = Infinity;
    let nearestIndex = 0;
    let nearestPoint: [number, number] | null = null;

    // Find nearest point on route
    for (let i = 0; i < routeCoordinates.length - 1; i++) {
      const [lat1, lng1] = routeCoordinates[i];
      const [lat2, lng2] = routeCoordinates[i + 1];

      const distance = pointToSegmentDistance(
        userPosition.lat,
        userPosition.lng,
        lat1,
        lng1,
        lat2,
        lng2
      );

      if (distance < minDistance) {
        minDistance = distance;
        nearestIndex = i;
        
        // Calculate actual nearest point on segment
        const A = userPosition.lat - lat1;
        const B = userPosition.lng - lng1;
        const C = lat2 - lat1;
        const D = lng2 - lng1;
        const dot = A * C + B * D;
        const lenSq = C * C + D * D;
        const param = lenSq !== 0 ? Math.max(0, Math.min(1, dot / lenSq)) : 0;
        
        nearestPoint = [
          lat1 + param * C,
          lng1 + param * D
        ];
      }
    }

    const isOnRoute = minDistance <= offRouteThreshold;
    const progressPercent = (nearestIndex / (routeCoordinates.length - 1)) * 100;

    return {
      isOnRoute,
      distanceToRoute: minDistance,
      nearestPointIndex: nearestIndex,
      nearestPoint,
      progressPercent,
    };
  }, [userPosition, routeCoordinates, offRouteThreshold]);
}
