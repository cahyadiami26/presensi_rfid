<?php
/**
 * HadirQu — Fungsi bantuan (helpers)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

/* ================================================================== */
/* Output & Redirect                                                   */
/* ================================================================== */

/**
 * Escape output HTML (anti-XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect ke halaman dalam aplikasi (path relatif dari BASE_URL)
 * atau URL penuh yang diawali http(s).
 */
function redirect(string $path): void
{
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
        $url = $path;
    } else {
        $url = BASE_URL . ltrim($path, '/');
    }
    http_response_code(302);
    header('Location: ' . $url);
    exit;
}

/* ================================================================== */
/* Flash Message                                                       */
/* ================================================================== */

/**
 * Simpan pesan flash: flash('success'|'error'|'info'|'warning', 'pesan').
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Ambil & bersihkan pesan flash.
 *
 * @return array<int, array{type:string, message:string}>
 */
function flash_pull(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/**
 * Render komponen alert untuk flash message.
 */
function flash_render(): string
{
    $out = '';
    foreach (flash_pull() as $f) {
        $icon = [
            'success' => 'check-circle',
            'error'   => 'alert-triangle',
            'warning' => 'alert-triangle',
            'info'    => 'info',
        ][$f['type']] ?? 'info';
        $out .= '<div class="alert alert-' . e($f['type']) . ' alert-dismissible">'
            . '<span class="alert-icon">' . icon($icon) . '</span>'
            . '<span>' . e($f['message']) . '</span>'
            . '<button type="button" class="alert-close" data-dismiss-alert aria-label="Tutup">&times;</button>'
            . '</div>';
    }
    return $out;
}

/* ================================================================== */
/* CSRF Protection                                                     */
/* ================================================================== */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/* ================================================================== */
/* Format Tampilan (Indonesia)                                         */
/* ================================================================== */

const HARI_INDO = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const BULAN_INDO = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

/**
 * Tanggal panjang: Senin, 07 Desember 2026
 */
function tanggal_panjang(?string $date = null): string
{
    $ts = $date ? strtotime($date) : time();
    return HARI_INDO[(int) date('w', $ts)] . ', ' . date('d', $ts) . ' '
        . BULAN_INDO[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/**
 * Tanggal pendek: 07/12/2026
 */
function tanggal_indo(?string $date = null): string
{
    if (!$date) {
        return date(DATE_FORMAT);
    }
    $ts = strtotime($date);
    return $ts ? date(DATE_FORMAT, $ts) : $date;
}

/**
 * Jam: 07:52 atau 07:52:11 (dengan detik = true).
 */
function jam_indo(?string $datetime = null, bool $seconds = false): string
{
    if (!$datetime) {
        return date($seconds ? 'H:i:s' : 'H:i');
    }
    $ts = strtotime($datetime);
    return $ts ? date($seconds ? 'H:i:s' : 'H:i', $ts) : $datetime;
}

/**
 * Waktu lengkap: 07/12/2026 07:52
 */
function datetime_indo(?string $datetime = null): string
{
    if (!$datetime) {
        return date(DATETIME_FORMAT);
    }
    $ts = strtotime($datetime);
    return $ts ? date(DATETIME_FORMAT, $ts) : $datetime;
}

/**
 * Nama hari/bulan untuk label grafik: 01/12
 */
function tanggal_pendek_grafik(string $date): string
{
    $ts = strtotime($date);
    return $ts ? date('d/m', $ts) : $date;
}

/* ================================================================== */
/* Badge Status                                                        */
/* ================================================================== */

/**
 * Badge status kehadiran.
 */
function status_badge(string $status): string
{
    $map = [
        'hadir'        => ['success', 'Hadir'],
        'terlambat'    => ['warning', 'Terlambat'],
        'pulang_cepat' => ['danger', 'Pulang Cepat'],
        'lembur'       => ['info', 'Lembur'],
    ];
    [$class, $label] = $map[$status] ?? ['secondary', ucfirst(str_replace('_', ' ', $status))];
    return '<span class="badge badge-' . $class . '">' . e($label) . '</span>';
}

/**
 * Badge jenis tap (masuk/pulang).
 */
function tap_badge(string $type): string
{
    $map = ['masuk' => ['info', 'Masuk'], 'pulang' => ['primary', 'Pulang']];
    [$class, $label] = $map[$type] ?? ['secondary', $type];
    return '<span class="badge badge-' . $class . '">' . e($label) . '</span>';
}

/**
 * Badge aksi log aktivitas.
 */
function action_badge(string $action): string
{
    $map = [
        'create'      => ['success', 'Tambah'],
        'update'      => ['info', 'Ubah'],
        'delete'      => ['danger', 'Hapus'],
        'login'       => ['primary', 'Login'],
        'logout'      => ['secondary', 'Logout'],
        'change_card' => ['warning', 'Ganti Kartu'],
        'tap'         => ['info', 'Tap Presensi'],
        'export'      => ['primary', 'Export'],
        'print'       => ['primary', 'Cetak'],
        'send_wa'     => ['success', 'Kirim WA'],
    ];
    [$class, $label] = $map[$action] ?? ['secondary', $action];
    return '<span class="badge badge-' . $class . '">' . e($label) . '</span>';
}

/* ================================================================== */
/* Paginasi                                                            */
/* ================================================================== */

/**
 * Hitung batas paginasi.
 *
 * @return array{page:int, pages:int, per_page:int, offset:int, total:int}
 */
function paginate(int $total, int $page, int $perPage): array
{
    $pages = max(1, (int) ceil($total / max(1, $perPage)));
    $page  = max(1, min($page, $pages));
    return [
        'page'     => $page,
        'pages'    => $pages,
        'per_page' => $perPage,
        'offset'   => ($page - 1) * $perPage,
        'total'    => $total,
    ];
}

/**
 * Render tombol paginasi (mempertahankan query string lain).
 */
function pagination_links(int $page, int $pages, array $queryParams = []): string
{
    if ($pages <= 1) {
        return '';
    }
    $makeUrl = function (int $p) use ($queryParams): string {
        $queryParams['page'] = $p;
        return e($_SERVER['SCRIPT_NAME'] ?? '') . '?' . e(http_build_query($queryParams));
    };

    $html = '<nav class="pagination">';
    $html .= $page > 1
        ? '<a href="' . $makeUrl($page - 1) . '">&laquo;</a>'
        : '<span class="is-disabled">&laquo;</span>';

    $start = max(1, $page - 2);
    $end   = min($pages, $page + 2);
    if ($start > 1) {
        $html .= '<a href="' . $makeUrl(1) . '">1</a>';
        if ($start > 2) {
            $html .= '<span class="is-disabled">&hellip;</span>';
        }
    }
    for ($p = $start; $p <= $end; $p++) {
        $html .= $p === $page
            ? '<span class="is-active">' . $p . '</span>'
            : '<a href="' . $makeUrl($p) . '">' . $p . '</a>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) {
            $html .= '<span class="is-disabled">&hellip;</span>';
        }
        $html .= '<a href="' . $makeUrl($pages) . '">' . $pages . '</a>';
    }

    $html .= $page < $pages
        ? '<a href="' . $makeUrl($page + 1) . '">&raquo;</a>'
        : '<span class="is-disabled">&raquo;</span>';
    $html .= '</nav>';
    return $html;
}

/**
 * Info "menampilkan X–Y dari Z data".
 */
function pagination_info(array $pg): string
{
    if ($pg['total'] === 0) {
        return '<div class="pagination-info">Tidak ada data.</div>';
    }
    $from = $pg['offset'] + 1;
    $to   = min($pg['offset'] + $pg['per_page'], $pg['total']);
    return '<div class="pagination-info">Menampilkan ' . number_format($from) . '&ndash;'
        . number_format($to) . ' dari ' . number_format($pg['total']) . ' data</div>';
}

/**
 * Normalisasi input jam HTML (HH:MM) ke format DB (HH:MM:SS).
 */
function normalize_time(string $time, string $default = '00:00:00'): string
{
    $time = trim($time);
    if (preg_match('/^\d{2}:\d{2}$/', $time)) {
        return $time . ':00';
    }
    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
        return $time;
    }
    return $default;
}

/**
 * Potong teks panjang (untuk tampilan tabel).
 */
function truncate(?string $text, int $length = 60): string
{
    $text = (string) $text;
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return mb_substr($text, 0, $length - 1) . '&hellip;';
}

/* ================================================================== */
/* RFID                                                                */
/* ================================================================== */

/**
 * Normalisasi UID RFID: trim + huruf kapital.
 */
function normalize_rfid(string $rfid): string
{
    return strtoupper(trim($rfid));
}

/**
 * Cari konflik pemakaian kartu RFID dalam satu group (termasuk milik
 * anggota nonaktif). Mengembalikan ['id','name','slot'] bila kartu sudah
 * terpakai anggota lain, atau null bila aman.
 */
function find_rfid_conflict(int $groupId, string $rfid, ?int $excludeMemberId = null): ?array
{
    $rfid = normalize_rfid($rfid);
    if ($rfid === '') {
        return null;
    }
    $sql = "SELECT id, name,
                   CASE WHEN rfid1 = :ra THEN 'rfid1' ELSE 'rfid2' END AS slot
              FROM members
             WHERE group_id = :g AND (rfid1 = :rb OR rfid2 = :rc)";
    $params = ['ra' => $rfid, 'rb' => $rfid, 'rc' => $rfid, 'g' => $groupId];
    if ($excludeMemberId !== null) {
        $sql .= ' AND id <> :ex';
        $params['ex'] = $excludeMemberId;
    }
    return db_one($sql, $params);
}

/**
 * Validasi format UID RFID (huruf heksadesimal 4–30 karakter).
 */
function is_valid_rfid(string $rfid): bool
{
    return (bool) preg_match('/^[0-9A-F]{4,30}$/', normalize_rfid($rfid));
}

/* ================================================================== */
/* Periode Laporan                                                     */
/* ================================================================== */

/**
 * Resolve parameter periode (harian/mingguan/bulanan/custom) menjadi
 * rentang tanggal + label. Dipakai halaman rekap & cetak PDF.
 *
 * @return array{from:string, to:string, label:string, periode:string}
 */
function resolve_periode(array $input): array
{
    $periode  = $input['periode'] ?? 'bulanan';
    $tanggal  = $input['tanggal'] ?? date('Y-m-d');
    $bulan    = $input['bulan'] ?? date('Y-m');
    $from     = $input['from'] ?? date('Y-m-01');
    $to       = $input['to'] ?? date('Y-m-d');

    if ($periode === 'harian') {
        $fromDate = $toDate = $tanggal;
        $label = 'Harian — ' . tanggal_indo($fromDate);
    } elseif ($periode === 'mingguan') {
        $ts    = strtotime($tanggal);
        $start = strtotime('monday this week', $ts);
        $fromDate = date('Y-m-d', $start);
        $toDate   = date('Y-m-d', strtotime('+6 days', $start));
        $label = 'Mingguan — ' . tanggal_indo($fromDate) . ' s/d ' . tanggal_indo($toDate);
    } elseif ($periode === 'bulanan') {
        $fromDate = $bulan . '-01';
        $toDate   = date('Y-m-t', strtotime($fromDate));
        $label = 'Bulanan — ' . BULAN_INDO[(int) date('n', strtotime($fromDate))] . ' ' . date('Y', strtotime($fromDate));
    } else {
        $periode = 'custom';
        $fromDate = $from;
        $toDate   = $to;
        if (strtotime($fromDate) > strtotime($toDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }
        $label = 'Custom — ' . tanggal_indo($fromDate) . ' s/d ' . tanggal_indo($toDate);
    }

    return ['from' => $fromDate, 'to' => $toDate, 'label' => $label, 'periode' => $periode];
}

/* ================================================================== */
/* Database Helpers                                                    */
/* ================================================================== */

/**
 * Query banyak baris.
 */
function db_all(string $sql, array $params = []): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Query satu baris.
 */
function db_one(string $sql, array $params = []): ?array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Query satu nilai (kolom pertama).
 */
function db_value(string $sql, array $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

/* ================================================================== */
/* Token API & Nomor WhatsApp                                          */
/* ================================================================== */

function generate_api_token(): string
{
    return bin2hex(random_bytes(32));
}

/**
 * Normalisasi nomor WhatsApp ke format lokal 08xxx
 * (Fonnte dipanggil dengan countryCode=62).
 */
function normalize_phone(?string $phone): string
{
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if (strpos($digits, '62') === 0) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

/* ================================================================== */
/* Unggahan File (logo group / foto anggota)                           */
/* ================================================================== */

/**
 * Simpan gambar yang diunggah. Mengembalikan nama file atau null (gagal).
 * Tipe yang diizinkan: jpg, jpeg, png, webp. Maks 2 MB.
 */
function upload_image(array $file, string $subdir): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if ($file['size'] > UPLOAD_MAX_SIZE) {
        return null;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return null;
    }
    $dir = rtrim(UPLOAD_PATH, '/') . '/' . trim($subdir, '/');
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return $subdir . '/' . $name;
    }
    return null;
}

/* ================================================================== */
/* Icon (inline SVG bergaya feather)                                   */
/* ================================================================== */

/**
 * Ambil SVG ikon inline.
 */
function icon(string $name, int $size = 18): string
{
    $paths = [
        'dashboard'     => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'building'      => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M9 21v-4h6v4"/><path d="M8 7h.01M12 7h.01M16 7h.01M8 11h.01M12 11h.01M16 11h.01"/>',
        'users'         => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user-check'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/>',
        'terminal'      => '<rect x="2" y="4" width="20" height="14" rx="2"/><path d="M6 9l3 2-3 2"/><path d="M12 13h5"/><path d="M8 21h8"/>',
        'card'          => '<rect x="2" y="5" width="20" height="14" rx="2.5"/><path d="M2 10h20"/><path d="M6 15h4"/>',
        'calendar'      => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'chart'         => '<path d="M3 3v18h18"/><path d="M7 15l4-5 4 3 5-7"/>',
        'settings'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'file-text'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M16 13H8M16 17H8M10 9H8"/>',
        'bell'          => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'log-out'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'chevron-down'  => '<polyline points="6 9 12 15 18 9"/>',
        'menu'          => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'check-circle'  => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'alert-triangle'=> '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'info'          => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
        'clock'         => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'cpu'           => '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 14h3M1 9h3M1 14h3"/>',
        'printer'       => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'plus'          => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'edit'          => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
        'trash'         => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'eye'           => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'       => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'search'        => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'download'      => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'wifi'          => '<path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/>',
        'shield'        => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'activity'      => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'home'          => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
    ];
    $path = $paths[$name] ?? $paths['info'];
    return '<svg class="icon icon-' . e($name) . '" width="' . $size . '" height="' . $size . '" '
        . 'viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

/* ================================================================== */
/* API JSON (dipakai modul API — Batch 5 & 6)                          */
/* ================================================================== */

/**
 * Kirim respons JSON standar API.
 */
function json_response(string $code, string $message, $data = null, int $httpStatus = 200): void
{
    http_response_code($httpStatus);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'code'    => $code,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Baca body JSON request.
 */
function json_request_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
