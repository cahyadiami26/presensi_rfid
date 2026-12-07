<?php
/**
 * HadirQu — API v1: Terminal Presensi
 *
 * GET    /api/v1/terminals       superadmin (lintas group, ?group_id=) | admin (group sendiri)
 * POST   /api/v1/terminals       admin (group sendiri) | superadmin (wajib group_id)
 * GET    /api/v1/terminals/{id}  detail terminal
 * PUT    /api/v1/terminals/{id}  ubah terminal
 * DELETE /api/v1/terminals/{id}  hapus terminal (snapshot hwid tersimpan di kehadiran)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

function api_terminal_payload(array $t): array
{
    return [
        'id'           => (int) $t['id'],
        'group_id'     => (int) $t['group_id'],
        'hwid'         => $t['hwid'],
        'name'         => $t['name'],
        'location'     => $t['location'],
        'ip_address'   => $t['ip_address'],
        'firmware_ver' => $t['firmware_ver'],
        'last_seen'    => $t['last_seen'],
        'is_active'    => (int) $t['is_active'],
    ];
}

function api_terminals_list(array $user): void
{
    $gid = api_scope_group_id($user, $_GET);
    $sql = 'SELECT * FROM terminals';
    $params = [];
    if ($gid !== null) {
        $sql .= ' WHERE group_id = :g';
        $params['g'] = $gid;
    }
    $sql .= ' ORDER BY name LIMIT 500';
    $rows = db_all($sql, $params);
    json_response('OK', 'Daftar terminal.', ['terminals' => array_map('api_terminal_payload', $rows)]);
}

function api_terminals_get(array $user, int $id): void
{
    $terminal = db_one('SELECT * FROM terminals WHERE id = :id', ['id' => $id]);
    if (!$terminal) {
        json_response('NOT_FOUND', 'Terminal tidak ditemukan.', null, 404);
    }
    $gid = api_scope_group_id($user);
    if ($gid !== null && (int) $terminal['group_id'] !== $gid) {
        json_response('FORBIDDEN', 'Terminal berada di luar group Anda.', null, 403);
    }
    json_response('OK', 'Detail terminal.', api_terminal_payload($terminal));
}

/**
 * Validasi isian terminal.
 *
 * @return array{hwid: string, errors: string[]}
 */
function api_validate_terminal(array $body, ?int $excludeId = null): array
{
    $errors = [];
    $name = trim((string) ($body['name'] ?? ''));
    if ($name === '') {
        $errors[] = 'Nama terminal wajib diisi.';
    } elseif (mb_strlen($name) > 100) {
        $errors[] = 'Nama terminal maksimal 100 karakter.';
    }

    $hwid = strtoupper(trim((string) ($body['hwid'] ?? '')));
    if (!preg_match('/^[0-9A-F]{4}$/', $hwid)) {
        $errors[] = 'HWID harus 4 digit heksadesimal (contoh: A1B2).';
    } else {
        $dup = db_one('SELECT id, name FROM terminals WHERE hwid = :h AND id <> :id', ['h' => $hwid, 'id' => $excludeId ?? 0]);
        if ($dup) {
            $errors[] = 'HWID ' . $hwid . ' sudah terdaftar pada terminal "' . $dup['name'] . '".';
        }
    }
    return ['hwid' => $hwid, 'errors' => $errors];
}

