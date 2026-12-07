<?php
/**
 * HadirQu — Koneksi Database (PDO)
 * Mendukung MySQL/MariaDB (produksi) dan SQLite (mode demo portabel).
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

/**
 * Ambil instance PDO (singleton).
 *
 * @return PDO
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $driver = DB_DRIVER;

    if ($driver === 'sqlite') {
        // Normalisasi path (beberapa runtime bermasalah dengan segmen "..")
        $dbPath = DB_SQLITE_PATH;
        $dbDir  = dirname($dbPath);
        if (is_dir($dbDir)) {
            $dbPath = rtrim(str_replace('\\', '/', realpath($dbDir) ?: $dbDir), '/')
                . '/' . basename($dbPath);
        }

        $isNew = !is_file($dbPath);
        try {
            $pdo = new PDO('sqlite:' . $dbPath);
        } catch (PDOException $e) {
            hadirqu_db_error('Tidak dapat membuat database SQLite demo.');
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = MEMORY');

        // Self-heal: impor data awal bila DB baru ATAU rusak/kosong
        // (mis. file 0 byte akibat instalasi yang terputus di tengah jalan).
        $perluImpor = $isNew;
        if (!$perluImpor) {
            try {
                $adaTabel = (int) $pdo->query(
                    "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'users'"
                )->fetchColumn();
                $jmlUser = $adaTabel > 0 ? (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() : 0;
                $perluImpor = ($adaTabel === 0 || $jmlUser === 0);
            } catch (Throwable $e) {
                $perluImpor = true;
            }
        }

        if ($perluImpor) {
            $schemaFile = __DIR__ . '/../database/hadirqu.sqlite.sql';
            $sql = is_file($schemaFile) ? file_get_contents($schemaFile) : false;
            if ($sql === false || trim((string) $sql) === '') {
                hadirqu_db_error(
                    'File skema SQLite tidak ditemukan atau kosong: database/hadirqu.sqlite.sql. '
                    . 'Pastikan folder database/ lengkap.'
                );
            }
            try {
                $pdo->exec($sql);
                $jmlUser = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                if ($jmlUser === 0) {
                    hadirqu_db_error(
                        'Impor data awal SQLite tidak menghasilkan akun demo. '
                        . 'Periksa isi database/hadirqu.sqlite.sql.'
                    );
                }
            } catch (Throwable $e) {
                hadirqu_db_error('Gagal menginisialisasi database SQLite demo: ' . $e->getMessage());
            }
        }
    } else {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS);
        } catch (PDOException $e) {
            hadirqu_db_error(
                'Koneksi ke MySQL gagal. Pastikan layanan MySQL berjalan dan konfigurasi di '
                . 'config/database.php sudah benar (host: ' . DB_HOST . ', database: ' . DB_NAME . ').'
            );
        }
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if ($driver !== 'sqlite') {
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    return $pdo;
}

/**
 * Tampilkan galat koneksi database yang ramah.
 */
function hadirqu_db_error(string $message): void
{
    http_response_code(500);
    if (PHP_SAPI === 'cli') {
        exit('[HadirQu] ' . $message . "\n");
    }
    $msg = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
        . '<title>Kesalahan Database — ' . htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f5f6fa;'
        . 'display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}'
        . '.box{background:#fff;border-radius:14px;box-shadow:0 12px 40px rgba(27,37,89,.12);'
        . 'padding:40px;max-width:480px;text-align:center}h1{font-size:20px;color:#1b2559;margin:0 0 8px}'
        . 'p{color:#6b7194;line-height:1.6;font-size:14px}code{background:#f0eaff;color:#6f42c1;'
        . 'padding:2px 8px;border-radius:6px;font-size:13px}</style></head><body>'
        . '<div class="box"><h1>&#9888;&#65039; Kesalahan Database</h1><p>' . $msg . '</p>'
        . '<p>Panduan instalasi lengkap ada di <code>README.md</code>.</p></div></body></html>';
    exit;
}
