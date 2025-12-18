<?php

class Maps {
    // User-Agent untuk OSM (WAJIB tapi GRATIS)
    private static $osmUserAgent = 'SistemKeamananKampus/1.0 (if24.maylani@mhs.ubpkarawang.ac.id)';
    
    public static function geocode($address) {
        if (empty($address)) {
            return self::getDefaultCoords();
        }
        
        // Cache key
        $cacheKey = 'geocode_' . md5($address);
        
        // Check cache first
        $cached = self::getFromCache($cacheKey);
        if ($cached !== false) {
            return $cached;
        }
        
        // Call OpenStreetMap Nominatim API (GRATIS)
        $url = "https://nominatim.openstreetmap.org/search";
        $params = [
            'q' => $address,
            'format' => 'json',
            'limit' => 1,
            'addressdetails' => 1,
            'countrycodes' => 'id', // Prioritize Indonesia
            'accept-language' => 'id'
        ];
        
        try {
            // Build URL dengan query string
            $queryString = http_build_query($params);
            $fullUrl = $url . '?' . $queryString;
            
            // Setup context dengan User-Agent (WAJIB untuk OSM)
            $context = stream_context_create([
                'http' => [
                    'header' => "User-Agent: " . self::$osmUserAgent . "\r\n"
                ]
            ]);
            
            $response = file_get_contents($fullUrl, false, $context);
            $data = json_decode($response, true);
            
            if (!empty($data) && isset($data[0]['lat'])) {
                $result = [
                    'lat' => (float)$data[0]['lat'],
                    'lng' => (float)$data[0]['lon'],
                    'formatted_address' => $data[0]['display_name'],
                    'place_id' => $data[0]['place_id'],
                    'cached' => false,
                    'source' => 'openstreetmap'
                ];
                
                // Save to cache
                self::saveToCache($cacheKey, $result);
                
                return $result;
            } else {
                error_log("OSM Geocoding failed - No results for: " . $address);
            }
        } catch (Exception $e) {
            error_log("OSM Geocoding error: " . $e->getMessage());
        }
        
        // Fallback to default coordinates
        return self::getDefaultCoords();
    }
    
    public static function reverseGeocode($lat, $lng) {
        $cacheKey = 'reverse_' . md5("{$lat},{$lng}");
        
        // Check cache
        $cached = self::getFromCache($cacheKey);
        if ($cached !== false) {
            return $cached;
        }
        
        // OpenStreetMap Nominatim Reverse Geocoding (GRATIS)
        $url = "https://nominatim.openstreetmap.org/reverse";
        $params = [
            'lat' => $lat,
            'lon' => $lng,
            'format' => 'json',
            'addressdetails' => 1,
            'zoom' => 18,
            'accept-language' => 'id'
        ];
        
        try {
            $queryString = http_build_query($params);
            $fullUrl = $url . '?' . $queryString;
            
            $context = stream_context_create([
                'http' => [
                    'header' => "User-Agent: " . self::$osmUserAgent . "\r\n"
                ]
            ]);
            
            $response = file_get_contents($fullUrl, false, $context);
            $data = json_decode($response, true);
            
            if ($data && isset($data['display_name'])) {
                $result = [
                    'address' => $data['display_name'],
                    'components' => $data['address'] ?? [],
                    'cached' => false,
                    'source' => 'openstreetmap'
                ];
                
                self::saveToCache($cacheKey, $result);
                return $result;
            }
        } catch (Exception $e) {
            error_log("OSM Reverse geocoding error: " . $e->getMessage());
        }
        
        return null;
    }
    
