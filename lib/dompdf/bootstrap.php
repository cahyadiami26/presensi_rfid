<?php
/**
 * HadirQu — Autoloader Manual domPDF (Tanpa Composer)
 * ---------------------------------------------------------------
 * Me-register autoloader PSR-4 untuk:
 *   Dompdf\       -> lib/dompdf/dompdf/src/
 *   FontLib\      -> lib/dompdf/php-font-lib/src/FontLib/
 *   Svg\          -> lib/dompdf/php-svg-lib/src/Svg/
 *   Masterminds\  -> lib/dompdf/html5/src/
 * plus classmap manual untuk Cpdf (lib/dompdf/dompdf/lib/Cpdf.php).
 *
 * Struktur yang dibutuhkan (lihat README.md §5):
 *   lib/dompdf/
 *   ├── bootstrap.php       (file ini)
 *   ├── dompdf/             https://github.com/dompdf/dompdf        (v2.0.8)
 *   ├── php-font-lib/       https://github.com/dompdf/php-font-lib  (0.5.6)
 *   ├── php-svg-lib/        https://github.com/dompdf/php-svg-lib   (0.5.4)
 *   └── html5/              https://github.com/Masterminds/html5-php (2.9.0)
 */

if (!defined('HADIRQU')) {
    // Diizinkan dipakai mandiri (mis. untuk pengujian CLI).
    define('HADIRQU', true);
}

spl_autoload_register(function ($class) {
    static $map = [
        'Dompdf\\'      => __DIR__ . '/dompdf/src/',
        'FontLib\\'     => __DIR__ . '/php-font-lib/src/FontLib/',
        'Svg\\'         => __DIR__ . '/php-svg-lib/src/Svg/',
        'Masterminds\\' => __DIR__ . '/html5/src/',
    ];

    foreach ($map as $prefix => $dir) {
        $len = strlen($prefix);
        if (strncmp($class, $prefix, $len) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, $len)) . '.php';
            if (is_file($file)) {
                require $file;
                return;
            }
            break; // prefix cocok tetapi bukan file PSR-4 — lanjut cek classmap
        }
    }

    // Classmap manual (dompdf/lib)
    if ($class === 'Cpdf' || $class === 'Dompdf\\Cpdf') {
        require __DIR__ . '/dompdf/lib/Cpdf.php';
    }
});

/**
 * Cek ketersediaan domPDF — kembalikan pesan galat ramah bila belum terpasang.
 */
function dompdf_ready(): ?string
{
    $required = [
        __DIR__ . '/dompdf/src/Dompdf.php',
        __DIR__ . '/php-font-lib/src/FontLib/Font.php',
        __DIR__ . '/php-svg-lib/src/Svg/Document.php',
        __DIR__ . '/html5/src/HTML5.php',
    ];
    foreach ($required as $file) {
        if (!is_file($file)) {
            return 'domPDF belum terpasang lengkap. Lihat README.md §5 — Instalasi domPDF. File hilang: '
                . str_replace(__DIR__, 'lib/dompdf', $file);
        }
    }
    return null;
}
