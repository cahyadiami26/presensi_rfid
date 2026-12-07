<?php
/**
 * HadirQu — Autentikasi & Otorisasi (session + role)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/activity_log.php';

/* ================================================================== */
/* Bootstrap Session                                                   */
/* ================================================================== */

if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ================================================================== */
/* Info User Login                                                     */
/* ================================================================== */

/**
 * Data user yang sedang login, atau null.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']);
}

function is_superadmin(): bool
{
    return (current_user()['role'] ?? '') === 'superadmin';
}

/**
 * ID group milik user login (null untuk superadmin).
 */
function current_group_id(): ?int
{
    $gid = current_user()['group_id'] ?? null;
    return $gid !== null ? (int) $gid : null;
}

function current_group_name(): string
{
    return current_user()['group_name'] ?? '';
}

/* ================================================================== */
/* Guard Halaman                                                       */
/* ================================================================== */

/**
 * Wajib login — jika tidak, redirect ke halaman login.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        flash('info', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
        redirect('login.php');
    }
}

/**
 * Wajib login dengan role tertentu: require_role('superadmin') atau
 * require_role('superadmin', 'admin').
 */
function require_role(string ...$roles): void
{
    require_login();
    if (!in_array(current_user()['role'], $roles, true)) {
        flash('error', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        redirect('dashboard.php');
    }
}

/* ================================================================== */
/* Proses Login / Logout                                               */
/* ================================================================== */

/**
 * Coba login dengan username & password. Berhasil -> true.
 */
function attempt_login(string $username, string $password): bool
{
    $user = db_one(
        'SELECT * FROM users WHERE username = :u AND is_active = 1',
        ['u' => $username]
    );

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);

    // Nama group (jika admin group)
    $groupName = '';
    if ($user['group_id'] !== null) {
        $group = db_one('SELECT name FROM app_groups WHERE id = :g', ['g' => $user['group_id']]);
        $groupName = $group['name'] ?? '';
    }

    $_SESSION['user'] = [
        'id'          => (int) $user['id'],
        'group_id'    => $user['group_id'] !== null ? (int) $user['group_id'] : null,
        'username'    => $user['username'],
        'name'        => $user['name'],
        'email'       => $user['email'],
        'phone'       => $user['phone'],
        'role'        => $user['role'],
        'group_name'  => $groupName,
    ];

    // Perbarui last_login (tanpa ON UPDATE agar kompatibel lintas DB)
    db()->prepare('UPDATE users SET last_login = :t WHERE id = :id')
        ->execute(['t' => date('Y-m-d H:i:s'), 'id' => $user['id']]);

    // Catat log aktivitas
    log_activity('login', 'user', (string) $user['id'], [
        'username' => $user['username'],
        'role'     => $user['role'],
    ]);

    return true;
}

/**
 * Logout: catat log lalu hancurkan sesi.
 */
function logout(): void
{
    if (is_logged_in()) {
        log_activity('logout', 'user', (string) current_user()['id'], [
            'username' => current_user()['username'],
        ]);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
