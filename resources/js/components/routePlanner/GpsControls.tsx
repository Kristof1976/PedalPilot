import React from 'react';
import { Button } from '../ui/button';
import { Navigation, NavigationOff, Loader2 } from 'lucide-react';
import { Alert, AlertDescription } from '../ui/alert';

interface GpsControlsProps {
  isTracking: boolean;
  isSupported: boolean;
  error: string | null;
  autoCenter: boolean;
  onToggleTracking: () => void;
  onToggleAutoCenter: () => void;
  distanceToRoute?: number;
  isOnRoute?: boolean;
}

export default function GpsControls({
  isTracking,
  isSupported,
  error,
  autoCenter,
  onToggleTracking,
  onToggleAutoCenter,
  distanceToRoute,
  isOnRoute,
}: GpsControlsProps) {
  if (!isSupported) {
    return (
      <Alert variant="destructive" className="m-4">
        <AlertDescription>
          GPS wordt niet ondersteund door deze browser.
        </AlertDescription>
      </Alert>
    );
  }

  return (
    <div className="absolute top-4 right-4 z-[1000] flex flex-col gap-2">
      {/* GPS Toggle Button */}
      <Button
        variant={isTracking ? "default" : "outline"}
        size="icon"
        onClick={onToggleTracking}
        className="bg-white shadow-lg hover:bg-gray-50"
        title={isTracking ? "Stop GPS tracking" : "Start GPS tracking"}
      >
        {isTracking ? (
          <Navigation className="h-5 w-5 text-blue-500" />
        ) : (
          <NavigationOff className="h-5 w-5" />
        )}
      </Button>

      {/* Auto-center Toggle */}
      {isTracking && (
        <Button
          variant={autoCenter ? "default" : "outline"}
          size="icon"
          onClick={onToggleAutoCenter}
          className="bg-white shadow-lg hover:bg-gray-50"
          title={autoCenter ? "Disable auto-center" : "Enable auto-center"}
        >
          <Navigation 
            className={`h-5 w-5 ${autoCenter ? 'text-blue-500' : ''}`} 
          />
        </Button>
      )}

      {/* Error Alert */}
      {error && (
        <Alert variant="destructive" className="max-w-xs">
          <AlertDescription className="text-sm">
            {error}
          </AlertDescription>
        </Alert>
      )}

      {/* Route Status */}
      {isTracking && distanceToRoute !== undefined && (
        <div className="bg-white shadow-lg rounded-lg p-3 max-w-xs">
          <div className="flex items-center gap-2">
            <div
              className={`w-3 h-3 rounded-full ${
                isOnRoute ? 'bg-green-500' : 'bg-orange-500'
              }`}
            />
            <span className="text-sm font-medium">
              {isOnRoute ? 'Op de route' : 'Naast de route'}
            </span>
          </div>
          {!isOnRoute && (
            <p className="text-xs text-gray-600 mt-1">
              {distanceToRoute < 1000
                ? `${Math.round(distanceToRoute)}m van route`
                : `${(distanceToRoute / 1000).toFixed(1)}km van route`}
            </p>
          )}
        </div>
      )}
    </div>
  );
}
