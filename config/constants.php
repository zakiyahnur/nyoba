<?php
// Load Composer
require_once dirname(__DIR__) . '/vendor/autoload.php';

$envPath = dirname(__DIR__) . '/.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            putenv(trim($key) . '=' . trim($value));
        }
    }
}

// Session
session_start();

// Database
define('DB_HOST', 'localhost');
define('DB_NAME', 'keamanan');
define('DB_USER', 'root');
define('DB_PASS', '');

// Site
define('SITE_NAME', 'Sistem Keamanan Kampus');

// Status
define('STATUS_PENDING', 'pending');
define('STATUS_PROCESSED', 'processed');
define('STATUS_RESOLVED', 'resolved');

// Roles
define('ROLE_ADMIN', 'admin');
define('ROLE_MAHASISWA', 'mahasiswa');

// Google Maps
define('GOOGLE_MAPS_API_KEY', getenv('GOOGLE_MAPS_API_KEY') ?: '');

// Email (ubah ini sesuai kebutuhan)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'xmylni56@gmail.com');
define('SMTP_PASSWORD', 'kvam dpjz wsqj pqne'); // App password
define('SMTP_FROM_EMAIL', 'xmylni56@gmail.com');
define('SMTP_FROM_NAME', 'Sistem Informasi Keamanan Kampus');
define('ADMIN_EMAIL', 'if24.maylani@mhs.ubpkarawang.ac.id');
define('EMAIL_ENABLED', true);
define('EMAIL_TEST_MODE', false);
define('EMAIL_ADMIN_ALERT', 'if24.maylani@mhs.ubpkarawang.ac.id');


// Cache untuk google maps
define('CACHE_ENABLED', false);  // Nonaktifkan cache untuk sekarang
define('CACHE_TTL', 86400);      // 24 jam
define('CACHE_DIR', dirname(__DIR__) . '/cache');

// Campus Coordinates
define('CAMPUS_LAT', (float)(getenv('CAMPUS_LAT') ?: -6.360));
define('CAMPUS_LNG', (float)(getenv('CAMPUS_LNG') ?: 106.830));

// Set timezone
date_default_timezone_set('Asia/Jakarta');
?>
