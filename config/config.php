<?php
/**
 * HadirQu — Konfigurasi Aplikasi
 * Sistem Presensi RFID Multi-Group
 */

if (!defined('HADIRQU')) {
    define('HADIRQU', true);
}

/* ------------------------------------------------------------------ */
/* Identitas aplikasi                                                  */
/* ------------------------------------------------------------------ */
define('APP_NAME', 'HadirQu');
define('APP_VERSION', '1.0.0');
define('APP_DESC', 'Sistem Presensi RFID Multi-Group');

/* ------------------------------------------------------------------ */
/* Zona waktu pencatatan (default WIB)                                 */
/* ------------------------------------------------------------------ */
date_default_timezone_set(getenv('HADIRQU_TIMEZONE') ?: 'Asia/Jakarta');
define('APP_TIMEZONE', date_default_timezone_get());

/* ------------------------------------------------------------------ */
/* URL dasar aplikasi — auto-detect, atau override manual:             */
/*   define('BASE_URL', '/presensi_rfid/');                            */
/* ------------------------------------------------------------------ */
if (!defined('BASE_URL')) {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(__DIR__ . '/..');
    $base = '/';
    if ($docRoot !== false && $appRoot !== false) {
        $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
        $appRoot = str_replace('\\', '/', $appRoot);
        if ($appRoot !== $docRoot && strpos($appRoot, $docRoot) === 0) {
            $base = substr($appRoot, strlen($docRoot));
        }
    }
    define('BASE_URL', rtrim($base, '/') . '/');
}

/* ------------------------------------------------------------------ */
/* Database                                                            */
/*   DB_DRIVER = 'mysql'  -> MySQL/MariaDB (produksi / XAMPP)          */
/*   DB_DRIVER = 'sqlite' -> SQLite (mode demo portabel)               */
/* Bisa di-override lewat env: HADIRQU_DB_DRIVER=mysql|sqlite          */
/* ------------------------------------------------------------------ */
define('DB_DRIVER', getenv('HADIRQU_DB_DRIVER') ?: 'mysql');

/* MySQL / MariaDB */
define('DB_HOST', getenv('HADIRQU_DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('HADIRQU_DB_PORT') ?: '3306');
define('DB_NAME', getenv('HADIRQU_DB_NAME') ?: 'hadirqu');
define('DB_USER', getenv('HADIRQU_DB_USER') ?: 'root');
define('DB_PASS', getenv('HADIRQU_DB_PASS') !== false ? getenv('HADIRQU_DB_PASS') : '');

/* SQLite (mode demo) */
define('DB_SQLITE_PATH', __DIR__ . '/../database/hadirqu.sqlite');

/* ------------------------------------------------------------------ */
/* Folder unggahan (logo group, foto anggota)                          */
/* ------------------------------------------------------------------ */
define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('UPLOAD_URL', BASE_URL . 'uploads/');

/* Batas ukuran unggah (bytes) — 2 MB */
define('UPLOAD_MAX_SIZE', 2 * 1024 * 1024);

/* ------------------------------------------------------------------ */
/* Keamanan sesi                                                       */
/* ------------------------------------------------------------------ */
define('SESSION_NAME', 'HADIRQU_SID');

/* Format tampilan */
define('DATE_FORMAT', 'd/m/Y');
define('DATETIME_FORMAT', 'd/m/Y H:i');

/* ------------------------------------------------------------------ */
/* Notifikasi WhatsApp (Fonnte)                                        */
/* Endpoint pengiriman — override untuk pengujian lokal:               */
/*   HADIRQU_WA_ENDPOINT=http://localhost:8080/dev-mock-wa.php         */
/* ------------------------------------------------------------------ */
define('WA_ENDPOINT', getenv('HADIRQU_WA_ENDPOINT') ?: 'https://api.fonnte.com/send');
