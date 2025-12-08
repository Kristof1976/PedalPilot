<?php

namespace App\Services;

class GpxService
{
    /**
     * Generate GPX XML from route data
     */
    public function generateGpx(array $route, string $routeName = 'PedalPilot Route'): string
    {
        $coordinates = $route['coordinates'] ?? [];
        $distance = $route['distance'] ?? 0;
        $duration = $route['duration'] ?? 0;
        $description = $route['description'] ?? '';
        
        $now = now()->toIso8601String();
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<gpx version="1.1" creator="PedalPilot" xmlns="http://www.topografix.com/GPX/1/1" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.topografix.com/GPX/1/1 http://www.topografix.com/GPX/1/1/gpx.xsd">' . "\n";
        
        // Metadata
        $xml .= '  <metadata>' . "\n";
        $xml .= '    <name>' . htmlspecialchars($routeName) . '</name>' . "\n";
        $xml .= '    <desc>' . htmlspecialchars($description) . '</desc>' . "\n";
        $xml .= '    <time>' . $now . '</time>' . "\n";
        $xml .= '    <keywords>cycling, bike, route</keywords>' . "\n";
        $xml .= '  </metadata>' . "\n";
        
        // Track
        $xml .= '  <trk>' . "\n";
        $xml .= '    <name>' . htmlspecialchars($routeName) . '</name>' . "\n";
        $xml .= '    <desc>' . htmlspecialchars($description) . '</desc>' . "\n";
        $xml .= '    <type>cycling</type>' . "\n";
        
        // Track segment with all coordinates
        $xml .= '    <trkseg>' . "\n";
        foreach ($coordinates as $coord) {
            $lat = $coord[0];
            $lng = $coord[1];
            $xml .= '      <trkpt lat="' . $lat . '" lon="' . $lng . '">' . "\n";
            $xml .= '      </trkpt>' . "\n";
        }
        $xml .= '    </trkseg>' . "\n";
        $xml .= '  </trk>' . "\n";
        
        // Add waypoints for start and end
        if (!empty($coordinates)) {
            $start = $coordinates[0];
            $end = $coordinates[count($coordinates) - 1];
            
            $xml .= '  <wpt lat="' . $start[0] . '" lon="' . $start[1] . '">' . "\n";
            $xml .= '    <name>Start</name>' . "\n";
            $xml .= '    <sym>Flag, Blue</sym>' . "\n";
            $xml .= '  </wpt>' . "\n";
            
            $xml .= '  <wpt lat="' . $end[0] . '" lon="' . $end[1] . '">' . "\n";
            $xml .= '    <name>Finish</name>' . "\n";
            $xml .= '    <sym>Flag, Red</sym>' . "\n";
            $xml .= '  </wpt>' . "\n";
        }
        
        $xml .= '</gpx>';
        
        return $xml;
    }
}
