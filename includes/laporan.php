<?php
/**
 * HadirQu — Laporan Kehadiran (HTML + PDF via domPDF)
 *
 * domPDF diinstal manual tanpa Composer — lihat README.md §5 dan
 * lib/dompdf/bootstrap.php.
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

/**
 * Format tanggal Indonesia singkat untuk laporan.
 */
function laporan_tanggal(string $date): string
{
    return tanggal_indo($date);
}

/**
 * Susun HTML laporan kehadiran (kop group + tabel + tanda tangan).
 *
 * @param array $opts {
 *     @type array  $group     Data group (name, address, phone, email, logo)
 *     @type string $tipe      'rekap' (ringkasan semua anggota) | 'detail' (per anggota)
 *     @type array  $rows      Baris data (format tergantung tipe)
 *     @type array  $periode   ['from','to','label']
 *     @type array  $member    Data anggota (untuk tipe detail)
 *     @type string $dibuat_oleh
 * }
 */
function laporan_kehadiran_html(array $opts): string
{
    $group    = $opts['group'];
    $tipe     = $opts['tipe'];
    $rows     = $opts['rows'];
    $periode  = $opts['periode'];
    $member   = $opts['member'] ?? null;
    $oleh     = $opts['dibuat_oleh'] ?? '-';

    // Logo inline base64 (domPDF tidak memuat file lokal via URL)
    $logoHtml = '';
    if (!empty($group['logo'])) {
        $logoFile = rtrim(UPLOAD_PATH, '/') . '/' . $group['logo'];
        if (is_file($logoFile)) {
            $mime = mime_content_type($logoFile) ?: 'image/png';
            $b64  = base64_encode(file_get_contents($logoFile));
            $logoHtml = '<img src="data:' . $mime . ';base64,' . $b64 . '" style="height:64px">';
        }
    }

    // Tabel utama
    if ($tipe === 'detail') {
        $no = 0;
        $bodyRows = '';
        foreach ($rows as $r) {
            $no++;
            $bodyRows .= '<tr>'
                . '<td class="c">' . $no . '</td>'
                . '<td class="c">' . e(laporan_tanggal($r['tanggal'])) . '</td>'
                . '<td class="c">' . e($r['hari']) . '</td>'
                . '<td class="c">' . e($r['jam_masuk'] ?? '-') . '</td>'
                . '<td class="c">' . e($r['status_masuk'] ?? '-') . '</td>'
                . '<td class="c">' . e($r['jam_pulang'] ?? '-') . '</td>'
                . '<td class="c">' . e($r['status_pulang'] ?? '-') . '</td>'
                . '</tr>';
        }
        if ($no === 0) {
            $bodyRows = '<tr><td class="c" colspan="7">(Tidak ada data kehadiran pada periode ini)</td></tr>';
        }
        $tableHead = '<tr>'
            . '<th class="c" width="6%">No</th>'
            . '<th class="c" width="16%">Tanggal</th>'
            . '<th class="c" width="12%">Hari</th>'
            . '<th class="c" width="13%">Jam Masuk</th>'
            . '<th class="c" width="17%">Status Masuk</th>'
            . '<th class="c" width="13%">Jam Pulang</th>'
            . '<th class="c" width="17%">Status Pulang</th>'
            . '</tr>';
        $judul = 'DETAIL KEHADIRAN ANGGOTA';
        $subJudul = $member
            ? e($member['name']) . ' — ' . e($member['employee_code'] ?? '-') . ' / ' . e($member['division'] ?? '-')
            : '';
    } else {
        $no = 0;
        $bodyRows = '';
        $tMasuk = $tHadir = $tTelat = $tPulang = $tCepat = 0;
        foreach ($rows as $r) {
            $no++;
            $tMasuk += (int) $r['jml_masuk'];
            $tHadir += (int) $r['jml_hadir'];
            $tTelat += (int) $r['jml_telat'];
            $tPulang += (int) $r['jml_pulang'];
            $tCepat += (int) $r['jml_pulang_cepat'];
            $bodyRows .= '<tr>'
                . '<td class="c">' . $no . '</td>'
                . '<td>' . e($r['employee_code'] ?? '-') . '</td>'
                . '<td>' . e($r['name']) . '</td>'
                . '<td>' . e($r['division'] ?? '-') . '</td>'
                . '<td>' . e($r['position'] ?? '-') . '</td>'
                . '<td class="c">' . (int) $r['jml_masuk'] . '</td>'
                . '<td class="c">' . (int) $r['jml_hadir'] . '</td>'
                . '<td class="c">' . (int) $r['jml_telat'] . '</td>'
                . '<td class="c">' . (int) $r['jml_pulang'] . '</td>'
                . '<td class="c">' . (int) $r['jml_pulang_cepat'] . '</td>'
                . '</tr>';
        }
        if ($no === 0) {
            $bodyRows = '<tr><td class="c" colspan="10">(Tidak ada data anggota)</td></tr>';
        }
        $bodyRows .= '<tr class="total">'
            . '<td class="c" colspan="5">TOTAL</td>'
            . '<td class="c">' . $tMasuk . '</td>'
            . '<td class="c">' . $tHadir . '</td>'
            . '<td class="c">' . $tTelat . '</td>'
            . '<td class="c">' . $tPulang . '</td>'
            . '<td class="c">' . $tCepat . '</td>'
            . '</tr>';
        $tableHead = '<tr>'
            . '<th class="c" width="5%">No</th>'
            . '<th width="10%">NIK</th>'
            . '<th width="19%">Nama</th>'
            . '<th width="12%">Divisi</th>'
            . '<th width="12%">Jabatan</th>'
            . '<th class="c" width="8%">Masuk</th>'
            . '<th class="c" width="8%">Hadir</th>'
            . '<th class="c" width="9%">Terlambat</th>'
            . '<th class="c" width="8%">Pulang</th>'
            . '<th class="c" width="9%">Pulang Cepat</th>'
            . '</tr>';
        $judul = 'REKAPITULASI KEHADIRAN ANGGOTA';
        $subJudul = '';
    }

    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1b2559; }
        .kop { text-align: center; border-bottom: 3px double #6f42c1; padding-bottom: 10px; margin-bottom: 6px; }
        .kop .nama { font-size: 17px; font-weight: bold; color: #6f42c1; letter-spacing: 1px; }
        .kop .alamat { font-size: 9.5px; color: #555; }
        .judul { text-align: center; margin: 14px 0 2px; font-size: 12.5px; font-weight: bold; letter-spacing: 1px; }
        .subjudul { text-align: center; margin-bottom: 12px; font-size: 10px; color: #555; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.data th { background: #f0ecfe; border: 1px solid #b9a8f5; padding: 5px 4px; font-size: 9px; }
        table.data td { border: 1px solid #cfc9e8; padding: 4px 5px; font-size: 9.5px; }
        table.data tr.total td { background: #f7f5ff; font-weight: bold; }
        .c { text-align: center; }
        .footer { margin-top: 22px; font-size: 8.5px; color: #777; border-top: 1px solid #ddd; padding-top: 6px; }
        .ttd { width: 100%; margin-top: 34px; font-size: 10px; }
        .ttd td { width: 50%; vertical-align: top; }
        .ttd .nama-ttd { margin-top: 64px; text-decoration: underline; font-weight: bold; }
    </style></head><body>
    <div class="kop">
        ' . $logoHtml . '
        <div class="nama">' . e(strtoupper($group['name'])) . '</div>
        <div class="alamat">' . e($group['address'] ?? '') . '</div>
        <div class="alamat">Telp: ' . e($group['phone'] ?? '-') . ' &nbsp;|&nbsp; Email: ' . e($group['email'] ?? '-') . '</div>
    </div>
    <div class="judul">' . $judul . '</div>
    <div class="subjudul">' . ($subJudul !== '' ? $subJudul . '<br>' : '')
        . 'Periode: ' . e($periode['label']) . '</div>
    <table class="data">
        <thead>' . $tableHead . '</thead>
        <tbody>' . $bodyRows . '</tbody>
    </table>
    <table class="ttd">
        <tr>
            <td>Dibuat oleh,<br>Admin Group<br><br><br><div class="nama-ttd">' . e($oleh) . '</div></td>
            <td class="c">' . e($group['name']) . ', ' . e(tanggal_panjang()) . '<br>Pimpinan<br><br><br>
                <div class="nama-ttd" style="text-align:left">(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div></td>
        </tr>
    </table>
    <div class="footer">Dicetak otomatis oleh ' . e(APP_NAME) . ' v' . e(APP_VERSION)
        . ' — ' . e(datetime_indo()) . '. Laporan ini dihasilkan dari data kehadiran
        historis (immutable) dan tidak dapat dimodifikasi.</div>
    </body></html>';
}

/**
 * Render HTML laporan menjadi PDF dan stream ke browser.
 */
function laporan_stream_pdf(string $html, string $filename, string $orientation = 'landscape'): void
{
    require_once __DIR__ . '/../lib/dompdf/bootstrap.php';

    $err = dompdf_ready();
    if ($err !== null) {
        http_response_code(500);
        echo '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:40px">'
            . '<h2>&#9888;&#65039; domPDF belum terpasang</h2><p>' . e($err) . '</p></body></html>';
        exit;
    }

    // Redam deprecation library agar tidak mencemari stream PDF
    $prevLevel = error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    set_time_limit(120);
    $dompdf = new \Dompdf\Dompdf([
        'isRemoteEnabled' => false,
        'defaultFont'     => 'DejaVu Sans',
    ]);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('a4', $orientation);
    $dompdf->render();
    $pdf = $dompdf->output();

    error_reporting($prevLevel);

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $pdf;
    exit;
}

/**
 * Query baris rekap kehadiran per anggota (dipakai halaman rekap & cetak).
 */
function laporan_rows_rekap(int $groupId, string $from, string $to): array
{
    return db_all(
        "SELECT m.id, m.name, m.employee_code, m.division, m.position,
                COALESCE(SUM(CASE WHEN a.tap_type = 'masuk' THEN 1 ELSE 0 END), 0) AS jml_masuk,
                COALESCE(SUM(CASE WHEN a.tap_type = 'pulang' THEN 1 ELSE 0 END), 0) AS jml_pulang,
                COALESCE(SUM(CASE WHEN a.tap_type = 'masuk' AND a.status = 'hadir' THEN 1 ELSE 0 END), 0) AS jml_hadir,
                COALESCE(SUM(CASE WHEN a.status = 'terlambat' THEN 1 ELSE 0 END), 0) AS jml_telat,
                COALESCE(SUM(CASE WHEN a.status = 'pulang_cepat' THEN 1 ELSE 0 END), 0) AS jml_pulang_cepat
           FROM members m
           LEFT JOIN attendance a ON a.member_id = m.id
                AND a.tap_date >= :from AND a.tap_date <= :to
          WHERE m.group_id = :g
          GROUP BY m.id, m.name, m.employee_code, m.division, m.position
          ORDER BY m.name",
        ['from' => $from, 'to' => $to, 'g' => $groupId]
    );
}

/**
 * Query baris detail kehadiran satu anggota (pivot masuk/pulang per tanggal).
 */
function laporan_rows_detail(int $groupId, int $memberId, string $from, string $to): array
{
    $taps = db_all(
        'SELECT tap_date, tap_type, tap_time, status
           FROM attendance
          WHERE group_id = :g AND member_id = :m
            AND tap_date >= :from AND tap_date <= :to
          ORDER BY tap_date, tap_time',
        ['g' => $groupId, 'm' => $memberId, 'from' => $from, 'to' => $to]
    );

    $map = [];
    foreach ($taps as $t) {
        $d = $t['tap_date'];
        if (!isset($map[$d])) {
            $map[$d] = ['tanggal' => $d, 'hari' => HARI_INDO[(int) date('w', strtotime($d))]];
        }
        if ($t['tap_type'] === 'masuk') {
            $map[$d]['jam_masuk']    = jam_indo($t['tap_time'], true);
            $map[$d]['status_masuk'] = [
                'hadir' => 'Hadir', 'terlambat' => 'Terlambat',
            ][$t['status']] ?? $t['status'];
        } else {
            $map[$d]['jam_pulang']    = jam_indo($t['tap_time'], true);
            $map[$d]['status_pulang'] = [
                'hadir' => 'Hadir', 'pulang_cepat' => 'Pulang Cepat', 'lembur' => 'Lembur',
            ][$t['status']] ?? $t['status'];
        }
    }
    return array_values($map);
}

/**
 * Handler lengkap endpoint cetak PDF (dipakai admin/cetak.php &
 * superadmin/cetak.php). Membaca $_GET: tipe, member_id, periode, dst.
 */
function laporan_cetak_handler(int $groupId): void
{
    $group = db_one('SELECT * FROM app_groups WHERE id = :g', ['g' => $groupId]);
    if (!$group) {
        flash('error', 'Group tidak ditemukan.');
        redirect('dashboard.php');
    }

    $tipe = ($_GET['tipe'] ?? 'rekap') === 'detail' ? 'detail' : 'rekap';
    $periode = resolve_periode($_GET);
    $u = current_user();
    $dibuatOleh = $u['name'] ?? 'HadirQu';

    if ($tipe === 'detail') {
        $memberId = (int) ($_GET['member_id'] ?? 0);
        $member = db_one('SELECT * FROM members WHERE id = :id AND group_id = :g', ['id' => $memberId, 'g' => $groupId]);
        if (!$member) {
            flash('error', 'Anggota tidak ditemukan.');
            redirect('dashboard.php');
        }
        $rows = laporan_rows_detail($groupId, $memberId, $periode['from'], $periode['to']);
        $namaFile = 'kehadiran-' . preg_replace('/[^a-zA-Z0-9]+/', '-', strtolower($member['name'])) . '-'
            . $periode['from'] . '_' . $periode['to'] . '.pdf';
    } else {
        $member  = null;
        $rows    = laporan_rows_rekap($groupId, $periode['from'], $periode['to']);
        $namaFile = 'rekap-kehadiran-' . preg_replace('/[^a-zA-Z0-9]+/', '-', strtolower($group['name'])) . '-'
            . $periode['from'] . '_' . $periode['to'] . '.pdf';
    }

    log_activity('print', 'attendance', $tipe . ':' . $groupId, [
        'periode' => $periode['label'],
        'tipe'    => $tipe,
        'member'  => $member['name'] ?? null,
    ], $groupId);

    $html = laporan_kehadiran_html([
        'group'       => $group,
        'tipe'        => $tipe,
        'rows'        => $rows,
        'periode'     => $periode,
        'member'      => $member,
        'dibuat_oleh' => $dibuatOleh,
    ]);

    laporan_stream_pdf($html, $namaFile, $tipe === 'detail' ? 'portrait' : 'landscape');
}
