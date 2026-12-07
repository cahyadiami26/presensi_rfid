<?php
/**
 * HadirQu — API v1: Autentikasi (login / logout / profile)
 *
 * POST /api/v1/auth/login     (publik)  {username, password} -> api_token + profil
 * POST /api/v1/auth/logout    (Bearer)  hapus token sesi
 * GET  /api/v1/auth/profile   (Bearer)  profil user login
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

/**
 * Profil user untuk respons API (tanpa data sensitif).
 */
function api_user_payload(array $user): array
{
    return [
        'id'         => (int) $user['id'],
        'username'   => $user['username'],
        'name'       => $user['name'],
        'email'      => $user['email'],
        'phone'      => $user['phone'],
        'role'       => $user['role'],
        'group_id'   => $user['group_id'] !== null ? (int) $user['group_id'] : null,
        'is_active'  => (int) $user['is_active'],
    ];
}

function api_auth_login(): void
{
    api_rate_limit('login:' . ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 20, 60);

    $body     = json_request_body();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    if ($username === '' || $password === '') {
        json_response('VALIDATION_ERROR', 'Username dan password wajib diisi.', null, 422);
    }

    $user = db_one('SELECT * FROM users WHERE username = :u', ['u' => $username]);
    if (!$user || !password_verify($password, $user['password_hash']) || !(int) $user['is_active']) {
        log_activity('login', 'user', $user['id'] ?? null, ['hasil' => 'gagal', 'via' => 'api']);
        json_response('LOGIN_FAILED', 'Username atau password salah, atau akun dinonaktifkan.', null, 401);
    }

    // Satu token aktif per user — token lama otomatis tidak berlaku
    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE users SET api_token = :t WHERE id = :id')->execute(['t' => $token, 'id' => $user['id']]);
    $user['api_token'] = $token;

    log_activity('login', 'user', $user['id'], ['via' => 'api']);

    json_response('OK', 'Login berhasil.', [
        'api_token' => $token,
        'user'      => api_user_payload($user),
    ]);
}

function api_auth_logout(array $user): void
{
    db()->prepare('UPDATE users SET api_token = NULL WHERE id = :id')->execute(['id' => $user['id']]);
    log_activity('logout', 'user', $user['id'], ['via' => 'api']);
    json_response('OK', 'Logout berhasil. Token dicabut.', null);
}

function api_auth_profile(array $user): void
{
    json_response('OK', 'Profil user.', api_user_payload($user));
}