    // Generate Leaflet map HTML (GRATIS alternative to Google Static Map)
    public static function getLeafletMap($lat, $lng, $options = []) {
        $defaults = [
            'width' => '100%',
            'height' => '300px',
            'zoom' => 15,
            'marker' => true,
            'marker_popup' => 'Lokasi',
            'show_campus' => true,
            'tile_layer' => 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
            'attribution' => '© OpenStreetMap contributors'
        ];
        
        $options = array_merge($defaults, $options);
        
        $mapId = 'map_' . uniqid();
        
        $html = '<div id="' . $mapId . '" style="width: ' . $options['width'] . '; height: ' . $options['height'] . '; border-radius: 5px;"></div>';
        $html .= '<script>';
        $html .= 'document.addEventListener("DOMContentLoaded", function() {';
        $html .= '    var map = L.map("' . $mapId . '").setView([' . $lat . ', ' . $lng . '], ' . $options['zoom'] . ');';
        $html .= '    L.tileLayer("' . $options['tile_layer'] . '", {';
        $html .= '        attribution: \'' . $options['attribution'] . '\'';
        $html .= '    }).addTo(map);';
        
        if ($options['marker']) {
            $html .= '    var marker = L.marker([' . $lat . ', ' . $lng . ']).addTo(map);';
            $html .= '    marker.bindPopup("' . addslashes($options['marker_popup']) . '").openPopup();';
        }
        
        if ($options['show_campus']) {
            $html .= '    var campusMarker = L.marker([' . CAMPUS_LAT . ', ' . CAMPUS_LNG . ']).addTo(map);';
            $html .= '    campusMarker.bindPopup("<strong>Pusat Kampus</strong>");';
        }
        
        $html .= '});';
        $html .= '</script>';
        
        return $html;
    }
    
    // Generate static map URL using OSM static map service (GRATIS but limited)
    public static function getStaticMapUrl($lat, $lng, $options = []) {
        $defaults = [
            'width' => 400,
            'height' => 300,
            'zoom' => 15,
            'marker' => true
        ];
        
        $options = array_merge($defaults, $options);
        
        // OpenStreetMap static map (basic, no markers)
        $baseUrl = "https://staticmap.openstreetmap.de/staticmap.php";
        
        $params = [
            'center' => $lat . ',' . $lng,
            'zoom' => $options['zoom'],
            'size' => $options['width'] . 'x' . $options['height'],
            'maptype' => 'mapnik'
        ];
        
        if ($options['marker']) {
            // OSM static map doesn't support markers in URL, but we can add them as overlay
            // This is a simple marker in center
            $params['markers'] = $lat . ',' . $lng . ',red';
        }
        
        return $baseUrl . '?' . http_build_query($params);
    }
    
    // cek lokasi di dalam kampus atau tidak
    public static function isInsideCampus($lat, $lng) {
        if (!$lat || !$lng) return false;
        
        // Simple distance calculation (Haversine formula)
        $earthRadius = 6371; // km
        $dLat = deg2rad($lat - CAMPUS_LAT);
        $dLng = deg2rad($lng - CAMPUS_LNG);
        
        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad(CAMPUS_LAT)) * cos(deg2rad($lat)) *
             sin($dLng/2) * sin($dLng/2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $distance = $earthRadius * $c;
        
        return $distance <= 2.5; 
    }
    
    // hitung jarak dari kampus
    public static function getDistanceFromCampus($lat, $lng) {
        if (!$lat || !$lng) return null;
        
        $earthRadius = 6371000; // meters
        $dLat = deg2rad($lat - CAMPUS_LAT);
        $dLng = deg2rad($lng - CAMPUS_LNG);
        
        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad(CAMPUS_LAT)) * cos(deg2rad($lat)) *
             sin($dLng/2) * sin($dLng/2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        
        return $earthRadius * $c; 
    }
    
    // Get distance between two points in meters
    public static function getDistance($lat1, $lng1, $lat2, $lng2) {
        $earthRadius = 6371000; // meters
        
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        
        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng/2) * sin($dLng/2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        
        return $earthRadius * $c;
    }
    
    // campus bounds
    public static function getCampusBounds($padding = 0.01) {
        return [
            'north' => CAMPUS_LAT + $padding,
            'south' => CAMPUS_LAT - $padding,
            'east' => CAMPUS_LNG + $padding,
            'west' => CAMPUS_LNG - $padding
        ];
    }
    
