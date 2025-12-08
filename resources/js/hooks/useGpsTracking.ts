import { useState, useEffect, useCallback, useRef } from 'react';

export interface GpsPosition {
  lat: number;
  lng: number;
  accuracy: number;
  heading: number | null;
  speed: number | null;
  timestamp: number;
}

export interface GpsTrackingOptions {
  enableHighAccuracy?: boolean;
  timeout?: number;
  maximumAge?: number;
  watch?: boolean;
}

export interface GpsTrackingState {
  position: GpsPosition | null;
  error: string | null;
  isTracking: boolean;
  isSupported: boolean;
  permissionState: 'granted' | 'denied' | 'prompt' | 'unknown';
}

export function useGpsTracking(options: GpsTrackingOptions = {}) {
  const {
    enableHighAccuracy = true,
    timeout = 30000, // 30 seconden timeout (was 10)
    maximumAge = 60000, // Gebruik cached positie tot 60 sec oud (was 0)
    watch = true,
  } = options;

  const [state, setState] = useState<GpsTrackingState>({
    position: null,
    error: null,
    isTracking: false,
    isSupported: 'geolocation' in navigator,
    permissionState: 'unknown',
  });

  const watchIdRef = useRef<number | null>(null);

  const handleSuccess = useCallback((geoPosition: GeolocationPosition) => {
    const position: GpsPosition = {
      lat: geoPosition.coords.latitude,
      lng: geoPosition.coords.longitude,
      accuracy: geoPosition.coords.accuracy,
      heading: geoPosition.coords.heading,
      speed: geoPosition.coords.speed,
      timestamp: geoPosition.timestamp,
    };

    setState(prev => ({
      ...prev,
      position,
      error: null,
      isTracking: true,
      permissionState: 'granted',
    }));
  }, []);

  const handleError = useCallback((error: GeolocationPositionError) => {
    let errorMessage = 'Unknown GPS error';
    let permissionState: 'granted' | 'denied' | 'prompt' | 'unknown' = 'unknown';

    switch (error.code) {
      case error.PERMISSION_DENIED:
        errorMessage = 'GPS toestemming geweigerd. Schakel locatie in via je browser instellingen.';
        permissionState = 'denied';
        break;
      case error.POSITION_UNAVAILABLE:
        errorMessage = 'Locatie niet beschikbaar. Controleer je GPS signaal.';
        break;
      case error.TIMEOUT:
        errorMessage = 'GPS timeout. Probeer het opnieuw.';
        break;
    }

    setState(prev => ({
      ...prev,
      error: errorMessage,
      isTracking: false,
      permissionState,
    }));
  }, []);

  const startTracking = useCallback(() => {
    if (!state.isSupported) {
      setState(prev => ({
        ...prev,
        error: 'GPS wordt niet ondersteund door deze browser.',
      }));
      return;
    }

    const geoOptions: PositionOptions = {
      enableHighAccuracy,
      timeout,
      maximumAge,
    };

    if (watch) {
      // Continuous tracking
      watchIdRef.current = navigator.geolocation.watchPosition(
        handleSuccess,
        handleError,
        geoOptions
      );
    } else {
      // Single position
      navigator.geolocation.getCurrentPosition(
        handleSuccess,
        handleError,
        geoOptions
      );
    }

    setState(prev => ({
      ...prev,
      isTracking: true,
      error: null,
    }));
  }, [state.isSupported, enableHighAccuracy, timeout, maximumAge, watch, handleSuccess, handleError]);

  const stopTracking = useCallback(() => {
    if (watchIdRef.current !== null) {
      navigator.geolocation.clearWatch(watchIdRef.current);
      watchIdRef.current = null;
    }

    setState(prev => ({
      ...prev,
      isTracking: false,
    }));
  }, []);

  // Auto-start tracking on mount
  useEffect(() => {
    if (watch) {
      startTracking();
    }

    return () => {
      stopTracking();
    };
  }, [watch]); // Only on mount/unmount

  return {
    ...state,
    startTracking,
    stopTracking,
  };
}
