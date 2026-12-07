# domPDF — Terpasang (Instalasi Manual Tanpa Composer)

Library domPDF **sudah terpasang penuh** di folder ini dan siap dipakai
oleh modul cetak laporan (`includes/laporan.php`). Struktur:

```
lib/dompdf/
├── bootstrap.php          # Autoloader manual PSR-4 + cek dompdf_ready()
├── dompdf/                # dompdf/dompdf v2.0.8
├── php-font-lib/          # phenx/php-font-lib v0.5.6
├── php-svg-lib/           # phenx/php-svg-lib v0.5.4
└── html5/                 # Masterminds/html5-php v2.9.0
```

## Catatan versi

- domPDF v2.x **tidak memerlukan** `sabberworm/php-css-parser` — parser CSS
  sudah ada di dalam `dompdf/src/`.
- php-svg-lib harus **0.5.x** (`>=0.5.2 <1.0.0` sesuai composer.json dompdf
  2.0.8) — jangan memakai 0.3.x.
- Dependensi dompdf 2.0.8: PHP ≥ 7.1, ekstensi `dom`, `mbstring`,
  `masterminds/html5 ^2.0`, `phenx/php-font-lib`, `phenx/php-svg-lib`.

## Cara pakai

```php
require_once __DIR__ . '/../lib/dompdf/bootstrap.php';
if (($err = dompdf_ready()) !== null) { /* tampilkan $err */ }
$dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('a4', 'landscape');
$dompdf->render();
echo $dompdf->output();
```

`bootstrap.php` mendaftarkan PSR-4: `Dompdf\` → `dompdf/src`,
`FontLib\` → `php-font-lib/src/FontLib`, `Svg\` → `php-svg-lib/src/Svg`,
`Masterminds\` → `html5/src`, plus classmap `Dompdf\Cpdf` → `dompdf/lib/Cpdf.php`.
Fungsi `dompdf_ready(): ?string` mengembalikan `null` bila siap, atau teks
kesalahan bila ada komponen yang hilang.

Langkah instalasi ulang/upgrade ada di **README.md §5 — Instalasi domPDF**.
