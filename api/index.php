<?php
/**
 * HadirQu — REST API v1 (router)
 *
 * Base URL: /api/v1/
 * Autentikasi : header "Authorization: Bearer <api_token>" (dari POST /auth/login)
 * Terminal    : POST /terminal/presensi (tanpa token — cek HWID)
 *
 * Modul endpoint: api/v1/{auth,groups,admins,members,terminals,attendance,
 *                 card_changes,logs,settings,terminal}.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/wa.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');

$method = $_SERVER['REQUEST_METHOD'];
$uri    = $_SERVER['REQUEST_URI'] ?? '';
$path   = parse_url($uri, PHP_URL_PATH) ?? '';

// Ambil path setelah /api/v1/
$pos   = strpos($path, '/api/v1/');
$route = $pos !== false ? trim(substr($path, $pos + strlen('/api/v1/')), '/') : '';
$segments = $route === '' ? [] : explode('/', $route);
$resource = $segments[0] ?? '';
$sub      = $segments[1] ?? null;

/* ------------------------------------------------------------------ */
/* Helper API                                                          */
/* ------------------------------------------------------------------ */

/**
 * Rate limiting sederhana berbasis file (per kunci, per jendela detik).
 */
function api_rate_limit(string $key, int $max = 120, int $window = 60): void
{
    $file = rtrim(sys_get_temp_dir(), '/') . '/hadirqu_rl_' . md5($key);
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    flock($fp, LOCK_EX);
    $raw  = stream_get_contents($fp);
    $data = json_decode($raw ?: '', true);
    if (!is_array($data) || (time() - (int) ($data['t'] ?? 0)) >= $window) {
        $data = ['t' => time(), 'n' => 0];
    }
    $data['n']++;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    flock($fp, LOCK_UN);
    fclose($fp);

    if ($data['n'] > $max) {
        json_response('RATE_LIMITED', 'Terlalu banyak permintaan. Coba lagi dalam ' . $window . ' detik.', null, 429);
    }
}

/**
 * Autentikasi Bearer — kembalikan user atau hentikan dengan 401.
 */
function api_authenticate(): array
{
    $header = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? ($_SERVER['Authorization'] ?? '');

    if (!preg_match('/^Bearer\s+(\S+)$/i', trim((string) $header), $m)) {
        json_response('UNAUTHORIZED', 'Header "Authorization: Bearer <token>" wajib disertakan.', null, 401);
    }
    $user = db_one('SELECT * FROM users WHERE api_token = :t', ['t' => $m[1]]);
    if (!$user || !(int) $user['is_active']) {
        json_response('UNAUTHORIZED', 'Token tidak valid atau kedaluwarsa. Login ulang untuk mendapatkan token baru.', null, 401);
    }
    api_rate_limit('token:' . $user['id'], 240, 60);
    return $user;
}

/**
 * Pastikan method sesuai, selain itu balas 405.
 */
function api_require_method(string $method, array $allowed): void
{
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        json_response('METHOD_NOT_ALLOWED', 'Method ' . $method . ' tidak didukung untuk endpoint ini.', null, 405);
    }
}

/* ------------------------------------------------------------------ */
/* Preflight CORS (Android WebView / native)                           */
/* ------------------------------------------------------------------ */
if ($method === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    http_response_code(204);
    exit;
}

/* ------------------------------------------------------------------ */
/* Endpoint publik                                                     */
/* ------------------------------------------------------------------ */
if ($route === '' || $route === 'ping') {
    api_require_method($method, ['GET']);
    json_response('OK', 'HadirQu API v1 aktif.', [
        'app'     => APP_NAME,
        'version' => APP_VERSION,
        'docs'    => 'Lihat README.md §9 — REST API',
    ]);
}

// Tap presensi terminal (HWID + RFID — tanpa token user)
if ($route === 'terminal/presensi') {
    api_require_method($method, ['POST']);
    require __DIR__ . '/v1/terminal.php';
    api_terminal_presensi();
}

// Login publik
if ($route === 'auth/login') {
    api_require_method($method, ['POST']);
    require __DIR__ . '/v1/auth.php';
    api_auth_login();
}