function api_terminals_create(array $user): void
{
    $body = json_request_body();
    $gid  = api_scope_group_id($user, $body);
    if ($gid === null) {
        json_response('VALIDATION_ERROR', 'Superadmin harus menentukan group_id secara eksplisit.', null, 422);
    }
    if (!db_one('SELECT id FROM app_groups WHERE id = :g', ['g' => $gid])) {
        json_response('VALIDATION_ERROR', 'Group tidak ditemukan.', null, 422);
    }

    $v = api_validate_terminal($body);
    if ($v['errors']) {
        json_response('VALIDATION_ERROR', implode(' ', $v['errors']), ['errors' => $v['errors']], 422);
    }

    $now = date('Y-m-d H:i:s');
    db()->prepare(
        'INSERT INTO terminals (group_id, hwid, name, location, is_active, created_at, updated_at)
         VALUES (:g, :h, :n, :l, :act, :crt, :upd)'
    )->execute([
        'g' => $gid, 'h' => $v['hwid'], 'n' => trim((string) $body['name']),
        'l' => trim((string) ($body['location'] ?? '')) ?: null,
        'act' => isset($body['is_active']) ? (int) (bool) $body['is_active'] : 1,
        'crt' => $now, 'upd' => $now,
    ]);
    $id = (int) db()->lastInsertId();

    log_activity('create', 'terminal', (string) $id, ['hwid' => $v['hwid'], 'name' => $body['name']], $gid);
    json_response('CREATED', 'Terminal berhasil dibuat.', api_terminal_payload(db_one('SELECT * FROM terminals WHERE id = :id', ['id' => $id])), 201);
}

function api_terminals_update(array $user, int $id): void
{
    $terminal = db_one('SELECT * FROM terminals WHERE id = :id', ['id' => $id]);
    if (!$terminal) {
        json_response('NOT_FOUND', 'Terminal tidak ditemukan.', null, 404);
    }
    $gid = (int) $terminal['group_id'];
    if ($user['role'] !== 'superadmin' && (int) $user['group_id'] !== $gid) {
        json_response('FORBIDDEN', 'Terminal berada di luar group Anda.', null, 403);
    }

    $body = json_request_body();
    if (isset($body['hwid'])) {
        $v = api_validate_terminal($body + ['name' => $body['name'] ?? $terminal['name']], $id);
    } else {
        $v = api_validate_terminal($body + ['hwid' => $terminal['hwid'], 'name' => $body['name'] ?? $terminal['name']], $id);
    }
    if ($v['errors']) {
        json_response('VALIDATION_ERROR', implode(' ', $v['errors']), ['errors' => $v['errors']], 422);
    }

    $fields = ['hwid = :hwid', 'name = :n', 'updated_at = :upd'];
    $params = ['id' => $id, 'g' => $gid, 'hwid' => $v['hwid'], 'n' => trim((string) ($body['name'] ?? $terminal['name'])), 'upd' => date('Y-m-d H:i:s')];
    if (array_key_exists('location', $body)) {
        $fields[] = 'location = :l';
        $params['l'] = trim((string) $body['location']) ?: null;
    }
    if (array_key_exists('is_active', $body)) {
        $fields[] = 'is_active = :act';
        $params['act'] = (int) (bool) $body['is_active'];
    }

    db()->prepare('UPDATE terminals SET ' . implode(', ', $fields) . ' WHERE id = :id AND group_id = :g')->execute($params);
    log_activity('update', 'terminal', (string) $id, ['hwid' => $v['hwid']], $gid);
    json_response('OK', 'Terminal berhasil diperbarui.', api_terminal_payload(db_one('SELECT * FROM terminals WHERE id = :id', ['id' => $id])));
}

function api_terminals_delete(array $user, int $id): void
{
    $terminal = db_one('SELECT * FROM terminals WHERE id = :id', ['id' => $id]);
    if (!$terminal) {
        json_response('NOT_FOUND', 'Terminal tidak ditemukan.', null, 404);
    }
    $gid = (int) $terminal['group_id'];
    if ($user['role'] !== 'superadmin' && (int) $user['group_id'] !== $gid) {
        json_response('FORBIDDEN', 'Terminal berada di luar group Anda.', null, 403);
    }

    // Aman dihapus: kehadiran menyimpan snapshot hwid sendiri
    db()->prepare('DELETE FROM terminals WHERE id = :id AND group_id = :g')->execute(['id' => $id, 'g' => $gid]);
    log_activity('delete', 'terminal', (string) $id, ['hwid' => $terminal['hwid']], $gid);
    json_response('OK', 'Terminal "' . $terminal['name'] . '" (' . $terminal['hwid'] . ') berhasil dihapus.', null);
}
