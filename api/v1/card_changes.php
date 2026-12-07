<?php
/**
 * HadirQu — API v1: Perubahan Kartu (append-only)
 *
 * GET  /api/v1/card-changes   ?group_id=&member_id=&limit=
 * POST /api/v1/card-changes   {member_id, slot, new_rfid, reason, old_rfid?}
 *     (tidak ada PUT/DELETE — riwayat bersifat immutable)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

function api_card_change_payload(array $c): array
{
    return [
        'id'               => (int) $c['id'],
        'group_id'         => (int) $c['group_id'],
        'member_id'        => (int) $c['member_id'],
        'member_name'      => $c['member_name'],
        'slot'             => $c['slot'],
        'old_rfid'         => $c['old_rfid'],
        'new_rfid'         => $c['new_rfid'],
        'reason'           => $c['reason'],
        'changed_by'       => $c['changed_by'] !== null ? (int) $c['changed_by'] : null,
        'changed_by_name'  => $c['changed_by_name'],
        'created_at'       => $c['created_at'],
    ];
}

function api_card_changes_list(array $user): void
{
    $gid = api_scope_group_id($user, $_GET);
    $sql = 'SELECT * FROM card_changes WHERE 1=1';
    $params = [];
    if ($gid !== null) {
        $sql .= ' AND group_id = :g';
        $params['g'] = $gid;
    }
    if (!empty($_GET['member_id'])) {
        $sql .= ' AND member_id = :m';
        $params['m'] = (int) $_GET['member_id'];
    }
    $limit = min(500, max(1, (int) ($_GET['limit'] ?? 200)));
    $sql .= ' ORDER BY id DESC LIMIT ' . $limit;

    $rows = db_all($sql, $params);
    json_response('OK', 'Riwayat perubahan kartu.', [
        'card_changes' => array_map('api_card_change_payload', $rows),
    ]);
}

function api_card_changes_create(array $user): void
{
    $body   = json_request_body();
    $member = db_one('SELECT * FROM members WHERE id = :id', ['id' => (int) ($body['member_id'] ?? 0)]);
    if (!$member) {
        json_response('NOT_FOUND', 'Anggota tidak ditemukan.', null, 404);
    }
    $gid = (int) $member['group_id'];
    if ($user['role'] !== 'superadmin' && (int) $user['group_id'] !== $gid) {
        json_response('FORBIDDEN', 'Anggota berada di luar group Anda.', null, 403);
    }

    $slot = (string) ($body['slot'] ?? '');
    if (!in_array($slot, ['rfid1', 'rfid2'], true)) {
        json_response('VALIDATION_ERROR', 'Slot harus "rfid1" atau "rfid2".', null, 422);
    }

    $reason = trim((string) ($body['reason'] ?? ''));
    if ($reason === '') {
        json_response('VALIDATION_ERROR', 'Alasan perubahan wajib diisi.', null, 422);
    }
    if (mb_strlen($reason) > 255) {
        json_response('VALIDATION_ERROR', 'Alasan maksimal 255 karakter.', null, 422);
    }

    $oldRfid = normalize_rfid((string) ($member[$slot] ?? ''));
    if (array_key_exists('old_rfid', $body)) {
        $given = normalize_rfid((string) $body['old_rfid']);
        if ($given !== $oldRfid) {
            json_response('VALIDATION_ERROR', 'Kartu lama tidak sesuai dengan data saat ini (' . ($oldRfid ?: 'kosong') . ').', null, 422);
        }
    }

    $newRfid = normalize_rfid((string) ($body['new_rfid'] ?? ''));
    if ($newRfid === '' || !is_valid_rfid($newRfid)) {
        json_response('VALIDATION_ERROR', 'RFID baru tidak valid: gunakan 4–30 karakter heksadesimal.', null, 422);
    }
    $otherSlot = $slot === 'rfid1' ? 'rfid2' : 'rfid1';
    if ($newRfid === normalize_rfid((string) ($member[$otherSlot] ?? ''))) {
        json_response('VALIDATION_ERROR', 'RFID baru sama dengan kartu pada slot ' . $otherSlot . '.', null, 422);
    }
    $conflict = find_rfid_conflict($gid, $newRfid, (int) $member['id']);
    if ($conflict) {
        json_response('VALIDATION_ERROR', 'Kartu ' . $newRfid . ' sudah terdaftar pada anggota "' . $conflict['name'] . '" (' . $conflict['slot'] . ').', null, 422);
    }

    $now = date('Y-m-d H:i:s');
    db()->prepare(
        'INSERT INTO card_changes (group_id, member_id, member_name, slot, old_rfid, new_rfid,
         reason, changed_by, changed_by_name, created_at)
         VALUES (:g, :m, :mn, :s, :o, :n, :r, :cb, :cbn, :crt)'
    )->execute([
        'g' => $gid, 'm' => $member['id'], 'mn' => $member['name'],
        's' => $slot, 'o' => $oldRfid ?: null, 'n' => $newRfid, 'r' => $reason,
        'cb' => $user['id'], 'cbn' => $user['name'], 'crt' => $now,
    ]);
    db()->prepare("UPDATE members SET $slot = :r, updated_at = :u WHERE id = :id AND group_id = :g")
        ->execute(['r' => $newRfid, 'u' => $now, 'id' => $member['id'], 'g' => $gid]);

    log_activity('update', 'card_change', (string) $member['id'], [
        'slot' => $slot, 'old' => $oldRfid, 'new' => $newRfid, 'reason' => $reason,
    ], $gid);

    json_response('CREATED', 'Perubahan kartu berhasil dicatat.', [
        'member_id'   => (int) $member['id'],
        'slot'        => $slot,
        'old_rfid'    => $oldRfid ?: null,
        'new_rfid'    => $newRfid,
        'reason'      => $reason,
    ], 201);
}
