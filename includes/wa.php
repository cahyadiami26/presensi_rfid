<?php
/**
 * HadirQu — Notifikasi WhatsApp via Fonnte
 *
 * Rancangan: projects.md §9.
 * - Pengaturan per group di tabel `settings` (wa_enabled, fonnte_token, template).
 * - Pengiriman: POST https://api.fonnte.com/send (header Authorization: token,
 *   body target, message, countryCode=62).
 * - Setiap percobaan dicatat append-only ke `wa_notifications`.
 * - Pengiriman dilakukan SETELAH presensi tercatat — kegagalan WA tidak
 *   pernah membatalkan presensi.
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

/** Nilai default pengaturan WA per group. */
const WA_DEFAULTS = [
    'wa_enabled'            => '0',
    'fonnte_token'          => '',
    'wa_template_masuk'     => 'Halo {nama}, presensi MASUK Anda pada {tanggal} pukul {jam} tercatat ({status}). Salam, {group}',
    'wa_template_pulang'    => 'Halo {nama}, presensi PULANG Anda pada {tanggal} pukul {jam} tercatat. Terima kasih, {group}',
    'wa_template_terlambat' => 'Halo {nama}, Anda tercatat TERLAMBAT hadir pada {tanggal} pukul {jam}. Mohon perhatikan jam masuk. Salam, {group}',
];

/** Kunci yang boleh disimpan via form/API. */
const WA_SETTING_KEYS = ['wa_enabled', 'fonnte_token', 'wa_template_masuk', 'wa_template_pulang', 'wa_template_terlambat'];

/**
 * Ambil seluruh pengaturan WA group (default + override dari tabel settings).
 */
function wa_settings_all(int $groupId): array
{
    $out  = WA_DEFAULTS;
    $rows = db_all('SELECT setting_key, setting_value FROM settings WHERE group_id = :g', ['g' => $groupId]);
    foreach ($rows as $r) {
        if (array_key_exists($r['setting_key'], $out)) {
            $out[$r['setting_key']] = (string) $r['setting_value'];
        }
    }
    return $out;
}

/**
 * Simpan (upsert) pengaturan WA group. Hanya kunci yang dikenal yang ditulis.
 */
function wa_save_settings(int $groupId, array $values): void
{
    $now = date('Y-m-d H:i:s');
    foreach (WA_SETTING_KEYS as $key) {
        if (!array_key_exists($key, $values)) {
            continue;
        }
        $val = (string) $values[$key];
        $row = db_one('SELECT id FROM settings WHERE group_id = :g AND setting_key = :k', ['g' => $groupId, 'k' => $key]);
        if ($row) {
            db()->prepare('UPDATE settings SET setting_value = :v, updated_at = :u WHERE id = :id')
                ->execute(['v' => $val, 'u' => $now, 'id' => $row['id']]);
        } else {
            db()->prepare('INSERT INTO settings (group_id, setting_key, setting_value, updated_at) VALUES (:g, :k, :v, :u)')
                ->execute(['g' => $groupId, 'k' => $key, 'v' => $val, 'u' => $now]);
        }
    }
}

/**
 * Render template pesan: {nama} {tanggal} {jam} {status} {group}.
 */
function wa_template_render(string $template, array $vars): string
{
    $map = [];
    foreach (['nama', 'tanggal', 'jam', 'status', 'group'] as $k) {
        $map['{' . $k . '}'] = (string) ($vars[$k] ?? '');
    }
    return strtr($template, $map);
}

/**
 * Pilih template berdasarkan jenis & status tap.
 */
function wa_pick_template(string $tapType, string $status): string
{
    if ($tapType === 'masuk') {
        return $status === 'terlambat' ? 'wa_template_terlambat' : 'wa_template_masuk';
    }
    return 'wa_template_pulang';
}

/**
 * Catat satu baris log pengiriman WA (append-only).
 */
function wa_log(int $groupId, ?int $memberId, string $phone, ?string $template, string $message, string $status, ?string $response): void
{
    db()->prepare(
        'INSERT INTO wa_notifications (group_id, member_id, phone, template, message, status, response, created_at)
         VALUES (:g, :m, :p, :t, :msg, :st, :resp, :crt)'
    )->execute([
        'g' => $groupId, 'm' => $memberId, 'p' => mb_substr($phone, 0, 30),
        't' => $template, 'msg' => $message, 'st' => $status,
        'resp' => $response !== null ? mb_substr($response, 0, 2000) : null,
        'crt' => date('Y-m-d H:i:s'),
    ]);
}

