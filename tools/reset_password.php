<?php
/**
 * HadirQu — Tool Reset Password Akun (CLI)
 *
 * Memperbaiki akun yang tidak bisa login (mis. database lama dengan hash
 * password yang salah) untuk MySQL MAUPUN mode demo SQLite.
 *
 * Pemakaian (dari root proyek):
 *
 *   php tools/reset_password.php --list
 *       Menampilkan daftar akun.
 *
 *   php tools/reset_password.php <username> <password_baru>
 *       Mengganti password akun (minimal 8 karakter).
 *       Contoh: php tools/reset_password.php superadmin super123
 *               php tools/reset_password.php admin.demo admin123
 *
 * Pada Windows/XAMPP:
 *   C:\xampp\php\php.exe tools\reset_password.php --list
 *
 * Driver database dibaca dari config (DB_DRIVER / env HADIRQU_DB_DRIVER),
 * sama seperti aplikasi.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Tool ini hanya dapat dijalankan dari terminal (CLI).\n");
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$argvCopy = $argv ?? [];

if (count($argvCopy) === 2 && $argvCopy[1] === '--list') {
    echo "Daftar akun (driver: " . DB_DRIVER . "):\n";
    foreach (db_all('SELECT id, username, name, role, group_id, is_active FROM users ORDER BY id') as $u) {
        printf(
            "  #%d  %-14s  %-20s  role=%-10s  group=%s  aktif=%d\n",
            $u['id'], $u['username'], $u['name'], $u['role'],
            $u['group_id'] ?? '-', (int) $u['is_active']
        );
    }
    exit(0);
}

if (count($argvCopy) !== 3) {
    echo "Pemakaian:\n";
    echo "  php tools/reset_password.php --list\n";
    echo "  php tools/reset_password.php <username> <password_baru>\n";
    echo "Contoh: php tools/reset_password.php superadmin super123\n";
    exit(1);
}

$username = trim($argvCopy[1]);
$password = (string) $argvCopy[2];

if (mb_strlen($password) < 8) {
    echo "[GAGAL] Password baru minimal 8 karakter.\n";
    exit(1);
}

$user = db_one('SELECT * FROM users WHERE username = :u', ['u' => $username]);
if (!$user) {
    echo "[GAGAL] Akun \"$username\" tidak ditemukan. Jalankan --list untuk melihat daftar akun.\n";
    exit(1);
}

db()->prepare('UPDATE users SET password_hash = :p, updated_at = :t WHERE id = :id')
    ->execute([
        'p'   => password_hash($password, PASSWORD_DEFAULT),
        't'   => date('Y-m-d H:i:s'),
        'id'  => $user['id'],
    ]);

// Verifikasi round-trip
$cek = db_one('SELECT password_hash FROM users WHERE id = :id', ['id' => $user['id']]);
if (!password_verify($password, $cek['password_hash'])) {
    echo "[GAGAL] Verifikasi password setelah penyimpanan tidak konsisten.\n";
    exit(1);
}

echo "[OK] Password akun \"$username\" berhasil diganti. Silakan login kembali.\n";
exit(0);
