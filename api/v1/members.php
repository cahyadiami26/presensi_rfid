<?php
/**
 * HadirQu — API v1: Anggota
 *
 * GET    /api/v1/members       superadmin (lintas group, ?group_id=) | admin (group sendiri)
 * POST   /api/v1/members       admin (group sendiri) | superadmin (wajib group_id)
 * GET    /api/v1/members/{id}  detail anggota
 * PUT    /api/v1/members/{id}  ubah anggota (perubahan kartu otomatis tercatat)
 * DELETE /api/v1/members/{id}  hapus (ditolak bila punya riwayat kehadiran)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

function api_member_payload(array $m): array
{
    return [
        'id'            => (int) $m['id'],
        'group_id'      => (int) $m['group_id'],
        'employee_code' => $m['employee_code'],
        'name'          => $m['name'],
        'address'       => $m['address'],
        'phone'         => $m['phone'],
        'email'         => $m['email'],
        'position'      => $m['position'],
        'division'      => $m['division'],
        'rfid1'         => $m['rfid1'],
        'rfid2'         => $m['rfid2'],
        'photo'         => $m['photo'],
        'is_active'     => (int) $m['is_active'],
    ];
}

/**
 * Group yang boleh diakses user (null = semua, untuk superadmin).
 */
function api_scope_group_id(array $user, array $input = []): ?int
{
    if ($user['role'] === 'superadmin') {
        return isset($input['group_id']) ? (int) $input['group_id'] : null;
    }
    return (int) $user['group_id'];
}

/**
 * Validasi isian anggota — kembali berisi error (string[]).
 */
