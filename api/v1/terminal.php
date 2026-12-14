<?php
/**
 * HadirQu — API v1: Mesin Presensi Terminal
 *
 * POST /api/v1/terminal/presensi
 * Body: { "hwid": "A1B2", "rfid": "04A1B2C3D4", "rssi": -55,
 *         "waktu": "2026-12-07 08:17:02" }   // opsional — replay offline
 *
 * Alur (lihat projects.md §6):
 *   1. Cocokkan HWID -> terminal aktif -> group
 *   2. Cari anggota dengan RFID tersebut DI DALAM group itu
 *   3. Tentukan jenis & status presensi dari WAKTU TAP + aturan group
 *      (field "waktu" opsional dari firmware v3 untuk mereplay tap yang
 *       tersimpan di microSD selama offline; default = waktu server)
 *   4. INSERT log kehadiran (immutable, snapshot rfid + nama)
 *   5. Balas JSON untuk ditampilkan di LCD terminal
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

/**
 * Susun payload info presensi untuk LCD.
 */
function presensi_payload(array $member, array $group, string $tapTime, ?string $tapType, ?string $status): array
{
    return [
        'nama'         => $member['name'],
        'jabatan'      => $member['position'] ?? '',
        'divisi'       => $member['division'] ?? '',
        'jenis'        => $tapType,
        'status'       => $status,
        'status_label' => [
            'hadir'        => 'HADIR',
            'terlambat'    => 'TERLAMBAT',
            'pulang_cepat' => 'PULANG CEPAT',
            'lembur'       => 'LEMBUR',
        ][$status] ?? strtoupper((string) $status),
        'tanggal'      => date('d/m/Y', strtotime($tapTime)),
        'jam'          => date('H:i:s', strtotime($tapTime)),
        'group'        => $group['name'],
    ];
}

/**
 * Endpoint utama tap presensi.
 */
