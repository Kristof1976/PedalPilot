<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAIService
{
    protected ?string $apiKey;
    protected string $baseUrl = 'https://api.openai.com/v1';

    public function __construct()
    {
        $this->apiKey = config('services.openai.key');
    }

    /**
     * Generate route suggestions based on user criteria
     * Returns multiple route variations with descriptions
     */
    public function generateRouteSuggestions(array $criteria, array $pois = []): array
    {
        // If no API key, return fallback suggestions
        if (empty($this->apiKey)) {
            Log::info('OpenAI API key not configured, using fallback suggestions');
            return $this->getFallbackSuggestions($criteria, $pois);
        }

        $prompt = $this->buildPrompt($criteria, $pois);

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'Content-Type' => 'application/json',
            ])->timeout(30)->post("{$this->baseUrl}/chat/completions", [
                'model' => 'gpt-4o-mini',
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Je bent een expert fietsroute planner in België en Nederland. Je geeft specifieke, praktische suggesties voor fietsroutes gebaseerd op gebruikerswensen. Antwoord altijd in het Nederlands.'
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt
                    ]
                ],
                'temperature' => 0.7,
                'max_tokens' => 1500,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $this->parseResponse($data, $criteria);
            }

            Log::error('OpenAI API error', [
                'status' => $response->status(),
                'body' => $response->body()
            ]);

            return $this->getFallbackSuggestions($criteria, $pois);

        } catch (\Exception $e) {
            Log::error('OpenAI service exception', [
                'message' => $e->getMessage(),
                'criteria' => $criteria
            ]);

            return $this->getFallbackSuggestions($criteria, $pois);
        }
    }

    /**
     * Build prompt for OpenAI based on criteria
     */
    protected function buildPrompt(array $criteria, array $pois = []): string
    {
        $location = $criteria['startLocation'] ?? 'onbekende locatie';
        $routeType = $this->getRouteTypeDescription($criteria['routeType'] ?? 'recreatief');
        $distance = $criteria['distance'] ?? null;
        $duration = $criteria['duration'] ?? null;
        $difficulty = $this->getDifficultyDescription($criteria['difficulty'] ?? '');
        $terrain = $criteria['terrain'] ?? [];
        $preferences = $criteria['preferences'] ?? [];
        $isLoop = $criteria['isLoop'] ?? true;

        $prompt = "Ik wil een {$routeType} fietsroute plannen";
        
        if ($isLoop) {
            $prompt .= " (lusroute)";
        } else {
            $endLocation = $criteria['endLocation'] ?? '';
            $prompt .= " van {$location} naar {$endLocation}";
        }

        if ($isLoop && $distance) {
            $prompt .= " van ongeveer {$distance}km";
        }

        if ($duration) {
            $prompt .= ", met een maximale duur van {$duration} minuten";
        }

        if ($difficulty) {
            $prompt .= ". Moeilijkheidsgraad: {$difficulty}";
        }

        if (!empty($terrain)) {
            $terrainStr = implode(', ', array_map(fn($t) => $this->getTerrainDescription($t), $terrain));
            $prompt .= ". Terrein voorkeur: {$terrainStr}";
        }

        if (!empty($preferences['horeca'])) {
            $prompt .= ". Graag met horecagelegenheden onderweg";
        }

        if (!empty($preferences['sights'])) {
            $prompt .= ". Interesse in bezienswaardigheden";
        }

        if (!empty($preferences['rest'])) {
            $prompt .= ". Met rustpunten/bankjes";
        }
        
        // Add POI information if available
        if (!empty($pois)) {
            $poiTypes = array_count_values(array_column($pois, 'type'));
            $poiInfo = [];
            
            if (isset($poiTypes['viewpoint'])) {
                $poiInfo[] = "{$poiTypes['viewpoint']} uitzichtpunt(en)";
            }
            if (isset($poiTypes['nature'])) {
                $poiInfo[] = "natuurgebieden";
            }
            if (isset($poiTypes['water'])) {
                $poiInfo[] = "water";
            }
            if (isset($poiTypes['park'])) {
                $poiInfo[] = "{$poiTypes['park']} park(en)";
            }
            if (isset($poiTypes['horeca'])) {
                $poiInfo[] = "{$poiTypes['horeca']} horecagelegenhe(i)d(en)";
            }
            if (isset($poiTypes['sights'])) {
                $poiInfo[] = "{$poiTypes['sights']} bezienswaardighe(i)d(en)";
            }
            
            if (!empty($poiInfo)) {
                $prompt .= "\n\nLangs de route bevinden zich: " . implode(', ', $poiInfo) . ".";
            }
        }

        $prompt .= "\n\nGeef 3-4 verschillende route variaties met voor elke route:";
        $prompt .= "\n1. Een korte pakkende titel (max 5 woorden)";
        $prompt .= "\n2. Een beschrijving van de route (2-3 zinnen)";
        $prompt .= "\n3. Specifieke highlights (wat maakt deze route uniek?)";
        $prompt .= "\n4. Geschiktheid (voor wie is deze route ideaal?)";
        $prompt .= "\n\nFormaat als JSON array met objecten: [{\"title\": \"...\", \"description\": \"...\", \"highlights\": \"...\", \"suitability\": \"...\"}]";

        return $prompt;
    }

    /**
     * Parse OpenAI response into structured suggestions
     */
    protected function parseResponse(array $response, array $criteria): array
    {
        $content = $response['choices'][0]['message']['content'] ?? '';
        
        // Try to extract JSON from response
        if (preg_match('/\[.*\]/s', $content, $matches)) {
            try {
                $suggestions = json_decode($matches[0], true);
                if (is_array($suggestions) && !empty($suggestions)) {
                    return array_slice($suggestions, 0, 4); // Max 4 suggestions
                }
            } catch (\Exception $e) {
                Log::warning('Failed to parse OpenAI JSON response', ['content' => $content]);
            }
        }

        // Fallback: parse plain text response
        return $this->parsePlainTextResponse($content);
    }

    /**
     * Parse plain text response if JSON parsing fails
     */
    protected function parsePlainTextResponse(string $content): array
    {
        $suggestions = [];
        $routes = preg_split('/(?=\d+\.)/', $content, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($routes as $route) {
            if (preg_match('/titel:?\s*(.+)/i', $route, $titleMatch)) {
                $title = trim($titleMatch[1]);
                preg_match('/beschrijving:?\s*(.+?)(?=highlights|geschiktheid|$)/is', $route, $descMatch);
                $description = trim($descMatch[1] ?? '');

                $suggestions[] = [
                    'title' => $title,
                    'description' => $description ?: 'Een mooie fietsroute door de regio.',
                    'highlights' => '',
                    'suitability' => ''
                ];
            }
        }

        return array_slice($suggestions, 0, 4);
    }

    /**
     * Fallback suggestions when OpenAI fails
     */
    protected function getFallbackSuggestions(array $criteria, array $pois = []): array
    {
        $routeType = $criteria['routeType'] ?? 'recreatief';
        $isLoop = $criteria['isLoop'] ?? true;
        $startLocation = $criteria['startLocation'] ?? 'je startpunt';
        $endLocation = $criteria['endLocation'] ?? '';
        $preference = $criteria['routePreference'] ?? 'balanced';

        $baseTitle = $isLoop ? 'Lusroute' : 'Route';
        $locationText = $isLoop ? "vanuit {$startLocation}" : "van {$startLocation} naar {$endLocation}";
        
        // Build POI highlights
        $poiHighlights = $this->buildPOIHighlights($pois);

        // Generate 3 different suggestions based on route preference
        return match($preference) {
            'fastest' => [
                [
                    'title' => "{$baseTitle} - Snelste route",
                    'description' => "De meest directe en efficiënte route {$locationText}. Optimaal wegdek en minimale stops voor een snelle rit.",
                    'highlights' => 'Directe route, goed wegdek, weinig obstakels' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Perfect voor sportieve fietsers en wie snel ter plaatse wil zijn'
                ],
                [
                    'title' => "{$baseTitle} - Snelle alternatief",
                    'description' => "Een andere snelle route {$locationText} met goede wegen en minimaal oponthoud.",
                    'highlights' => 'Efficiënt, veilige wegen, geen omwegen' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Ideaal voor wie snel wil fietsen zonder obstakels'
                ],
                [
                    'title' => "{$baseTitle} - Express variant",
                    'description' => "De kortste route {$locationText} voor maximale snelheid en efficiëntie.",
                    'highlights' => 'Kortste afstand, beste wegdek, vlot verkeer' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Voor ervaren fietsers die tempo willen maken'
                ],
            ],
            'scenic' => [
                [
                    'title' => "{$baseTitle} - Natuurrijke route",
                    'description' => "Een route {$locationText} door de mooiste natuurgebieden. Veel groen, weinig verkeer en prachtige vergezichten.",
                    'highlights' => 'Natuur, rust, mooie uitzichten, afwisselend landschap' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Ideaal voor natuurliefhebbers en fotografen'
                ],
                [
                    'title' => "{$baseTitle} - Landelijke omgeving",
                    'description' => "Route {$locationText} door rustige plattelandsgebieden met bossen en open velden. Perfect voor een ontspannen tocht.",
                    'highlights' => 'Bossen, velden, stilte, weinig auto\'s' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Voor wie van rust en ruimte houdt'
                ],
                [
                    'title' => "{$baseTitle} - Panoramische variant",
                    'description' => "Mooie route {$locationText} langs water en door groene gebieden met diverse uitzichtpunten.",
                    'highlights' => 'Water, panorama\'s, groen, verrassende vergezichten' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Perfect voor genieten van het landschap'
                ],
            ],
            default => [ // balanced
                [
                    'title' => "{$baseTitle} - Gebalanceerde route",
                    'description' => "Een afwisselnde route {$locationText} met een goede mix van natuur en efficiëntie. Comfortabel wegdek met interessante stops onderweg.",
                    'highlights' => 'Afwisseling, goede balans, interessante punten' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Voor wie zowel van fietsen als van de omgeving wil genieten'
                ],
                [
                    'title' => "{$baseTitle} - Afwisselend parcours",
                    'description' => "Route {$locationText} die natuur combineert met goed berijdbare wegen. Een prettige mix van landelijk en stedelijk.",
                    'highlights' => 'Variatie, comfortabel, ontspannen tempo' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Geschikt voor recreatieve fietsers'
                ],
                [
                    'title' => "{$baseTitle} - Gemengde variant",
                    'description' => "Evenwichtige route {$locationText} met mooie doorkijkjes en efficiënte verbindingen tussen bezienswaardige punten.",
                    'highlights' => 'Harmonie, diverse omgeving, aangenaam' . ($poiHighlights ? ", {$poiHighlights}" : ''),
                    'suitability' => 'Voor iedereen die houdt van een goede fietstocht'
                ],
            ],
        };
    }
    
    /**
     * Build highlights text from POIs
     */
    protected function buildPOIHighlights(array $pois): string
    {
        if (empty($pois)) {
            return '';
        }
        
        $poiTypes = array_count_values(array_column($pois, 'type'));
        $highlights = [];
        
        if (isset($poiTypes['viewpoint']) && $poiTypes['viewpoint'] > 0) {
            $highlights[] = 'uitzichtpunten';
        }
        if (isset($poiTypes['nature']) || isset($poiTypes['park'])) {
            $highlights[] = 'natuurgebieden';
        }
        if (isset($poiTypes['water'])) {
            $highlights[] = 'water';
        }
        if (isset($poiTypes['horeca'])) {
            $highlights[] = 'horeca';
        }
        if (isset($poiTypes['sights'])) {
            $highlights[] = 'bezienswaardigheden';
        }
        
        return implode(', ', $highlights);
    }

    protected function getRouteTypeDescription(string $type): string
    {
        return match($type) {
            'sport' => 'sportieve',
            'mtb' => 'mountainbike (offroad/gravel)',
            'sightseeing' => 'toeristische',
            'familie' => 'familievriendelijke',
            default => 'recreatieve'
        };
    }

    protected function getDifficultyDescription(string $difficulty): string
    {
        return match($difficulty) {
            'easy' => 'makkelijk (vooral vlak)',
            'medium' => 'gemiddeld (lichte hellingen)',
            'hard' => 'zwaar (met behoorlijk wat hoogtemeters)',
            default => 'normale'
        };
    }

    protected function getTerrainDescription(string $terrain): string
    {
        return match($terrain) {
            'natuur' => 'natuur/buitengebied',
            'stad' => 'stedelijk gebied',
            'gemengd' => 'afwisselend natuur en bebouwing',
            default => $terrain
        };
    }
}
