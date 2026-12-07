<?php
/**
 * HadirQu — Router untuk PHP built-in server (mode demo / pengembangan lokal).
 *
 * Jalankan dari root proyek:
 *   HADIRQU_DB_DRIVER=sqlite php -S 0.0.0.0:8080 dev-router.php
 *   (atau tanpa env untuk memakai MySQL produksi)
 *
 * Pada Apache/XAMPP file ini TIDAK diperlukan — routing API cukup
 * memakai api/.htaccess.
 */

$uri  = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$file = __DIR__ . $uri;

// File / script yang benar-benar ada -> serahkan ke built-in server
if ($uri !== '/' && is_file($file)) {
    return false;
}

// Endpoint API v1 -> router api/index.php
if (preg_match('#^/api(/|$)#', $uri)) {
    require __DIR__ . '/api/index.php';
    return true;
}

// Root aplikasi
if ($uri === '/' || $uri === '') {
    require __DIR__ . '/index.php';
    return true;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "404 Not Found — HadirQu\n";
return true;