    // Cache functions
    private static function getFromCache($key) {
        if (!CACHE_ENABLED) {
            return false;
        }
        
        $cacheFile = self::getCacheFilePath($key);
        
        if (file_exists($cacheFile) && 
            time() - filemtime($cacheFile) < CACHE_TTL) {
            $data = file_get_contents($cacheFile);
            $result = json_decode($data, true);
            if ($result) {
                $result['cached'] = true;
                return $result;
            }
        }
        
        return false;
    }
    
    private static function saveToCache($key, $data) {
        if (!CACHE_ENABLED) {
            return;
        }
        
        $cacheFile = self::getCacheFilePath($key);
        $cacheDir = dirname($cacheFile);
        
        // Create cache directory if not exists
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }
        
        file_put_contents($cacheFile, json_encode($data));
    }
    
    private static function getCacheFilePath($key) {
        $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : dirname(__DIR__) . '/cache';
        return $cacheDir . '/' . $key . '.json';
    }
    
    // hapus cache lama
    public static function clearOldCache($olderThan = 604800) { 
        if (!CACHE_ENABLED) {
            return;
        }
        
        $cacheDir = self::getCacheFilePath('');
        if (!is_dir($cacheDir)) {
            return;
        }
        
        $files = glob($cacheDir . '/*.json');
        $now = time();
        $deleted = 0;
        
        foreach ($files as $file) {
            if ($now - filemtime($file) > $olderThan) {
                unlink($file);
                $deleted++;
            }
        }
        
        return $deleted;
    }
    
    // koordinat default kampus
    private static function getDefaultCoords() {
        return [
            'lat' => CAMPUS_LAT,
            'lng' => CAMPUS_LNG,
            'formatted_address' => 'Kampus Universitas Indonesia, Depok',
            'place_id' => null,
            'cached' => false,
            'is_default' => true,
            'source' => 'default'
        ];
    }
    
    // validasi koordinat
    public static function isValidCoordinates($lat, $lng) {
        return is_numeric($lat) && is_numeric($lng) &&
               $lat >= -90 && $lat <= 90 &&
               $lng >= -180 && $lng <= 180;
    }
    
    // Get nearby locations within radius (in meters)
    public static function getNearbyLocations($lat, $lng, $radius = 1000, $limit = 10) {
        // This is a simplified version using bounding box
        // For more accurate results, you'd need a spatial database
        
        $earthRadius = 6371000; // meters
        
        // Calculate bounding box
        $deltaLat = $radius / $earthRadius * (180 / pi());
        $deltaLng = $radius / ($earthRadius * cos(deg2rad($lat))) * (180 / pi());
        
        $bounds = [
            'min_lat' => $lat - $deltaLat,
            'max_lat' => $lat + $deltaLat,
            'min_lng' => $lng - $deltaLng,
            'max_lng' => $lng + $deltaLng
        ];
        
        return $bounds;
    }
    
    // Format distance for display
    public static function formatDistance($meters) {
        if ($meters < 1000) {
            return round($meters) . ' m';
        } else {
            return round($meters / 1000, 2) . ' km';
        }
    }
    
    // Check if coordinates are near campus
    public static function isNearCampus($lat, $lng, $maxDistance = 5000) {
        $distance = self::getDistanceFromCampus($lat, $lng);
        return $distance !== null && $distance <= $maxDistance;
    }
    
    // Get direction URL (OpenStreetMap)
    public static function getDirectionsUrl($fromLat, $fromLng, $toLat, $toLng) {
        return "https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=" .
               "{$fromLat},{$fromLng};{$toLat},{$toLng}";
    }
    
    // Get OpenStreetMap view URL
    public static function getOsmViewUrl($lat, $lng, $zoom = 17) {
        return "https://www.openstreetmap.org/#map={$zoom}/{$lat}/{$lng}";
    }
}
?>