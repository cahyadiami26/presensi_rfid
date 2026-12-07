<?php
/**
 * HadirQu — Admin Group: Pengaturan Notifikasi WhatsApp (Fonnte)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/wa.php';
require_role('admin');

$gid    = current_group_id();
$group  = db_one('SELECT * FROM app_groups WHERE id = :g', ['g' => $gid]);
$cfg    = wa_settings_all($gid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash('error', 'Sesi kedaluwarsa, silakan muat ulang halaman.');
        redirect('admin/settings_wa.php');
    }
    $action = $_POST['action'] ?? 'save';

    if ($action === 'test') {
        // Kirim pesan tes — memakai token form (atau token tersimpan bila kosong)
        $phone = trim($_POST['test_phone'] ?? '');
        $token = trim($_POST['fonnte_token'] ?? '');
        if ($token === '') {
            $token = $cfg['fonnte_token'];
        }
        if ($phone === '') {
            flash('error', 'Isi nomor HP tujuan untuk pengiriman tes.');
        } else {
            $msg = wa_template_render($cfg['wa_template_masuk'], [
                'nama'    => '(Uji Coba) ' . (current_user()['name'] ?? ''),
                'tanggal' => tanggal_indo(date('Y-m-d')),
                'jam'     => date('H:i:s'),
                'status'  => 'Hadir',
                'group'   => $group['name'],
            ]);
            $res = wa_send_message($gid, null, $phone, 'wa_template_masuk', $msg, $token);
            if ($res['status'] === 'sent') {
                flash('success', 'Pesan tes berhasil dikirim ke ' . e($phone) . '.');
            } else {
                flash('error', 'Pesan tes gagal dikirim: ' . e(mb_substr($res['response'], 0, 200)));
            }
        }
        redirect('admin/settings_wa.php');
    }

    // Simpan pengaturan
    $values = [
        'wa_enabled'            => isset($_POST['wa_enabled']) ? '1' : '0',
        'wa_template_masuk'     => trim($_POST['wa_template_masuk'] ?? '') ?: WA_DEFAULTS['wa_template_masuk'],
        'wa_template_pulang'    => trim($_POST['wa_template_pulang'] ?? '') ?: WA_DEFAULTS['wa_template_pulang'],
        'wa_template_terlambat' => trim($_POST['wa_template_terlambat'] ?? '') ?: WA_DEFAULTS['wa_template_terlambat'],
    ];
    $token = trim($_POST['fonnte_token'] ?? '');
    if ($token !== '') {
        $values['fonnte_token'] = $token;
    }
    wa_save_settings($gid, $values);
    log_activity('update', 'settings', 'wa:' . $gid, ['keys' => array_keys($values)], $gid);
    flash('success', 'Pengaturan notifikasi WhatsApp berhasil disimpan.');
    redirect('admin/settings_wa.php');
}

$waLogs = db_all(
    'SELECT * FROM wa_notifications WHERE group_id = :g ORDER BY id DESC LIMIT 10',
    ['g' => $gid]
);

$pageTitle  = 'Notifikasi WhatsApp';
$activeMenu = 'settings_wa';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Notifikasi WhatsApp</h1>
        <p>Kirim konfirmasi presensi otomatis ke anggota via <strong>Fonnte</strong> — group
            <strong><?= e($group['name']) ?></strong>.</p>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Pengaturan Fonnte</h2>
            <p class="card-subtitle">Token diperoleh dari dashboard Fonnte (https://fonnte.com).</p>
        </div>
    </div>
    <div class="card-body">
        <form method="post" action="settings_wa.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save">

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Status Notifikasi</label>
                    <label class="switch-label" style="display:flex;align-items:center;gap:10px">
                        <input type="checkbox" name="wa_enabled" value="1" <?= $cfg['wa_enabled'] === '1' ? 'checked' : '' ?>>
                        <span>Aktifkan pengiriman notifikasi WhatsApp</span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="form-label" for="fonnte_token">Token Fonnte</label>
                    <input class="form-control" type="password" id="fonnte_token" name="fonnte_token"
                           value="" autocomplete="off"
                           placeholder="<?= $cfg['fonnte_token'] !== '' ? 'Token tersimpan (' . e(substr($cfg['fonnte_token'], 0, 6) . '…') . ') — kosongkan untuk mempertahankan' : 'Masukkan token Fonnte' ?>">
                    <small class="text-muted">Kosongkan bila tidak ingin mengganti token yang tersimpan.</small>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="wa_template_masuk">Template Pesan — Presensi Masuk</label>
                <textarea class="form-control" id="wa_template_masuk" name="wa_template_masuk" rows="2"><?= e($cfg['wa_template_masuk']) ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label" for="wa_template_terlambat">Template Pesan — Terlambat</label>
                <textarea class="form-control" id="wa_template_terlambat" name="wa_template_terlambat" rows="2"><?= e($cfg['wa_template_terlambat']) ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label" for="wa_template_pulang">Template Pesan — Presensi Pulang</label>
                <textarea class="form-control" id="wa_template_pulang" name="wa_template_pulang" rows="2"><?= e($cfg['wa_template_pulang']) ?></textarea>
                <small class="text-muted">Variabel: <code>{nama}</code> <code>{tanggal}</code> <code>{jam}</code> <code>{status}</code> <code>{group}</code></small>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= icon('save', 16) ?> Simpan Pengaturan</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Kirim Pesan Tes</h2>
            <p class="card-subtitle">Pastikan koneksi & token berfungsi sebelum mengaktifkan notifikasi.</p>
        </div>
    </div>
    <div class="card-body">
        <form method="post" action="settings_wa.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="test">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="test_phone">Nomor HP Tujuan</label>
                    <input class="form-control" type="text" id="test_phone" name="test_phone"
                           placeholder="08xxxxxxxxxx" required>
                </div>
                <div class="form-group form-group-btn">
                    <button class="btn btn-outline-primary" type="submit"><?= icon('send', 16) ?> Kirim Tes</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Log Pengiriman Terakhir</h2>
            <p class="card-subtitle">10 percobaan pengiriman terakhir (append-only).</p>
        </div>
    </div>
    <div class="card-body">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Tujuan</th>
                    <th>Template</th>
                    <th>Status</th>
                    <th>Respons</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$waLogs): ?>
                    <tr><td colspan="5">
                        <div class="table-empty"><?= icon('bell', 40) ?><div>Belum ada pengiriman tercatat.</div></div>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($waLogs as $log): ?>
                    <tr>
                        <td><small><?= e(date('d/m/Y H:i:s', strtotime($log['created_at']))) ?></small></td>
                        <td><?= e($log['phone']) ?></td>
                        <td><small><?= e($log['template'] ?? '-') ?></small></td>
                        <td>
                            <?php if ($log['status'] === 'sent'): ?>
                                <span class="badge badge-success">Terkirim</span>
                            <?php elseif ($log['status'] === 'queued'): ?>
                                <span class="badge badge-info">Antre</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Gagal</span>
                            <?php endif; ?>
                        </td>
                        <td><small class="text-muted"><?= e(mb_substr((string) $log['response'], 0, 80)) ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
