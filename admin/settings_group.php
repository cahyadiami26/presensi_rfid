<?php
/**
 * HadirQu — Admin Group: Pengaturan Data Group (nama, alamat, telp, logo)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$gid   = current_group_id();
$group = db_one('SELECT * FROM app_groups WHERE id = :g', ['g' => $gid]);
if (!$group) {
    flash('error', 'Data group tidak ditemukan.');
    redirect('dashboard.php');
}

$errors = [];
$old    = $group;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Sesi kedaluwarsa, silakan muat ulang halaman.';
    } else {
        $old = [
            'name'    => trim($_POST['name'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
            'phone'   => trim($_POST['phone'] ?? ''),
            'email'   => trim($_POST['email'] ?? ''),
        ];

        if ($old['name'] === '') {
            $errors[] = 'Nama group wajib diisi.';
        } elseif (mb_strlen($old['name']) > 100) {
            $errors[] = 'Nama group maksimal 100 karakter.';
        }
        if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }

        $logoPath = $group['logo'];
        if (!empty($_FILES['logo']['name'])) {
            $uploaded = upload_image($_FILES['logo'], 'logo');
            if ($uploaded === null) {
                $errors[] = 'Logo gagal diunggah. Gunakan gambar JPG/PNG/WebP maksimal 2 MB.';
            } else {
                $logoPath = $uploaded;
            }
        }
        if (isset($_POST['remove_logo'])) {
            $logoPath = null;
        }

        if (!$errors) {
            db()->prepare(
                'UPDATE app_groups SET name = :name, address = :address, phone = :phone,
                 email = :email, logo = :logo, updated_at = :upd WHERE id = :id'
            )->execute([
                'name' => $old['name'], 'address' => $old['address'] ?: null,
                'phone' => $old['phone'] ?: null, 'email' => $old['email'] ?: null,
                'logo' => $logoPath, 'upd' => date('Y-m-d H:i:s'), 'id' => $gid,
            ]);
            log_activity('update', 'group', (string) $gid, [
                'bagian' => 'pengaturan_group',
                'before' => ['name' => $group['name'], 'phone' => $group['phone']],
                'after'  => ['name' => $old['name'], 'phone' => $old['phone']],
            ]);
            flash('success', 'Pengaturan group berhasil diperbarui.');
            redirect('admin/settings_group.php');
        }
    }
}

$pageTitle  = 'Pengaturan Group';
$activeMenu = 'settings';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Pengaturan Group</h1>
        <p>Ubah identitas group Anda: nama, alamat, nomor telepon, dan logo.</p>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <span class="alert-icon"><?= icon('alert-triangle') ?></span>
        <span>
            <strong>Perhatian:</strong><br>
            <?php foreach ($errors as $err): ?> &bull; <?= e($err) ?><br><?php endforeach; ?>
        </span>
    </div>
<?php endif; ?>

<div class="grid grid-2-1">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Identitas Group</h2>
                <p class="card-subtitle">Informasi yang tampil pada laporan &amp; notifikasi</p>
            </div>
        </div>
        <div class="card-body">
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="name">Nama Group <span class="req">*</span></label>
                    <input class="form-control" type="text" id="name" name="name" maxlength="100"
                           value="<?= e($old['name']) ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="address">Alamat</label>
                    <input class="form-control" type="text" id="address" name="address" maxlength="255"
                           placeholder="Alamat lengkap group" value="<?= e($old['address'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="phone">Nomor Telepon</label>
                        <input class="form-control" type="text" id="phone" name="phone" maxlength="30"
                               placeholder="0721-xxxxxxx" value="<?= e($old['phone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control" type="email" id="email" name="email" maxlength="100"
                               placeholder="info@contoh.co.id" value="<?= e($old['email'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="logo">Logo Group</label>
                    <input class="form-control" type="file" id="logo" name="logo" accept=".jpg,.jpeg,.png,.webp">
                    <span class="form-help">JPG/PNG/WebP, maksimal 2 MB.</span>
                    <?php if (!empty($group['logo'])): ?>
                        <div class="flex" style="margin-top:10px">
                            <img src="<?= UPLOAD_URL . e($group['logo']) ?>" alt="logo"
                                 style="height:52px;border-radius:8px;border:1px solid var(--line)">
                            <label class="flex" style="gap:6px;font-size:12.5px;color:var(--muted)">
                                <input type="checkbox" name="remove_logo" value="1"> Hapus logo
                            </label>
                        </div>
                    <?php endif; ?>
                </div>

                <button class="btn btn-primary" type="submit">
                    <?= icon('check-circle', 16) ?> Simpan Perubahan
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Informasi Sistem</h2>
                <p class="card-subtitle">Dikelola oleh superadmin</p>
            </div>
        </div>
        <div class="card-body">
            <dl class="info-list">
                <dt>Jam Masuk</dt>
                <dd><?= e(jam_indo($group['jam_masuk'], true)) ?></dd>
                <dt>Jam Pulang</dt>
                <dd><?= e(jam_indo($group['jam_pulang'], true)) ?></dd>
                <dt>Toleransi Terlambat</dt>
                <dd><?= (int) $group['toleransi_terlambat'] ?> menit</dd>
                <dt>Status Group</dt>
                <dd>
                    <?= $group['is_active']
                        ? '<span class="badge badge-success">Aktif</span>'
                        : '<span class="badge badge-secondary">Nonaktif</span>' ?>
                </dd>
                <dt>Terdaftar</dt>
                <dd><?= e(datetime_indo($group['created_at'])) ?></dd>
            </dl>
            <p class="chart-legend-note">
                Perubahan jam kerja &amp; toleransi dilakukan oleh superadmin
                karena memengaruhi aturan status kehadiran seluruh sistem.
            </p>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
