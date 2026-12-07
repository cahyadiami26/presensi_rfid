<?php
/**
 * HadirQu — API v1: Admin Group (akun user role admin)
 *
 * GET    /api/v1/admins        superadmin
 * POST   /api/v1/admins        superadmin
 * GET    /api/v1/admins/{id}   superadmin
 * PUT    /api/v1/admins/{id}   superadmin
 * DELETE /api/v1/admins/{id}   superadmin (tidak boleh menghapus diri sendiri)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

function api_admin_payload(array $u): array
{
    return [
        'id'        => (int) $u['id'],
        'username'  => $u['username'],
        'name'      => $u['name'],
        'email'     => $u['email'],
        'phone'     => $u['phone'],
        'role'      => $u['role'],
        'group_id'  => $u['group_id'] !== null ? (int) $u['group_id'] : null,
        'is_active' => (int) $u['is_active'],
        'created_at'=> $u['created_at'] ?? null,
    ];
}

function api_require_superadmin(array $user): void
{
    if ($user['role'] !== 'superadmin') {
        json_response('FORBIDDEN', 'Hanya superadmin yang dapat mengelola akun admin.', null, 403);
    }
}

function api_admins_list(array $user): void
{
    api_require_superadmin($user);
    $rows = db_all("SELECT * FROM users WHERE role = 'admin' ORDER BY username");
    json_response('OK', 'Daftar admin group.', ['admins' => array_map('api_admin_payload', $rows)]);
}

function api_admins_get(array $user, int $id): void
{
    api_require_superadmin($user);
    $admin = db_one("SELECT * FROM users WHERE id = :id AND role = 'admin'", ['id' => $id]);
    if (!$admin) {
        json_response('NOT_FOUND', 'Akun admin tidak ditemukan.', null, 404);
    }
    json_response('OK', 'Detail admin.', api_admin_payload($admin));
}

function api_admins_create(array $user): void
{
    api_require_superadmin($user);
    $body     = json_request_body();
    $username = trim((string) ($body['username'] ?? ''));
    $name     = trim((string) ($body['name'] ?? ''));
    $email    = trim((string) ($body['email'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    $groupId  = (int) ($body['group_id'] ?? 0);

    if ($username === '' || $name === '') {
        json_response('VALIDATION_ERROR', 'Username dan nama wajib diisi.', null, 422);
    }
    if (!preg_match('/^[a-zA-Z0-9._]{3,50}$/', $username)) {
        json_response('VALIDATION_ERROR', 'Username: 3–50 karakter (huruf, angka, titik, underscore).', null, 422);
    }
    if (db_one('SELECT id FROM users WHERE username = :u', ['u' => $username])) {
        json_response('VALIDATION_ERROR', 'Username "' . $username . '" sudah digunakan.', null, 422);
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_response('VALIDATION_ERROR', 'Format email tidak valid.', null, 422);
    }
    if (mb_strlen($password) < 8) {
        json_response('VALIDATION_ERROR', 'Password minimal 8 karakter.', null, 422);
    }
    $group = db_one('SELECT id, name FROM app_groups WHERE id = :g', ['g' => $groupId]);
    if (!$group) {
        json_response('VALIDATION_ERROR', 'Group tujuan tidak ditemukan.', null, 422);
    }

    db()->prepare(
        'INSERT INTO users (group_id, username, password_hash, name, email, phone, role, is_active, created_at, updated_at)
         VALUES (:g, :u, :p, :n, :e, :ph, \'admin\', :act, :crt, :upd)'
    )->execute([
        'g' => $groupId, 'u' => $username, 'p' => password_hash($password, PASSWORD_DEFAULT),
        'n' => $name, 'e' => $email ?: null, 'ph' => trim((string) ($body['phone'] ?? '')) ?: null,
        'act' => isset($body['is_active']) ? (int) (bool) $body['is_active'] : 1,
        'crt' => date('Y-m-d H:i:s'), 'upd' => date('Y-m-d H:i:s'),
    ]);
    $id = (int) db()->lastInsertId();

    log_activity('create', 'user', (string) $id, ['username' => $username, 'group_id' => $groupId]);
    json_response('CREATED', 'Akun admin "' . $username . '" berhasil dibuat.', api_admin_payload(db_one('SELECT * FROM users WHERE id = :id', ['id' => $id])), 201);
}

function api_admins_update(array $user, int $id): void
{
    api_require_superadmin($user);
    $admin = db_one("SELECT * FROM users WHERE id = :id AND role = 'admin'", ['id' => $id]);
    if (!$admin) {
        json_response('NOT_FOUND', 'Akun admin tidak ditemukan.', null, 404);
    }
    $body = json_request_body();

    if (isset($body['group_id'])) {
        $group = db_one('SELECT id FROM app_groups WHERE id = :g', ['g' => (int) $body['group_id']]);
        if (!$group) {
            json_response('VALIDATION_ERROR', 'Group tujuan tidak ditemukan.', null, 422);
        }
    }
    if (isset($body['username'])) {
        $uname = trim((string) $body['username']);
        if (!preg_match('/^[a-zA-Z0-9._]{3,50}$/', $uname)) {
            json_response('VALIDATION_ERROR', 'Username: 3–50 karakter (huruf, angka, titik, underscore).', null, 422);
        }
        $dup = db_one('SELECT id FROM users WHERE username = :u AND id <> :id', ['u' => $uname, 'id' => $id]);
        if ($dup) {
            json_response('VALIDATION_ERROR', 'Username "' . $uname . '" sudah digunakan.', null, 422);
        }
    }
    if (isset($body['email']) && trim((string) $body['email']) !== '' && !filter_var(trim((string) $body['email']), FILTER_VALIDATE_EMAIL)) {
        json_response('VALIDATION_ERROR', 'Format email tidak valid.', null, 422);
    }
    if (isset($body['password']) && mb_strlen((string) $body['password']) < 8) {
        json_response('VALIDATION_ERROR', 'Password minimal 8 karakter.', null, 422);
    }

    $fields = [];
    $params = ['id' => $id];
    $setters = [
        'username'  => fn ($v) => trim((string) $v),
        'name'      => fn ($v) => trim((string) $v),
        'email'     => fn ($v) => trim((string) $v) ?: null,
        'phone'     => fn ($v) => trim((string) $v) ?: null,
        'group_id'  => fn ($v) => (int) $v,
        'is_active' => fn ($v) => (int) (bool) $v,
    ];
    foreach ($setters as $key => $cast) {
        if (array_key_exists($key, $body)) {
            $fields[] = "$key = :$key";
            $params[$key] = $cast($body[$key]);
        }
    }
    if (isset($body['password'])) {
        $fields[] = 'password_hash = :pw';
        $params['pw'] = password_hash((string) $body['password'], PASSWORD_DEFAULT);
    }
    if (!$fields) {
        json_response('VALIDATION_ERROR', 'Tidak ada field yang dapat diperbarui.', null, 422);
    }
    $fields[] = 'updated_at = :upd';
    $params['upd'] = date('Y-m-d H:i:s');

    db()->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = :id AND role = \'admin\'')->execute($params);
    log_activity('update', 'user', (string) $id, ['fields' => array_keys($body)]);
    json_response('OK', 'Akun admin berhasil diperbarui.', api_admin_payload(db_one('SELECT * FROM users WHERE id = :id', ['id' => $id])));
}

function api_admins_delete(array $user, int $id): void
{
    api_require_superadmin($user);
    if ((int) $user['id'] === $id) {
        json_response('FORBIDDEN', 'Anda tidak dapat menghapus akun Anda sendiri.', null, 403);
    }
    $admin = db_one("SELECT * FROM users WHERE id = :id AND role = 'admin'", ['id' => $id]);
    if (!$admin) {
        json_response('NOT_FOUND', 'Akun admin tidak ditemukan.', null, 404);
    }
    db()->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
    log_activity('delete', 'user', (string) $id, ['username' => $admin['username']]);
    json_response('OK', 'Akun admin "' . $admin['username'] . '" berhasil dihapus.', null);
}