function api_validate_member(array $body, int $groupId, ?int $excludeId = null): array
{
    $errors = [];
    $name = trim((string) ($body['name'] ?? ''));
    if ($name === '') {
        $errors[] = 'Nama anggota wajib diisi.';
    } elseif (mb_strlen($name) > 100) {
        $errors[] = 'Nama anggota maksimal 100 karakter.';
    }
    $email = trim((string) ($body['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }

    $r1 = normalize_rfid((string) ($body['rfid1'] ?? ''));
    $r2 = normalize_rfid((string) ($body['rfid2'] ?? ''));
    foreach (['rfid1' => $r1, 'rfid2' => $r2] as $key => $val) {
        if ($val !== '' && !is_valid_rfid($val)) {
            $errors[] = strtoupper($key) . ' tidak valid: gunakan 4–30 karakter heksadesimal.';
        }
    }
    if ($r1 !== '' && $r1 === $r2) {
        $errors[] = 'RFID 1 dan RFID 2 tidak boleh sama.';
    }
    if (!$errors) {
        foreach (['rfid1' => $r1, 'rfid2' => $r2] as $key => $val) {
            if ($val === '') {
                continue;
            }
            $conflict = find_rfid_conflict($groupId, $val, $excludeId);
            if ($conflict) {
                $errors[] = 'Kartu ' . $val . ' sudah terdaftar pada anggota "' . $conflict['name'] . '" (' . $conflict['slot'] . ').';
            }
        }
    }

    $ec = trim((string) ($body['employee_code'] ?? ''));
    if ($ec !== '') {
        $dup = db_one(
            'SELECT id FROM members WHERE group_id = :g AND employee_code = :c AND id <> :id',
            ['g' => $groupId, 'c' => $ec, 'id' => $excludeId ?? 0]
        );
        if ($dup) {
            $errors[] = 'Kode karyawan "' . $ec . '" sudah digunakan anggota lain.';
        }
    }
    return $errors;
}

/**
 * Catat perubahan kartu (append-only).
 */
function api_record_card_change(int $groupId, int $memberId, string $memberName, string $slot, ?string $oldRfid, ?string $newRfid, string $reason, array $user): void
{
    db()->prepare(
        'INSERT INTO card_changes (group_id, member_id, member_name, slot, old_rfid, new_rfid,
         reason, changed_by, changed_by_name, created_at)
         VALUES (:g, :m, :mn, :s, :o, :n, :r, :cb, :cbn, :crt)'
    )->execute([
        'g' => $groupId, 'm' => $memberId, 'mn' => $memberName,
        's' => $slot, 'o' => $oldRfid, 'n' => $newRfid, 'r' => $reason,
        'cb' => $user['id'], 'cbn' => $user['name'], 'crt' => date('Y-m-d H:i:s'),
    ]);
}

function api_members_list(array $user): void
{
    $gid = api_scope_group_id($user, $_GET);
    $sql = 'SELECT * FROM members WHERE 1=1';
    $params = [];
    if ($gid !== null) {
        $sql .= ' AND group_id = :g';
        $params['g'] = $gid;
    }
    if (isset($_GET['is_active']) && $_GET['is_active'] !== '') {
        $sql .= ' AND is_active = :act';
        $params['act'] = (int) (bool) $_GET['is_active'];
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $sql .= ' AND (name LIKE :q OR employee_code LIKE :q OR rfid1 LIKE :q OR rfid2 LIKE :q)';
        $params['q'] = '%' . $q . '%';
    }
    $sql .= ' ORDER BY name LIMIT 500';
    $rows = db_all($sql, $params);
    json_response('OK', 'Daftar anggota.', ['members' => array_map('api_member_payload', $rows)]);
}

function api_members_get(array $user, int $id): void
{
    $member = db_one('SELECT * FROM members WHERE id = :id', ['id' => $id]);
    if (!$member) {
        json_response('NOT_FOUND', 'Anggota tidak ditemukan.', null, 404);
    }
    $gid = api_scope_group_id($user);
    if ($gid !== null && (int) $member['group_id'] !== $gid) {
        json_response('FORBIDDEN', 'Anggota berada di luar group Anda.', null, 403);
    }
    json_response('OK', 'Detail anggota.', api_member_payload($member));
}

function api_members_create(array $user): void
{
    $body = json_request_body();
    $gid  = api_scope_group_id($user, $body);
    if ($gid === null) {
        json_response('VALIDATION_ERROR', 'Superadmin harus menentukan group_id secara eksplisit.', null, 422);
    }
    if (!db_one('SELECT id FROM app_groups WHERE id = :g', ['g' => $gid])) {
        json_response('VALIDATION_ERROR', 'Group tidak ditemukan.', null, 422);
    }

    $errors = api_validate_member($body, $gid);
    if ($errors) {
        json_response('VALIDATION_ERROR', implode(' ', $errors), ['errors' => $errors], 422);
    }

    $now = date('Y-m-d H:i:s');
    db()->prepare(
        'INSERT INTO members (group_id, employee_code, name, address, phone, email, position, division,
         rfid1, rfid2, is_active, created_at, updated_at)
         VALUES (:g, :ec, :n, :a, :p, :e, :pos, :div, :r1, :r2, :act, :crt, :upd)'
    )->execute([
        'g' => $gid,
        'ec' => trim((string) ($body['employee_code'] ?? '')) ?: null,
        'n' => trim((string) $body['name']),
        'a' => trim((string) ($body['address'] ?? '')) ?: null,
        'p' => trim((string) ($body['phone'] ?? '')) ?: null,
        'e' => trim((string) ($body['email'] ?? '')) ?: null,
        'pos' => trim((string) ($body['position'] ?? '')) ?: null,
        'div' => trim((string) ($body['division'] ?? '')) ?: null,
        'r1' => normalize_rfid((string) ($body['rfid1'] ?? '')) ?: null,
        'r2' => normalize_rfid((string) ($body['rfid2'] ?? '')) ?: null,
        'act' => isset($body['is_active']) ? (int) (bool) $body['is_active'] : 1,
        'crt' => $now, 'upd' => $now,
    ]);
    $id = (int) db()->lastInsertId();

    // Pendaftaran kartu awal tercatat (immutable)
    foreach (['rfid1', 'rfid2'] as $slot) {
        $r = normalize_rfid((string) ($body[$slot] ?? ''));
        if ($r !== '') {
            api_record_card_change($gid, $id, trim((string) $body['name']), $slot, null, $r, 'Pendaftaran kartu awal', $user);
        }
    }

    log_activity('create', 'member', (string) $id, ['name' => $body['name'], 'group_id' => $gid], $gid);
    json_response('CREATED', 'Anggota berhasil dibuat.', api_member_payload(db_one('SELECT * FROM members WHERE id = :id', ['id' => $id])), 201);
}

function api_members_update(array $user, int $id): void
{
    $member = db_one('SELECT * FROM members WHERE id = :id', ['id' => $id]);
    if (!$member) {
        json_response('NOT_FOUND', 'Anggota tidak ditemukan.', null, 404);
    }
    $gid = (int) $member['group_id'];
    if ($user['role'] !== 'superadmin' && (int) $user['group_id'] !== $gid) {
        json_response('FORBIDDEN', 'Anggota berada di luar group Anda.', null, 403);
    }

    $body   = json_request_body();
    $errors = api_validate_member($body + ['name' => $body['name'] ?? $member['name']], $gid, $id);
    if ($errors) {
        json_response('VALIDATION_ERROR', implode(' ', $errors), ['errors' => $errors], 422);
    }

    // Partial update: field yang tidak dikirim mempertahankan nilai lama
    $val = function (string $key, callable $cast) use ($body, $member) {
        return array_key_exists($key, $body) ? $cast($body[$key]) : $cast((string) ($member[$key] ?? ''));
    };

    $now = date('Y-m-d H:i:s');
    db()->prepare(
        'UPDATE members SET employee_code = :ec, name = :n, address = :a, phone = :p,
         email = :e, position = :pos, division = :div, rfid1 = :r1, rfid2 = :r2,
         is_active = :act, updated_at = :upd
         WHERE id = :id AND group_id = :g'
    )->execute([
        'ec'  => $val('employee_code', fn ($v) => trim((string) $v) ?: null),
        'n'   => $val('name', fn ($v) => trim((string) $v)),
        'a'   => $val('address', fn ($v) => trim((string) $v) ?: null),
        'p'   => $val('phone', fn ($v) => trim((string) $v) ?: null),
        'e'   => $val('email', fn ($v) => trim((string) $v) ?: null),
        'pos' => $val('position', fn ($v) => trim((string) $v) ?: null),
        'div' => $val('division', fn ($v) => trim((string) $v) ?: null),
        'r1'  => $val('rfid1', fn ($v) => normalize_rfid((string) $v) ?: null),
        'r2'  => $val('rfid2', fn ($v) => normalize_rfid((string) $v) ?: null),
        'act' => array_key_exists('is_active', $body) ? (int) (bool) $body['is_active'] : (int) $member['is_active'],
        'upd' => $now, 'id' => $id, 'g' => $gid,
    ]);

    // Perubahan kartu otomatis tercatat (immutable)
    foreach (['rfid1', 'rfid2'] as $slot) {
        $oldRfid = normalize_rfid((string) ($member[$slot] ?? ''));
        $newRfid = normalize_rfid((string) ($body[$slot] ?? ''));
        if (array_key_exists($slot, $body) && $oldRfid !== $newRfid) {
            api_record_card_change($gid, $id, (string) $member['name'], $slot, $oldRfid ?: null, $newRfid ?: null,
                'Perubahan melalui API data anggota', $user);
        }
    }

    log_activity('update', 'member', (string) $id, ['fields' => array_keys($body)], $gid);
    json_response('OK', 'Anggota berhasil diperbarui.', api_member_payload(db_one('SELECT * FROM members WHERE id = :id', ['id' => $id])));
}

function api_members_delete(array $user, int $id): void
{
    $member = db_one('SELECT * FROM members WHERE id = :id', ['id' => $id]);
    if (!$member) {
        json_response('NOT_FOUND', 'Anggota tidak ditemukan.', null, 404);
    }
    $gid = (int) $member['group_id'];
    if ($user['role'] !== 'superadmin' && (int) $user['group_id'] !== $gid) {
        json_response('FORBIDDEN', 'Anggota berada di luar group Anda.', null, 403);
    }

    $attCount = (int) db_value('SELECT COUNT(*) FROM attendance WHERE member_id = :m', ['m' => $id]);
    if ($attCount > 0) {
        json_response(
            'IMMUTABLE_DATA',
            'Anggota memiliki riwayat kehadiran dan tidak dapat dihapus. Nonaktifkan saja statusnya.',
            null,
            409
        );
    }

    db()->prepare('DELETE FROM members WHERE id = :id AND group_id = :g')->execute(['id' => $id, 'g' => $gid]);
    log_activity('delete', 'member', (string) $id, ['name' => $member['name']], $gid);
    json_response('OK', 'Anggota "' . $member['name'] . '" berhasil dihapus.', null);
}
