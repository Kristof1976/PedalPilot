# PedalPilot - Filter Status

## ✅ Werkende Filters

### 📍 Locaties
- **Startlocatie**: ✅ Volledig werkend (geocoding + GPS button)
- **Eindbestemming**: ✅ Alleen voor A→B routes (geocoding + GPS button)

### 🚴 Route Type
- **Recreatief**: ✅ Gebruikt `cycling-regular` profiel
- **Sport**: ✅ Gebruikt `cycling-road` profiel (snellere wegen)
- **MTB**: ✅ Gebruikt `cycling-mountain` profiel (gravel/offroad)
- **Sightseeing**: ✅ Gebruikt `cycling-regular` profiel
- **Familie**: ✅ Gebruikt `cycling-regular` profiel

### 📏 Afstand & Duur
- **Afstand (km)**: ✅ Werkend voor lusroutes, optioneel voor A→B
  - Lusroutes: Gebruikt driehoeks/vierkant patroon met berekende radius
  - A→B routes: ORS berekent kortste route als niet opgegeven
- **Max. duur**: ⚠️ Wordt nog niet gebruikt (ORS API heeft geen duration limit parameter)

### ⛰️ Moeilijkheid
- **Easy**: ✅ Gebruikt `recommended` preference (relaxed routes)
- **Medium**: ✅ Gebruikt `recommended` preference (balanced)
- **Hard**: ✅ Gebruikt `fastest` preference (challenging, direct) + elevation data

### 🌳 Omgeving (Terrain)
- **Natuur**: ✅ Vermijdt highways en ferries (prefereert rustige wegen)
- **Stad**: ✅ Geen beperkingen (ORS kiest natuurlijk stadswegen)
- **Gemengd**: ✅ Geen beperkingen (combinatie mogelijk)

### 🔄 Route Type (Lus/A→B)
- **Lus**: ✅ Genereert 3 varianten met verschillende patronen:
  - Variant 1: Driehoek (60°, 180°, 300°) - soepelste route
  - Variant 2: Driehoek geroteerd (0°, 120°, 240°)
  - Variant 3: Vierkant (45°, 135°, 225°, 315°)
- **A→B**: ✅ Genereert 3 varianten:
  - Variant 1: Recommended route met klein omweg
  - Variant 2: Snelste/directe route
  - Variant 3: Scenic route met grotere omweg

## ⚠️ Filters Niet (Volledig) Geïmplementeerd

### ✨ Extra Voorkeuren
Deze zijn momenteel **alleen zichtbaar in AI descriptions**, niet in route berekening:
- **☕ Horeca onderweg**: ⚠️ Alleen in AI beschrijving genoemd
- **🏛️ Bezienswaardigheden**: ⚠️ Alleen in AI beschrijving genoemd
- **🪑 Rustplekken**: ⚠️ Alleen in AI beschrijving genoemd

**Reden**: OpenRouteService API heeft geen POI (Points of Interest) filtering. Om dit te implementeren hebben we nodig:
- Separate POI API calls (Overpass API, Google Places, etc.)
- Waypoint injection op basis van POIs
- Complexere route algoritmes

### ⏱️ Max. Duur
- **Status**: ⚠️ Input wordt niet gebruikt in route generatie
- **Reden**: ORS API heeft geen `max_duration` parameter
- **Mogelijke oplossing**: Post-processing filter om routes te verwerpen die te lang zijn

## 🐛 Bekende Issues

### "Bolletje Garen" Effect bij Lusroutes
**Symptoom**: Lusroutes maken soms wirwar/kluwen van wegen  
**Oorzaak**: Waypoints te dicht bij elkaar → ORS maakt complexe routing tussen punten  
**Oplossing (geïmplementeerd)**:
- Radius vergroot van `totalDistance/10` naar `totalDistance/8`
- Minder waypoints: driehoek (3 punten) i.p.v. hexagon (6 punten)
- Soepelere patronen voor natuurlijkere routes

### Afstand Nauwkeurigheid
**Symptoom**: Gegenereerde routes zijn ±10-20% korter/langer dan gevraagd  
**Oorzaak**: 
- Rechte lijn radius vs. werkelijke weg afstand
- ORS "recommended" preference kan langere scenic routes kiezen
**Status**: Acceptabel (realistisch voor echte fietsroutes)

## 🔧 Implementatie Details

### OpenRouteService API Parameters
```php
// Wat we gebruiken:
- coordinates: array van [lng, lat] waypoints
- preference: 'recommended' of 'fastest'
- profile: 'cycling-regular', 'cycling-road', 'cycling-mountain'
- units: 'km'
- elevation: true/false
- instructions: true
- options.avoid_features: ['highways', 'ferries'] voor natuur routes

// Wat ORS NIET ondersteunt:
- max_duration (geen tijdslimiet)
- POI filtering (geen horeca/sights/rest waypoints)
- terrain_type (geen expliciete natuur/stad keuze)
- surface_type (behalve MTB profiel)
```

### Route Variant Generatie
1. **Variant 0**: Recommended (balanced, kleine detour voor scenic)
2. **Variant 1**: Fastest (meest directe route)
3. **Variant 2**: Scenic (grotere detour voor interessanter pad)

Verschillen worden gemaakt door:
- `preference` parameter (recommended vs fastest)
- `variantIndex` voor verschillende waypoint patronen
- Perpendicular offset bij A→B routes voor scenic detour

## 📝 Aanbevelingen

### Korte Termijn
1. ✅ Lusroutes verbeteren (GEDAAN - driehoekspatroon)
2. ⚠️ Duration filter implementeren (post-processing)
3. ⚠️ Betere error messages als route te kort/lang is

### Lange Termijn
1. POI integratie voor horeca/sights/rest waypoints
2. Manual route editing (Leaflet drawing tools)
3. Route optimalisatie algoritme voor betere afstand matching
4. Elevation profile visualization
5. Real-time route preview tijdens waypoint aanpassing