/* ------------------------------------------------------------------ */
/* Endpoint terautentikasi (Bearer token)                              */
/* ------------------------------------------------------------------ */
$knownResources = ['auth', 'groups', 'admins', 'members', 'terminals', 'attendance', 'card-changes', 'logs', 'settings'];
if (!in_array($resource, $knownResources, true)) {
    json_response('NOT_FOUND', 'Endpoint tidak ditemukan.', null, 404);
}

$user = api_authenticate();
$id   = ($sub !== null && ctype_digit($sub)) ? (int) $sub : null;

require __DIR__ . '/v1/auth.php';
require __DIR__ . '/v1/groups.php';
require __DIR__ . '/v1/admins.php';
require __DIR__ . '/v1/members.php';
require __DIR__ . '/v1/terminals.php';
require __DIR__ . '/v1/attendance.php';
require __DIR__ . '/v1/card_changes.php';
require __DIR__ . '/v1/logs.php';
require __DIR__ . '/v1/settings.php';

switch ($resource) {
    case 'auth':
        if ($sub === 'logout') {
            api_require_method($method, ['POST']);
            api_auth_logout($user);
        }
        if ($sub === 'profile') {
            api_require_method($method, ['GET']);
            api_auth_profile($user);
        }
        json_response('NOT_FOUND', 'Endpoint auth tidak ditemukan.', null, 404);

    case 'groups':
        if ($id === null) {
            if ($method === 'GET')  { api_groups_list($user); }
            if ($method === 'POST') { api_groups_create($user); }
        } else {
            if ($method === 'GET')    { api_groups_get($user, $id); }
            if ($method === 'PUT')    { api_groups_update($user, $id); }
            if ($method === 'DELETE') { api_groups_delete($user, $id); }
        }
        api_require_method($method, ['GET', 'POST', 'PUT', 'DELETE']);
        break;

    case 'admins':
        if ($id === null) {
            if ($method === 'GET')  { api_admins_list($user); }
            if ($method === 'POST') { api_admins_create($user); }
        } else {
            if ($method === 'GET')    { api_admins_get($user, $id); }
            if ($method === 'PUT')    { api_admins_update($user, $id); }
            if ($method === 'DELETE') { api_admins_delete($user, $id); }
        }
        api_require_method($method, ['GET', 'POST', 'PUT', 'DELETE']);
        break;

    case 'members':
        if ($id === null) {
            if ($method === 'GET')  { api_members_list($user); }
            if ($method === 'POST') { api_members_create($user); }
        } else {
            if ($method === 'GET')    { api_members_get($user, $id); }
            if ($method === 'PUT')    { api_members_update($user, $id); }
            if ($method === 'DELETE') { api_members_delete($user, $id); }
        }
        api_require_method($method, ['GET', 'POST', 'PUT', 'DELETE']);
        break;

    case 'terminals':
        if ($id === null) {
            if ($method === 'GET')  { api_terminals_list($user); }
            if ($method === 'POST') { api_terminals_create($user); }
        } else {
            if ($method === 'GET')    { api_terminals_get($user, $id); }
            if ($method === 'PUT')    { api_terminals_update($user, $id); }
            if ($method === 'DELETE') { api_terminals_delete($user, $id); }
        }
        api_require_method($method, ['GET', 'POST', 'PUT', 'DELETE']);
        break;

    case 'attendance':
        if ($sub === 'rekap') {
            api_require_method($method, ['GET']);
            api_attendance_rekap($user);
        }
        if ($id === null) {
            api_require_method($method, ['GET']);
            api_attendance_list($user);
        }
        json_response('NOT_FOUND', 'Endpoint kehadiran tidak ditemukan.', null, 404);

    case 'card-changes':
        if ($id === null) {
            if ($method === 'GET')  { api_card_changes_list($user); }
            if ($method === 'POST') { api_card_changes_create($user); }
        }
        api_require_method($method, ['GET', 'POST']);
        break;

    case 'logs':
        api_require_method($method, ['GET']);
        api_logs_list($user);
        break;

    case 'settings':
        if ($sub === 'wa') {
            if ($method === 'GET') { api_settings_wa_get($user); }
            if ($method === 'PUT') { api_settings_wa_put($user); }
            api_require_method($method, ['GET', 'PUT']);
        }
        json_response('NOT_FOUND', 'Endpoint pengaturan tidak ditemukan.', null, 404);
}

json_response('NOT_FOUND', 'Endpoint tidak ditemukan.', null, 404);