/**
 * HTTP POST sederhana ke endpoint Fonnte (tanpa ekstensi curl).
 *
 * @return array{ok: bool, code: int, body: string}
 */
function wa_http_post(string $endpoint, string $token, array $fields): array
{
    $ctx = stream_context_create(['http' => [
        'method'          => 'POST',
        'header'          => 'Authorization: ' . $token . "\r\n"
            . "Content-Type: application/x-www-form-urlencoded\r\n"
            . "Accept: application/json\r\n",
        'content'         => http_build_query($fields),
        'timeout'         => 15,
        'ignore_errors'   => true,
    ]]);

    $body = @file_get_contents($endpoint, false, $ctx);
    if ($body === false) {
        $err = error_get_last();
        return ['ok' => false, 'code' => 0, 'body' => 'HTTP error: ' . ($err['message'] ?? 'tidak diketahui')];
    }

    $statusLine = $http_response_header[0] ?? '';
    preg_match('#HTTP/\S+\s+(\d{3})#', $statusLine, $m);
    $code = (int) ($m[1] ?? 0);

    return ['ok' => $code >= 200 && $code < 300, 'code' => $code, 'body' => $body];
}

/**
 * Kirim satu pesan WA dan catat hasilnya ke wa_notifications.
 *
 * @return array{status: 'sent'|'failed', response: string}
 */
function wa_send_message(int $groupId, ?int $memberId, string $phone, ?string $template, string $message, ?string $token = null): array
{
    if ($token === null) {
        $token = (string) (wa_settings_all($groupId)['fonnte_token'] ?? '');
    }
    $phone = trim($phone);

    if ($phone === '') {
        wa_log($groupId, $memberId, '', $template, $message, 'failed', 'Nomor HP tujuan kosong');
        return ['status' => 'failed', 'response' => 'Nomor HP tujuan kosong'];
    }
    if (trim($token) === '') {
        wa_log($groupId, $memberId, $phone, $template, $message, 'failed', 'Fonnte token belum diatur');
        return ['status' => 'failed', 'response' => 'Fonnte token belum diatur'];
    }

    $resp    = wa_http_post(WA_ENDPOINT, $token, [
        'target'      => $phone,
        'message'     => $message,
        'countryCode' => '62',
    ]);
    $decoded = json_decode($resp['body'], true);
    $sent    = $resp['ok'] && is_array($decoded)
        && in_array($decoded['status'] ?? null, [true, 'success', 'true'], true);

    $status = $sent ? 'sent' : 'failed';
    wa_log($groupId, $memberId, $phone, $template, $message, $status, $resp['body']);

    return ['status' => $status, 'response' => $resp['body']];
}

/**
 * Hook notifikasi WA setelah presensi tercatat (dipanggil api/v1/terminal.php).
 * Kegagalan DI SINI tidak boleh menggagalkan presensi — semua dibungkus try/catch.
 */
function wa_notify_attendance(array $group, array $member, string $tapType, string $status, string $tapTime): void
{
    try {
        $cfg = wa_settings_all((int) $group['id']);
        if (!$cfg['wa_enabled'] || trim((string) $cfg['fonnte_token']) === '') {
            return; // tidak aktif -> tidak ada percobaan -> tidak ada log
        }

        $tplKey  = wa_pick_template($tapType, $status);
        $message = wa_template_render($cfg[$tplKey], [
            'nama'     => $member['name'],
            'tanggal'  => date('d/m/Y', strtotime($tapTime)),
            'jam'      => date('H:i:s', strtotime($tapTime)),
            'status'   => [
                'hadir'        => 'Hadir',
                'terlambat'    => 'Terlambat',
                'pulang_cepat' => 'Pulang Cepat',
                'lembur'       => 'Lembur',
            ][$status] ?? strtoupper($status),
            'group'    => $group['name'],
        ]);

        wa_send_message(
            (int) $group['id'],
            (int) $member['id'],
            (string) ($member['phone'] ?? ''),
            $tplKey,
            $message,
            (string) $cfg['fonnte_token']
        );
    } catch (Throwable $ex) {
        // Diamkan — presensi sudah tercatat dan tidak boleh terganggu.
    }
}
