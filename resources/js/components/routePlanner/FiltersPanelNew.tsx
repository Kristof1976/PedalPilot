import React, { useState } from 'react';
import { usePlanner } from '../../hooks/usePlanner';
import { Button } from '../ui/button';
import { MapPin, Navigation2, ChevronDown, ChevronUp, Plus, X } from 'lucide-react';
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from '../ui/collapsible';

type Props = {
  onGenerate: () => void;
};

export default function FiltersPanelNew({ onGenerate }: Props) {
  const {
    startLocation,
    setStartLocation,
    endLocation,
    setEndLocation,
    distance,
    setDistance,
    difficulty,
    setDifficulty,
    routePreference,
    setRoutePreference,
    preferences,
    setPreferences,
    terrain,
    setTerrain,
    isLoop,
    setIsLoop,
    waypoints,
    setWaypoints,
    loading,
  } = usePlanner();

  const [gettingLocation, setGettingLocation] = useState(false);
  
  // Accordion state - all open by default for better UX
  const [openSections, setOpenSections] = useState({
    basic: true,
    waypoints: true,
    preferences: true,
    terrain: true,
  });

  const toggleSection = (section: keyof typeof openSections) => {
    setOpenSections(prev => ({ ...prev, [section]: !prev[section] }));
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
              const coords = `${latitude.toFixed(4)}, ${longitude.toFixed(4)}`;
              if (fieldType === 'start') {
                setStartLocation(coords);
              } else {
                setEndLocation(coords);
              }
            }
          }
        } catch (error) {
          console.error('Reverse geocoding failed:', error);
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
        timeout: 30000,
        maximumAge: 60000,
      }
    );
  };

  const handleTerrainToggle = (terrainType: 'natuur' | 'stad' | 'gemengd') => {
    if (terrain.includes(terrainType)) {
      const newTerrain = terrain.filter((t) => t !== terrainType);
      console.log('🔧 Removing terrain:', terrainType, 'new terrain:', newTerrain);
      setTerrain(newTerrain);
    } else {
      const newTerrain = [...terrain, terrainType];
      console.log('🔧 Adding terrain:', terrainType, 'new terrain:', newTerrain);
      setTerrain(newTerrain);
    }
  };

  const handlePreferenceToggle = (pref: keyof typeof preferences) => {
    const newPreferences = {
      ...preferences,
      [pref]: !preferences[pref],
    };
    console.log('🔧 Toggling preference:', pref, 'new state:', newPreferences);
    setPreferences(newPreferences);
  };

  const addWaypoint = () => {
    setWaypoints([...waypoints, '']);
  };

  const removeWaypoint = (index: number) => {
    setWaypoints(waypoints.filter((_, i) => i !== index));
  };

  const updateWaypoint = (index: number, value: string) => {
    const updated = [...waypoints];
    updated[index] = value;
    setWaypoints(updated);
  };

  return (
    <div className="filters">
      <h2 className="filters-title">Route Planner</h2>
      
      <form className="filters-form" onSubmit={(e) => { e.preventDefault(); onGenerate(); }}>
        
        {/* BASIS INSTELLINGEN - Altijd zichtbaar */}
        <Collapsible open={openSections.basic} onOpenChange={() => toggleSection('basic')}>
          <CollapsibleTrigger className="w-full flex items-center justify-between p-3 bg-slate-800 rounded-lg hover:bg-slate-700 transition-colors">
            <span className="font-semibold flex items-center gap-2">
              <MapPin className="h-4 w-4" />
              Basis Route
            </span>
            {openSections.basic ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}
          </CollapsibleTrigger>
          
          <CollapsibleContent className="mt-3 space-y-4">
            {/* Route Type Toggle */}
            <div className="form-group">
              <label className="form-group-label">Route Type</label>
              <div className="flex gap-2">
                <Button
                  type="button"
                  variant={isLoop ? "default" : "outline"}
                  className="flex-1"
                  onClick={() => setIsLoop(true)}
                >
                  🔄 Rondje
                </Button>
                <Button
                  type="button"
                  variant={!isLoop ? "default" : "outline"}
                  className="flex-1"
                  onClick={() => setIsLoop(false)}
                >
                  📍 A naar B
                </Button>
              </div>
            </div>

            {/* Start Locatie */}
            <div className="form-group">
              <label className="form-group-label">
                {isLoop ? 'Start & Eind Locatie' : 'Start Locatie'}
              </label>
              <div className="input-with-button">
                <input
                  type="text"
                  value={startLocation}
                  onChange={(e) => setStartLocation(e.target.value)}
                  placeholder="Bijv. Leuven, België"
                  required
                />
                <button
                  type="button"
                  className="btn-gps"
                  onClick={() => handleGetCurrentLocation('start')}
                  disabled={gettingLocation}
                  title="Gebruik huidige locatie"
                >
                  <Navigation2 className="h-4 w-4" />
                </button>
              </div>
            </div>

            {/* Eind Locatie (alleen voor A naar B) */}
            {!isLoop && (
              <div className="form-group">
                <label className="form-group-label">Eind Locatie</label>
                <div className="input-with-button">
                  <input
                    type="text"
                    value={endLocation || ''}
                    onChange={(e) => setEndLocation(e.target.value)}
                    placeholder="Bijv. Brussel, België"
                  />
                  <button
                    type="button"
                    className="btn-gps"
                    onClick={() => handleGetCurrentLocation('end')}
                    disabled={gettingLocation}
                    title="Gebruik huidige locatie"
                  >
                    <Navigation2 className="h-4 w-4" />
                  </button>
                </div>
              </div>
            )}

            {/* Afstand */}
            <div className="form-group">
              <div className="flex items-center justify-between mb-2">
                <label className="form-group-label">
                  {isLoop ? 'Afstand' : 'Afstand (optioneel)'}
                  {distance ? `: ${distance} km` : ': Standaard kortste route'}
                </label>
                {!isLoop && (
                  <button
                    type="button"
                    onClick={() => setDistance(distance ? null : 25)}
                    className="text-xs px-2 py-1 rounded bg-slate-700 hover:bg-slate-600 transition-colors"
                  >
                    {distance ? '❌ Verwijder' : '➕ Voeg toe'}
                  </button>
                )}
              </div>
              {(isLoop || distance) && (
                <>
                  <input
                    type="range"
                    min="5"
                    max="100"
                    step="5"
                    value={distance || 25}
                    onChange={(e) => setDistance(Number(e.target.value))}
                    className="w-full accent-blue-500"
                  />
                  <div className="flex justify-between text-xs text-slate-400 mt-1">
                    <span>5 km</span>
                    <span>100 km</span>
                  </div>
                </>
              )}
              {!isLoop && !distance && (
                <p className="text-xs text-slate-500 mt-1">
                  💡 Krijg kortste/snelste route. Klik "➕ Voeg toe" voor scenic omwegen.
                </p>
              )}
              {!isLoop && distance && (
                <p className="text-xs text-slate-500 mt-1">
                  💡 Hogere afstand dan direct = scenic omwegen
                </p>
              )}
            </div>

            {/* Moeilijkheid & Route Voorkeur in één rij */}
            <div className="grid grid-cols-2 gap-3">
              <div className="form-group">
                <label className="form-group-label text-xs">Moeilijkheid</label>
                <select
                  value={difficulty}
                  onChange={(e) => setDifficulty(e.target.value as any)}
                  className="text-sm"
                >
                  <option value="">Auto</option>
                  <option value="easy">Makkelijk</option>
                  <option value="medium">Gemiddeld</option>
                  <option value="hard">Uitdagend</option>
                </select>
              </div>

              <div className="form-group">
                <label className="form-group-label text-xs">Voorkeur</label>
                <select
                  value={routePreference}
                  onChange={(e) => setRoutePreference(e.target.value as any)}
                  className="text-sm"
                >
                  <option value="balanced">Gebalanceerd</option>
                  <option value="fastest">Snelste</option>
                  <option value="shortest">Kortste</option>
                  <option value="scenic">Scenic</option>
                </select>
              </div>
            </div>
          </CollapsibleContent>
        </Collapsible>

        {/* TUSSENSTOPS - Nieuw! */}
        <Collapsible open={openSections.waypoints} onOpenChange={() => toggleSection('waypoints')}>
          <CollapsibleTrigger className="w-full flex items-center justify-between p-3 bg-slate-800 rounded-lg hover:bg-slate-700 transition-colors">
            <span className="font-semibold flex items-center gap-2">
              <MapPin className="h-4 w-4" />
              Tussenstops {waypoints.length > 0 && `(${waypoints.length})`}
            </span>
            {openSections.waypoints ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}
          </CollapsibleTrigger>
          
          <CollapsibleContent className="mt-3 space-y-3">
            <p className="text-sm text-slate-400">
              Voeg plaatsen toe waar je langs wilt rijden
            </p>
            
            {waypoints.map((waypoint, index) => (
              <div key={index} className="input-with-button">
                <input
                  type="text"
                  value={waypoint}
                  onChange={(e) => updateWaypoint(index, e.target.value)}
                  placeholder={`Tussenstop ${index + 1}`}
                  className="flex-1"
                />
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  onClick={() => removeWaypoint(index)}
                  className="h-10 w-10"
                >
                  <X className="h-4 w-4" />
                </Button>
              </div>
            ))}

            <Button
              type="button"
              variant="outline"
              onClick={addWaypoint}
              className="w-full"
            >
              <Plus className="h-4 w-4 mr-2" />
              Tussenstop toevoegen
            </Button>
          </CollapsibleContent>
        </Collapsible>

        {/* VOORKEUREN */}
        <Collapsible open={openSections.preferences} onOpenChange={() => toggleSection('preferences')}>
          <CollapsibleTrigger className="w-full flex items-center justify-between p-3 bg-slate-800 rounded-lg hover:bg-slate-700 transition-colors">
            <span className="font-semibold">Extra Voorkeuren</span>
            {openSections.preferences ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}
          </CollapsibleTrigger>
          
          <CollapsibleContent className="mt-3 space-y-3">
            <div className="checkbox-group">
              {[
                { value: 'horeca' as const, label: '🍴 Horeca' },
                { value: 'sights' as const, label: '🏛️ Bezienswaardigheden' },
                { value: 'rest' as const, label: '🪑 Rustplekken' },
              ].map(({ value, label }) => (
                <label key={value} className="checkbox-label">
                  <input
                    type="checkbox"
                    checked={preferences[value]}
                    onChange={() => handlePreferenceToggle(value)}
                  />
                  <span>{label}</span>
                </label>
              ))}
            </div>
          </CollapsibleContent>
        </Collapsible>

        {/* OMGEVING */}
        <Collapsible open={openSections.terrain} onOpenChange={() => toggleSection('terrain')}>
          <CollapsibleTrigger className="w-full flex items-center justify-between p-3 bg-slate-800 rounded-lg hover:bg-slate-700 transition-colors">
            <span className="font-semibold">Omgeving</span>
            {openSections.terrain ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}
          </CollapsibleTrigger>
          
          <CollapsibleContent className="mt-3">
            <div className="checkbox-group">
              {[
                { value: 'natuur' as const, label: '🌲 Natuur' },
                { value: 'stad' as const, label: '🏙️ Stad' },
                { value: 'gemengd' as const, label: '🌆 Gemengd' },
              ].map(({ value, label }) => (
                <label key={value} className="checkbox-label">
                  <input
                    type="checkbox"
                    checked={terrain.includes(value)}
                    onChange={() => handleTerrainToggle(value)}
                  />
                  <span>{label}</span>
                </label>
              ))}
            </div>
          </CollapsibleContent>
        </Collapsible>

        {/* GENEREER KNOP */}
        <button
          type="submit"
          className="btn-generate"
          disabled={loading}
        >
          {loading ? 'Routes worden gegenereerd...' : '🚴 Genereer Routes'}
        </button>
      </form>
    </div>
  );
}
