<?php
/**
 * HadirQu — API v1: Group
 *
 * GET    /api/v1/groups        superadmin: semua | admin: group sendiri
 * POST   /api/v1/groups        superadmin
 * GET    /api/v1/groups/{id}   superadmin | admin (group sendiri)
 * PUT    /api/v1/groups/{id}   superadmin: semua field | admin: identitas group sendiri
 * DELETE /api/v1/groups/{id}   superadmin (ditolak bila masih ada riwayat kehadiran)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

function api_group_payload(array $g): array
{
    return [
        'id'                   => (int) $g['id'],
        'name'                 => $g['name'],
        'address'              => $g['address'],
        'phone'                => $g['phone'],
        'email'                => $g['email'],
        'logo'                 => $g['logo'],
        'jam_masuk'            => $g['jam_masuk'],
        'jam_pulang'           => $g['jam_pulang'],
        'toleransi_terlambat'  => (int) $g['toleransi_terlambat'],
        'is_active'            => (int) $g['is_active'],
    ];
}

function api_groups_list(array $user): void
{
    if ($user['role'] === 'superadmin') {
        $rows = db_all('SELECT * FROM app_groups ORDER BY name');
    } else {
        $rows = db_all('SELECT * FROM app_groups WHERE id = :g', ['g' => $user['group_id']]);
    }
    json_response('OK', 'Daftar group.', ['groups' => array_map('api_group_payload', $rows)]);
}

function api_groups_get(array $user, int $id): void
{
    $group = db_one('SELECT * FROM app_groups WHERE id = :id', ['id' => $id]);
    if (!$group) {
        json_response('NOT_FOUND', 'Group tidak ditemukan.', null, 404);
    }
    if ($user['role'] !== 'superadmin' && (int) $user['group_id'] !== $id) {
        json_response('FORBIDDEN', 'Anda hanya dapat mengakses group sendiri.', null, 403);
    }
    json_response('OK', 'Detail group.', api_group_payload($group));
}

function api_groups_create(array $user): void
{
    if ($user['role'] !== 'superadmin') {
        json_response('FORBIDDEN', 'Hanya superadmin yang dapat menambah group.', null, 403);
    }
    $body = json_request_body();
    $name = trim((string) ($body['name'] ?? ''));
    if ($name === '') {
        json_response('VALIDATION_ERROR', 'Nama group wajib diisi.', null, 422);
    }
    if (mb_strlen($name) > 100) {
        json_response('VALIDATION_ERROR', 'Nama group maksimal 100 karakter.', null, 422);
    }

    $now = date('Y-m-d H:i:s');
    db()->prepare(
        'INSERT INTO app_groups (name, address, phone, email, jam_masuk, jam_pulang, toleransi_terlambat, is_active, created_at, updated_at)
         VALUES (:n, :a, :p, :e, :jm, :jp, :tol, :act, :crt, :upd)'
    )->execute([
        'n'   => $name,
        'a'   => trim((string) ($body['address'] ?? '')) ?: null,
        'p'   => trim((string) ($body['phone'] ?? '')) ?: null,
        'e'   => trim((string) ($body['email'] ?? '')) ?: null,
        'jm'  => api_valid_time($body['jam_masuk'] ?? '08:00:00', '08:00:00'),
        'jp'  => api_valid_time($body['jam_pulang'] ?? '17:00:00', '17:00:00'),
        'tol' => max(0, (int) ($body['toleransi_terlambat'] ?? 15)),
        'act' => isset($body['is_active']) ? (int) (bool) $body['is_active'] : 1,
        'crt' => $now, 'upd' => $now,
    ]);
    $id = (int) db()->lastInsertId();

    log_activity('create', 'group', (string) $id, ['name' => $name]);
    json_response('CREATED', 'Group berhasil dibuat.', api_group_payload(db_one('SELECT * FROM app_groups WHERE id = :id', ['id' => $id])), 201);
}

function api_groups_update(array $user, int $id): void
{
    $group = db_one('SELECT * FROM app_groups WHERE id = :id', ['id' => $id]);
    if (!$group) {
        json_response('NOT_FOUND', 'Group tidak ditemukan.', null, 404);
    }

    $body = json_request_body();
    $isSuper = $user['role'] === 'superadmin';

    if (!$isSuper) {
        // Admin hanya boleh memperbarui identitas group sendiri
        if ((int) $user['group_id'] !== $id) {
            json_response('FORBIDDEN', 'Anda hanya dapat mengubah group sendiri.', null, 403);
        }
        $allowed = ['name', 'address', 'phone', 'email'];
        $body = array_intersect_key($body, array_flip($allowed));
    }

    $fields = [];
    $params = ['id' => $id];
    $map = [
        'name'                => fn ($v) => trim((string) $v),
        'address'             => fn ($v) => trim((string) $v) ?: null,
        'phone'               => fn ($v) => trim((string) $v) ?: null,
        'email'               => fn ($v) => trim((string) $v) ?: null,
        'logo'                => fn ($v) => trim((string) $v) ?: null,
        'jam_masuk'           => fn ($v) => api_valid_time($v, '08:00:00'),
        'jam_pulang'          => fn ($v) => api_valid_time($v, '17:00:00'),
        'toleransi_terlambat' => fn ($v) => max(0, (int) $v),
        'is_active'           => fn ($v) => (int) (bool) $v,
    ];
    foreach ($map as $key => $cast) {
        if (array_key_exists($key, $body)) {
            $fields[] = "$key = :$key";
            $params[$key] = $cast($body[$key]);
        }
    }
    if (isset($params['name']) && $params['name'] === '') {
        json_response('VALIDATION_ERROR', 'Nama group wajib diisi.', null, 422);
    }
    if (!$fields) {
        json_response('VALIDATION_ERROR', 'Tidak ada field yang dapat diperbarui.', null, 422);
    }

    $fields[] = 'updated_at = :upd';
    $params['upd'] = date('Y-m-d H:i:s');
    db()->prepare('UPDATE app_groups SET ' . implode(', ', $fields) . ' WHERE id = :id')->execute($params);

    log_activity('update', 'group', (string) $id, ['fields' => array_keys($body)]);
    json_response('OK', 'Group berhasil diperbarui.', api_group_payload(db_one('SELECT * FROM app_groups WHERE id = :id', ['id' => $id])));
}

function api_groups_delete(array $user, int $id): void
{
    if ($user['role'] !== 'superadmin') {
        json_response('FORBIDDEN', 'Hanya superadmin yang dapat menghapus group.', null, 403);
    }
    $group = db_one('SELECT * FROM app_groups WHERE id = :id', ['id' => $id]);
    if (!$group) {
        json_response('NOT_FOUND', 'Group tidak ditemukan.', null, 404);
    }

    // Data kehadiran immutable — group ber-riwayat tidak boleh terhapus (cascade)
    $attCount = (int) db_value('SELECT COUNT(*) FROM attendance WHERE group_id = :g', ['g' => $id]);
    if ($attCount > 0) {
        json_response(
            'IMMUTABLE_DATA',
            'Group memiliki ' . $attCount . ' riwayat kehadiran dan tidak dapat dihapus demi menjaga data historis. Nonaktifkan saja group tersebut.',
            null,
            409
        );
    }

    db()->prepare('DELETE FROM app_groups WHERE id = :id')->execute(['id' => $id]);
    log_activity('delete', 'group', (string) $id, ['name' => $group['name']]);
    json_response('OK', 'Group "' . $group['name'] . '" berhasil dihapus.', null);
}

/**
 * Normalisasi input jam "HH:MM" / "HH:MM:SS" -> "HH:MM:SS".
 */
function api_valid_time($value, string $fallback): string
{
    $v = trim((string) $value);
    if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v)) {
        return strlen($v) === 5 ? $v . ':00' : $v;
    }
    return $fallback;
}
