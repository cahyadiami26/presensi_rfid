<?php
/**
 * HadirQu — REST API v1 (router)
 *
 * Base URL: /api/v1/
 * Endpoint lengkap diimplementasikan pada Batch 5 (presensi terminal)
 * dan Batch 6 (API Android + WhatsApp).
 *
 * Modul: api/v1/auth.php, groups.php, admins.php, members.php,
 *        terminals.php, attendance.php, card_changes.php, logs.php,
 *        terminal.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'];
$uri    = $_SERVER['REQUEST_URI'] ?? '';
$path   = parse_url($uri, PHP_URL_PATH) ?? '';

// Ambil path setelah /api/v1/
$pos = strpos($path, '/api/v1/');
$route = $pos !== false ? trim(substr($path, $pos + strlen('/api/v1/')), '/') : '';

// Preflight CORS sederhana (untuk aplikasi Android WebView / native)
if ($method === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    http_response_code(204);
    exit;
}

/* ------------------------------------------------------------------ */
/* Endpoint khusus terminal presensi (tanpa token user — cek HWID)     */
/* ------------------------------------------------------------------ */
if ($route === 'terminal/presensi' && $method === 'POST') {
    // Diimplementasikan pada Batch 5 — mesin presensi.
    json_response(
        'NOT_IMPLEMENTED',
        'Endpoint presensi terminal akan aktif pada Batch 5.',
        null,
        501
    );
}

/* ------------------------------------------------------------------ */
/* Routing utama (Batch 6)                                             */
/* ------------------------------------------------------------------ */
$knownRoutes = [
    'auth/login', 'auth/logout', 'auth/profile',
    'groups', 'admins', 'members', 'terminals',
    'attendance', 'attendance/rekap',
    'card-changes', 'logs',
];

if ($route === '' || $route === 'ping') {
    json_response('OK', 'HadirQu API v1 aktif.', [
        'app'     => APP_NAME,
        'version' => APP_VERSION,
        'docs'    => 'Lihat README.md §9 — REST API',
    ]);
}

if (in_array(explode('/', $route)[0], ['auth', 'groups', 'admins', 'members', 'terminals', 'attendance', 'card-changes', 'logs'], true)) {
    json_response(
        'NOT_IMPLEMENTED',
        'Endpoint API ini akan aktif pada Batch 6 (REST API Android).',
        null,
        501
    );
}

json_response('NOT_FOUND', 'Endpoint tidak ditemukan.', null, 404);
