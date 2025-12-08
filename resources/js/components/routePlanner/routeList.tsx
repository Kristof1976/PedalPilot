import React from 'react';
import { usePlanner } from '../../hooks/usePlanner';

export default function RouteList() {
  const { routes, selectedRoute, setSelectedRoute } = usePlanner();

  const handleDownloadGpx = async (route: typeof routes[0], e: React.MouseEvent) => {
    e.stopPropagation(); // Prevent selecting the route when clicking download
    
    try {
      const response = await fetch('/api/export/gpx', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/gpx+xml',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        },
        body: JSON.stringify({
          coordinates: route.route.coordinates,
          distance: route.route.distance,
          duration: route.route.duration,
          name: route.title,
          description: route.description,
        }),
      });

      if (!response.ok) {
        throw new Error('GPX export failed');
      }

      // Get the GPX content
      const gpxBlob = await response.blob();
      
      // Create download link
      const url = window.URL.createObjectURL(gpxBlob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `${route.title.replace(/[^a-zA-Z0-9\s]/g, '').replace(/\s+/g, '_')}.gpx`;
      document.body.appendChild(a);
      a.click();
      window.URL.revokeObjectURL(url);
      document.body.removeChild(a);
    } catch (error) {
      console.error('Error downloading GPX:', error);
      alert('Kon GPX bestand niet downloaden');
    }
  };

  if (routes.length === 0) {
    return null;
  }

  return (
    <div className="route-list">
      <h3>Kies je route</h3>
      <p className="route-list-intro">
        Op basis van je voorkeuren hebben we {routes.length} route{routes.length > 1 ? 's' : ''} voor je gevonden:
      </p>

      <div className="route-cards">
        {routes.map((route) => (
          <div
            key={route.id}
            className={`route-card ${selectedRoute?.id === route.id ? 'selected' : ''}`}
            onClick={() => setSelectedRoute(route)}
          >
            <div className="route-card-header">
              <h4>{route.title}</h4>
              <div className="route-card-actions">
                {selectedRoute?.id === route.id && (
                  <span className="selected-badge">✓ Geselecteerd</span>
                )}
                <button
                  className="btn-download-gpx"
                  onClick={(e) => handleDownloadGpx(route, e)}
                  title="Download GPX bestand"
                >
                  📥 GPX
                </button>
              </div>
            </div>

            <p className="route-description">{route.description}</p>

            <div className="route-stats">
              <div className="stat">
                <span className="stat-icon">📏</span>
                <span className="stat-value">{route.route.distance.toFixed(1)} km</span>
              </div>
              <div className="stat">
                <span className="stat-icon">⏱️</span>
                <span className="stat-value">
                  {Math.floor(route.route.duration / 60)}:{String(Math.floor(route.route.duration % 60)).padStart(2, '0')}
                </span>
              </div>
              {route.route.ascent !== undefined && route.route.ascent > 0 && (
                <div className="stat">
                  <span className="stat-icon">⛰️</span>
                  <span className="stat-value">{Math.round(route.route.ascent)} m</span>
                </div>
              )}
            </div>

            {route.highlights && (
              <div className="route-highlights">
                <strong>Highlights:</strong> {route.highlights}
              </div>
            )}

            {route.suitability && (
              <div className="route-suitability">
                <strong>Geschikt voor:</strong> {route.suitability}
              </div>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
