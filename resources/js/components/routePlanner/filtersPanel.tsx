import React from 'react';
import { usePlanner } from '../../hooks/usePlanner';

type Props = {
  onGenerate: () => void;
};

export default function FilterPanel({ onGenerate }: Props) {
  const {
    startLocation,
    setStartLocation,
    endLocation,
    setEndLocation,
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
    isLoop,
    setIsLoop,
    loading,
  } = usePlanner();

  const [gettingLocation, setGettingLocation] = React.useState(false);

  const handleTerrainToggle = (terrainType: 'natuur' | 'stad' | 'gemengd') => {
    if (terrain.includes(terrainType)) {
      setTerrain(terrain.filter((t) => t !== terrainType));
    } else {
      setTerrain([...terrain, terrainType]);
    }
  };

  const handleGetCurrentLocation = async (fieldType: 'start' | 'end') => {
    if (!navigator.geolocation) {
      alert('GPS locatie wordt niet ondersteund door je browser');
      return;
    }

    setGettingLocation(true);

    navigator.geolocation.getCurrentPosition(
      async (position) => {
        const { latitude, longitude } = position.coords;
        
        try {
          // Reverse geocode via Laravel backend (avoid CORS)
          const response = await fetch(
            `/api/geocode/reverse?lat=${latitude}&lon=${longitude}`,
            {
              headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
              },
            }
          );

          if (response.ok) {
            const data = await response.json();
            if (data.success && data.location) {
              if (fieldType === 'start') {
                setStartLocation(data.location);
              } else {
                setEndLocation(data.location);
              }
            } else {
              // Fallback: gebruik coordinaten
              const coords = `${latitude.toFixed(4)}, ${longitude.toFixed(4)}`;
              if (fieldType === 'start') {
                setStartLocation(coords);
              } else {
                setEndLocation(coords);
              }
            }
          } else {
            throw new Error('Reverse geocoding failed');
          }
        } catch (error) {
          console.error('Reverse geocoding failed:', error);
          // Fallback: gebruik coordinaten
          const coords = `${latitude.toFixed(4)}, ${longitude.toFixed(4)}`;
          if (fieldType === 'start') {
            setStartLocation(coords);
          } else {
            setEndLocation(coords);
          }
        } finally {
          setGettingLocation(false);
        }
      },
      (error) => {
        console.error('Geolocation error:', error);
        let message = 'Kon locatie niet ophalen.';
        
        if (error.code === 1) {
          message = 'GPS toestemming geweigerd. Schakel locatie in via browser instellingen.';
        } else if (error.code === 2) {
          message = 'Locatie niet beschikbaar. Probeer het buiten of bij een raam.';
        } else if (error.code === 3) {
          message = 'GPS timeout. Probeer het opnieuw - eerste GPS fix kan tot 60 seconden duren.';
        }
        
        alert(message);
        setGettingLocation(false);
      },
      {
        enableHighAccuracy: true,
        timeout: 30000, // 30 seconden (was 10)
        maximumAge: 60000, // Gebruik cached locatie tot 60 sec oud
      }
    );
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    onGenerate();
  };

  return (
    <aside className="filters">
      <h2 className="filters-title">🔍 Route Criteria</h2>

      <form onSubmit={handleSubmit} className="filters-form">
        {/* Startlocatie */}
        <div className="form-group">
          <label htmlFor="startLocation">
            📍 Startlocatie
          </label>
          <div className="input-with-button">
            <input
              id="startLocation"
              type="text"
              placeholder="Bijv. Leuven, België of Brussel"
              value={startLocation}
              onChange={(e) => setStartLocation(e.target.value)}
              required
            />
            <button 
              type="button" 
              className="btn-gps"
              onClick={() => handleGetCurrentLocation('start')}
              disabled={gettingLocation || loading}
              title="Gebruik huidige locatie"
            >
              {gettingLocation ? '⏳' : '📍'}
            </button>
          </div>
        </div>

        {/* Eindlocatie - alleen tonen als het geen lus is */}
        {!isLoop && (
          <div className="form-group">
            <label htmlFor="endLocation">
              🎯 Eindbestemming
            </label>
            <div className="input-with-button">
              <input
                id="endLocation"
                type="text"
                placeholder="Bijv. Antwerpen, België"
                value={endLocation}
                onChange={(e) => setEndLocation(e.target.value)}
                required={!isLoop}
              />
              <button 
                type="button" 
                className="btn-gps"
                onClick={() => handleGetCurrentLocation('end')}
                disabled={gettingLocation || loading}
                title="Gebruik huidige locatie"
              >
                {gettingLocation ? '⏳' : '📍'}
              </button>
            </div>
          </div>
        )}

        {/* Route Type */}
        <div className="form-group">
          <label htmlFor="routeType">
            🚴 Type tocht
          </label>
          <select
            id="routeType"
            value={routeType}
            onChange={(e) => setRouteType(e.target.value as any)}
            required
          >
            <option value="">Selecteer type</option>
            <option value="recreatief">Recreatief</option>
            <option value="sport">Sport</option>
            <option value="mtb">Mountainbike</option>
            <option value="sightseeing">Sightseeing</option>
            <option value="familie">Familie</option>
          </select>
        </div>

        {/* Afstand */}
        <div className="form-group">
          <label htmlFor="distance">
            📏 Afstand (km) {isLoop ? '' : '(optioneel)'}
          </label>
          <input
            id="distance"
            type="number"
            min={isLoop ? 1 : 0}
            max="200"
            placeholder={isLoop ? "Bijv. 25" : "Laat leeg voor directe route"}
            value={distance || ''}
            onChange={(e) => setDistance(e.target.value ? Number(e.target.value) : null)}
            required={isLoop}
          />
          {!isLoop && (
            <small style={{ color: '#94a3b8', fontSize: '0.75rem', marginTop: '0.25rem', display: 'block' }}>
              Laat leeg voor de kortste route tussen start en eindpunt
            </small>
          )}
        </div>

        {/* Tijdsduur */}
        <div className="form-group">
          <label htmlFor="duration">
            ⏱️ Max. duur (minuten)
          </label>
          <input
            id="duration"
            type="number"
            min="15"
            max="480"
            placeholder="Bijv. 90"
            value={duration}
            onChange={(e) => setDuration(Number(e.target.value))}
          />
        </div>

        {/* Moeilijkheid */}
        <div className="form-group">
          <label htmlFor="difficulty">
            ⛰️ Moeilijkheid
          </label>
          <select
            id="difficulty"
            value={difficulty}
            onChange={(e) => setDifficulty(e.target.value as any)}
          >
            <option value="">Maakt niet uit</option>
            <option value="easy">Makkelijk (vlak)</option>
            <option value="medium">Gemiddeld</option>
            <option value="hard">Zwaar (heuvels)</option>
          </select>
        </div>

        {/* Route Preference */}
        <div className="form-group">
          <label htmlFor="routePreference">
            🎯 Route voorkeur
          </label>
          <select
            id="routePreference"
            value={routePreference}
            onChange={(e) => setRoutePreference(e.target.value as any)}
          >
            <option value="fastest">⚡ Snelste route</option>
            <option value="balanced">⚖️ Gebalanceerd</option>
            <option value="scenic">🌄 Mooiste route</option>
          </select>
          <small style={{ color: '#94a3b8', fontSize: '0.75rem', marginTop: '0.25rem', display: 'block' }}>
            {routePreference === 'fastest' && 'Kies de meest directe weg'}
            {routePreference === 'balanced' && 'Mix van snelheid en mooie wegen'}
            {routePreference === 'scenic' && 'Kies voor mooie, rustige wegen'}
          </small>
        </div>

        {/* Omgevingstype */}
        <div className="form-group">
          <label className="form-group-label">🌳 Omgeving</label>
          <div className="checkbox-group">
            <label className="checkbox-label">
              <input
                type="checkbox"
                checked={terrain.includes('natuur')}
                onChange={() => handleTerrainToggle('natuur')}
              />
              <span>Natuur</span>
            </label>
            <label className="checkbox-label">
              <input
                type="checkbox"
                checked={terrain.includes('stad')}
                onChange={() => handleTerrainToggle('stad')}
              />
              <span>Stad</span>
            </label>
            <label className="checkbox-label">
              <input
                type="checkbox"
                checked={terrain.includes('gemengd')}
                onChange={() => handleTerrainToggle('gemengd')}
              />
              <span>Gemengd</span>
            </label>
          </div>
        </div>

        {/* Voorkeuren */}
        <div className="form-group">
          <label className="form-group-label">✨ Extra voorkeuren</label>
          <div className="checkbox-group">
            <label className="checkbox-label">
              <input
                type="checkbox"
                checked={preferences.horeca}
                onChange={(e) =>
                  setPreferences({ ...preferences, horeca: e.target.checked })
                }
              />
              <span>☕ Horeca onderweg</span>
            </label>
            <label className="checkbox-label">
              <input
                type="checkbox"
                checked={preferences.sights}
                onChange={(e) =>
                  setPreferences({ ...preferences, sights: e.target.checked })
                }
              />
              <span>🏛️ Bezienswaardigheden</span>
            </label>
            <label className="checkbox-label">
              <input
                type="checkbox"
                checked={preferences.rest}
                onChange={(e) =>
                  setPreferences({ ...preferences, rest: e.target.checked })
                }
              />
              <span>🪑 Rustplekken</span>
            </label>
          </div>
        </div>

        {/* Route Type (Lus of A->B) */}
        <div className="form-group">
          <label className="form-group-label">🔄 Route type</label>
          <div className="radio-group">
            <label className="radio-label">
              <input
                type="radio"
                name="isLoop"
                checked={isLoop}
                onChange={() => setIsLoop(true)}
              />
              <span>Lus (terug naar start)</span>
            </label>
            <label className="radio-label">
              <input
                type="radio"
                name="isLoop"
                checked={!isLoop}
                onChange={() => setIsLoop(false)}
              />
              <span>Van A naar B</span>
            </label>
          </div>
        </div>

        {/* Submit Button */}
        <button 
          type="submit" 
          className="btn-generate"
          disabled={loading}
        >
          {loading ? '⏳ Genereren...' : '🚀 Genereer route'}
        </button>
      </form>
    </aside>
  );
}