function api_terminal_presensi(): void
{
    $body = json_request_body();
    $hwid = strtoupper(trim((string) ($body['hwid'] ?? '')));
    $rfid = normalize_rfid((string) ($body['rfid'] ?? ''));

    /* ---- 0. Validasi field "waktu" (opsional) ----
     * Diisi firmware v3 saat mereplay tap dari antrean microSD (offline)
     * — format "Y-m-d H:i:s" (jam dinding lokal). Tanpa field ini, dipakai
     * waktu server (perilaku firmware v1/v2 & aplikasi Android). */
    $now = date('Y-m-d H:i:s');
    $waktuBody = trim((string) ($body['waktu'] ?? ''));
    if ($waktuBody !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $waktuBody)) {
            json_response('TIDAK_VALID', 'Format waktu tidak valid (harus Y-m-d H:i:s).', null, 400);
        }
        $wTs    = strtotime($waktuBody);
        $nowTs0 = strtotime($now); // pembanding se-TZ dengan $wTs (sesama wall clock)
        if ($wTs === false || date('Y-m-d H:i:s', $wTs) !== $waktuBody) {
            json_response('TIDAK_VALID', 'Nilai kalender waktu tidak valid.', null, 400);
        }
        if ($wTs < $nowTs0 - 7 * 86400) {
            json_response('TIDAK_VALID', 'Waktu tap terlalu lampau (maksimal 7 hari ke belakang).', null, 400);
        }
        if ($wTs > $nowTs0 + 300) {
            json_response('TIDAK_VALID', 'Waktu tap melebihi waktu server.', null, 400);
        }
        $now = $waktuBody;
    }
    $today = date('Y-m-d', strtotime($now));
    $nowTs = strtotime($now);

    /* ---- 1. Validasi terminal ---- */
    if (!preg_match('/^[0-9A-F]{4}$/', $hwid)) {
        json_response('TERMINAL_TIDAK_TERDAFTAR', 'HWID terminal tidak valid.', null, 400);
    }
    if ($rfid === '') {
        json_response('KARTU_TIDAK_DITEMUKAN', 'Data RFID kosong.', null, 400);
    }

    $terminal = db_one('SELECT * FROM terminals WHERE hwid = :h', ['h' => $hwid]);
    if (!$terminal || !(int) $terminal['is_active']) {
        log_activity('tap', 'terminal', $hwid, ['hasil' => 'TERMINAL_TIDAK_TERDAFTAR', 'rfid' => $rfid]);
        json_response('TERMINAL_TIDAK_TERDAFTAR', 'Terminal dengan HWID ' . $hwid . ' tidak terdaftar atau nonaktif.', null, 403);
    }

    $groupId = (int) $terminal['group_id'];
    $group   = db_one('SELECT * FROM app_groups WHERE id = :g', ['g' => $groupId]);
    if (!$group || !(int) $group['is_active']) {
        log_activity('tap', 'terminal', $hwid, ['hasil' => 'TERMINAL_TIDAK_TERDAFTAR', 'alasan' => 'group nonaktif'], $groupId);
        json_response('TERMINAL_TIDAK_TERDAFTAR', 'Group terminal tidak aktif.', null, 403);
    }

    /* ---- 2. Cari anggota pemilik kartu dalam group ---- */
    $member = db_one(
        'SELECT * FROM members WHERE group_id = :g AND (rfid1 = :r OR rfid2 = :r)',
        ['g' => $groupId, 'r' => $rfid]
    );
    if (!$member) {
        log_activity('tap', 'terminal', $hwid, ['hasil' => 'KARTU_TIDAK_DITEMUKAN', 'rfid' => $rfid], $groupId);
        json_response('KARTU_TIDAK_DITEMUKAN', 'Kartu ' . $rfid . ' tidak terdaftar di group ini.', null, 404);
    }
    if (!(int) $member['is_active']) {
        log_activity('tap', 'terminal', $hwid, ['hasil' => 'ANGGOTA_NONAKTIF', 'member' => $member['name']], $groupId);
        json_response('ANGGOTA_NONAKTIF', 'Anggota ' . $member['name'] . ' dinonaktifkan.', null, 403);
    }

    /* ---- 3. Keputusan jenis & status berdasarkan WAKTU TAP
     * (sudah dinormalisasi di langkah 0: field "waktu" bila diisi,
     *  selain itu waktu server) ---- */
    $tol    = ((int) $group['toleransi_terlambat']) * 60;

    $taps    = db_all(
        'SELECT * FROM attendance WHERE member_id = :m AND tap_date = :d ORDER BY tap_time',
        ['m' => $member['id'], 'd' => $today]
    );
    $hasMasuk = false;
    $hasPulang = false;
    $lastTap  = null;
    foreach ($taps as $t) {
        if ($t['tap_type'] === 'masuk') {
            $hasMasuk = true;
        } else {
            $hasPulang = true;
        }
        $lastTap = $t; // urut menaik -> baris terakhir = tap terakhir
    }

    // Anti double-tap: kartu terbaca dua kali dalam < 60 detik -> info ulang
    // (dicek lebih dulu daripada status lengkap, sesuai projects.md §6.1:
    // double-read RC522 harus dijawab SUDAH_MASUK / SUDAH_PULANG)
    if ($lastTap && ($nowTs - strtotime($lastTap['tap_time'])) < 60) {
        $code = $lastTap['tap_type'] === 'masuk' ? 'SUDAH_MASUK' : 'SUDAH_PULANG';
        json_response(
            $code,
            'Presensi ' . strtoupper($lastTap['tap_type']) . ' Anda sudah tercatat pukul ' . jam_indo($lastTap['tap_time'], true) . '.',
            presensi_payload($member, $group, $lastTap['tap_time'], $lastTap['tap_type'], $lastTap['status']),
            200
        );
    }

    // Sudah lengkap (masuk + pulang) -> info ulang, tanpa insert
    if ($hasMasuk && $hasPulang) {
        json_response(
            'SUDAH_LENGKAP',
            'Anda sudah presensi lengkap hari ini (terakhir ' . strtoupper((string) $lastTap['tap_type'])
                . ' pukul ' . jam_indo($lastTap['tap_time'] ?? null, true) . ').',
            presensi_payload($member, $group, $lastTap['tap_time'], $lastTap['tap_type'], $lastTap['status']),
            200
        );
    }

    if (!$hasMasuk) {
        // Tap pertama hari ini = MASUK
        $tapType = 'masuk';
        $batas   = strtotime($today . ' ' . $group['jam_masuk']) + $tol;
        $status  = $nowTs <= $batas ? 'hadir' : 'terlambat';
    } else {
        // Tap kedua = PULANG
        $tapType   = 'pulang';
        $jamPulang = strtotime($today . ' ' . $group['jam_pulang']);
        if ($nowTs < $jamPulang) {
            $status = 'pulang_cepat';
        } elseif ($nowTs <= $jamPulang + $tol) {
            $status = 'hadir';
        } else {
            $status = 'lembur';
        }
    }

    /* ---- 4. Catat kehadiran (IMMUTABLE — insert saja) ---- */
    try {
        db()->prepare(
            'INSERT INTO attendance (group_id, member_id, terminal_id, hwid, rfid, member_name,
             tap_date, tap_time, tap_type, status)
             VALUES (:g, :m, :t, :h, :r, :mn, :d, :ts, :tt, :st)'
        )->execute([
            'g'  => $groupId,
            'm'  => $member['id'],
            't'  => $terminal['id'],
            'h'  => $hwid,
            'r'  => $rfid,
            'mn' => $member['name'],
            'd'  => $today,
            'ts' => $now,
            'tt' => $tapType,
            'st' => $status,
        ]);
        $attendanceId = (string) db()->lastInsertId();
    } catch (PDOException $ex) {
        // Unique key (member, tanggal, jenis) — kemungkinan tap ganda nyaris bersamaan
        json_response('SUDAH_' . strtoupper($tapType), 'Presensi ' . $tapType . ' hari ini sudah tercatat.', null, 200);
    }

    // Perbarui status terminal (last seen + IP) — selalu waktu server riil,
    // bukan waktu tap (bisa berupa replay historis dari antrean offline)
    db()->prepare('UPDATE terminals SET last_seen = :t, ip_address = :ip WHERE id = :id')
        ->execute(['t' => date('Y-m-d H:i:s'), 'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'id' => $terminal['id']]);

    // Log aktivitas (scope group agar tampil di log admin)
    log_activity('tap', 'attendance', $attendanceId, [
        'member'   => $member['name'],
        'rfid'     => $rfid,
        'hwid'     => $hwid,
        'jenis'    => $tapType,
        'status'   => $status,
        'jam'      => $now,
    ], $groupId);

    // Notifikasi WhatsApp (Fonnte) — setelah presensi tercatat;
    // kegagalan kirim WA TIDAK membatalkan presensi (try/catch di wa.php)
    wa_notify_attendance($group, $member, $tapType, $status, $now);

    /* ---- 5. Balasan untuk LCD ---- */
    json_response(
        'OK',
        'Presensi ' . strtoupper($tapType) . ' berhasil',
        presensi_payload($member, $group, $now, $tapType, $status),
        200
    );
}
