<?php
/**
 * HadirQu — Halaman Login
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = 'Sesi kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            try {
                $ok = attempt_login($username, $password);
            } catch (Throwable $ex) {
                // DB belum siap / tabel tidak ditemukan — jangan tampilkan fatal error
                $ok = false;
                $error = 'Database belum siap (tabel pengguna tidak ditemukan). '
                    . 'Untuk MySQL: impor database/hadirqu.sql via phpMyAdmin. '
                    . 'Untuk mode demo SQLite: hapus file database/hadirqu.sqlite lalu muat ulang halaman ini. '
                    . 'Jika akun demo tidak bisa masuk, jalankan: php tools/reset_password.php';
            }
            if (empty($error) && $ok) {
                flash('success', 'Selamat datang kembali di HadirQu!');
                redirect('dashboard.php');
            } elseif (empty($error)) {
                $error = 'Username atau password salah, atau akun Anda dinonaktifkan.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/app.css">
</head>
<body>
<div class="auth-wrap">
    <aside class="auth-aside">
        <div class="auth-brand">
            <span class="brand-mark">H</span>
            <span>Hadir<span style="opacity:.8">Qu</span></span>
        </div>
        <h1>Kehadiran Tercatat,<br>Kerja Lebih Tertib.</h1>
        <p>Sistem presensi berbasis kartu RFID dengan terminal ESP32 —
           untuk sekolah, kantor, pabrik, dan institusi Anda.</p>
        <ul class="auth-features">
            <li><span class="tick">✓</span> Multi-group / multi-institusi dalam satu server</li>
            <li><span class="tick">✓</span> Terminal presensi RFID ESP32 + LCD 20×4</li>
            <li><span class="tick">✓</span> Rekap &amp; cetak laporan PDF harian s/d custom</li>
            <li><span class="tick">✓</span> Notifikasi WhatsApp otomatis via Fonnte</li>
        </ul>
    </aside>

    <main class="auth-main">
        <div class="auth-card">
            <h2>Selamat Datang 👋</h2>
            <p class="auth-lead">Masuk ke akun <?= e(APP_NAME) ?> Anda untuk melanjutkan.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error">
                    <span class="alert-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    </span>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <?= flash_render() ?>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="username">Username</label>
                    <input class="form-control" type="text" id="username" name="username"
                           placeholder="Masukkan username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus>
                </div>
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-group">
                        <input class="form-control" type="password" id="password" name="password"
                               placeholder="Masukkan password" required>
                        <button class="input-group-btn" type="button" data-toggle-password="password" aria-label="Tampilkan password">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <button class="btn btn-primary btn-block" type="submit">Masuk</button>
            </form>

            <div class="auth-demo">
                <strong>Akun demo:</strong><br>
                Superadmin → <code>superadmin</code> / <code>superadmin</code><br>
                Admin Group → <code>admin.demo</code> / <code>admin.demo</code>
            </div>
        </div>
    </main>
</div>
</body>
</html>
