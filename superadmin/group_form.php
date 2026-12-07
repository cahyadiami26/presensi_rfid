<?php
/**
 * HadirQu — Superadmin: Form Group (tambah / ubah)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

$id     = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;
$group  = null;

if ($isEdit) {
    $group = db_one('SELECT * FROM app_groups WHERE id = :id', ['id' => $id]);
    if (!$group) {
        flash('error', 'Group tidak ditemukan.');
        redirect('superadmin/groups.php');
    }
}

$errors = [];
$old    = $group ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Sesi kedaluwarsa, silakan muat ulang halaman.';
    } else {
        $old = [
            'id'                   => $id,
            'name'                 => trim($_POST['name'] ?? ''),
            'address'              => trim($_POST['address'] ?? ''),
            'phone'                => trim($_POST['phone'] ?? ''),
            'email'                => trim($_POST['email'] ?? ''),
            'jam_masuk'            => normalize_time($_POST['jam_masuk'] ?? '', '08:00:00'),
            'jam_pulang'           => normalize_time($_POST['jam_pulang'] ?? '', '17:00:00'),
            'toleransi_terlambat'  => (int) ($_POST['toleransi_terlambat'] ?? 15),
            'is_active'            => isset($_POST['is_active']) ? 1 : 0,
        ];

        if ($old['name'] === '') {
            $errors[] = 'Nama group wajib diisi.';
        } elseif (mb_strlen($old['name']) > 100) {
            $errors[] = 'Nama group maksimal 100 karakter.';
        }
        if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }
        if ($old['toleransi_terlambat'] < 0 || $old['toleransi_terlambat'] > 120) {
            $errors[] = 'Toleransi terlambat harus antara 0–120 menit.';
        }

        // Unggah logo (opsional)
        $logoPath = $group['logo'] ?? null;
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
            $now = date('Y-m-d H:i:s');
            if ($isEdit) {
                db()->prepare(
                    'UPDATE app_groups SET name = :name, address = :address, phone = :phone,
                     email = :email, logo = :logo, jam_masuk = :jm, jam_pulang = :jp,
                     toleransi_terlambat = :tol, is_active = :act, updated_at = :upd
                     WHERE id = :id'
                )->execute([
                    'name' => $old['name'], 'address' => $old['address'] ?: null,
                    'phone' => $old['phone'] ?: null, 'email' => $old['email'] ?: null,
                    'logo' => $logoPath, 'jm' => $old['jam_masuk'], 'jp' => $old['jam_pulang'],
                    'tol' => $old['toleransi_terlambat'], 'act' => $old['is_active'],
                    'upd' => $now, 'id' => $id,
                ]);
                log_activity('update', 'group', (string) $id, [
                    'name' => $old['name'],
                    'before' => ['name' => $group['name'], 'is_active' => (int) $group['is_active']],
                    'after'  => ['name' => $old['name'], 'is_active' => $old['is_active']],
                ]);
                flash('success', 'Data group "' . $old['name'] . '" berhasil diperbarui.');
            } else {
                db()->prepare(
                    'INSERT INTO app_groups (name, address, phone, email, logo, jam_masuk, jam_pulang,
                     toleransi_terlambat, is_active, created_at, updated_at)
                     VALUES (:name, :address, :phone, :email, :logo, :jm, :jp, :tol, :act, :crt, :upd)'
                )->execute([
                    'name' => $old['name'], 'address' => $old['address'] ?: null,
                    'phone' => $old['phone'] ?: null, 'email' => $old['email'] ?: null,
                    'logo' => $logoPath, 'jm' => $old['jam_masuk'], 'jp' => $old['jam_pulang'],
                    'tol' => $old['toleransi_terlambat'], 'act' => $old['is_active'],
                    'crt' => $now, 'upd' => $now,
                ]);
                $newId = (int) db_value('SELECT MAX(id) FROM app_groups');
                log_activity('create', 'group', (string) $newId, ['name' => $old['name']]);
                flash('success', 'Group "' . $old['name'] . '" berhasil ditambahkan.');
            }
            redirect('superadmin/groups.php');
        }
    }
}

$pageTitle  = $isEdit ? 'Ubah Group' : 'Tambah Group';
$activeMenu = 'groups';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Group' : 'Tambah Group' ?></h1>
        <p><?= $isEdit
            ? 'Perbarui informasi group / institusi.'
            : 'Daftarkan group / institusi baru ke dalam sistem.' ?></p>
    </div>
    <a class="btn btn-outline" href="<?= BASE_URL ?>superadmin/groups.php">&larr; Kembali</a>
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

<div class="card">
    <div class="card-body">
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $id ?>">
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="name">Nama Group <span class="req">*</span></label>
                    <input class="form-control" type="text" id="name" name="name" maxlength="100"
                           placeholder="Contoh: PT Maju Jaya" value="<?= e($old['name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="phone">Nomor Telepon</label>
                    <input class="form-control" type="text" id="phone" name="phone" maxlength="30"
                           placeholder="0721-555-1234" value="<?= e($old['phone'] ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">Alamat</label>
                <input class="form-control" type="text" id="address" name="address" maxlength="255"
                       placeholder="Alamat lengkap group" value="<?= e($old['address'] ?? '') ?>">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" maxlength="100"
                           placeholder="info@contoh.co.id" value="<?= e($old['email'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="logo">Logo Group</label>
                    <input class="form-control" type="file" id="logo" name="logo" accept=".jpg,.jpeg,.png,.webp">
                    <span class="form-help">JPG/PNG/WebP, maksimal 2 MB.</span>
                    <?php if (!empty($old['logo'] ?? $group['logo'] ?? null)): ?>
                        <div class="flex" style="margin-top:10px">
                            <img src="<?= UPLOAD_URL . e($group['logo']) ?>" alt="logo"
                                 style="height:48px;border-radius:8px;border:1px solid var(--line)">
                            <label class="flex" style="gap:6px;font-size:12.5px;color:var(--muted)">
                                <input type="checkbox" name="remove_logo" value="1"> Hapus logo
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="jam_masuk">Jam Masuk</label>
                    <input class="form-control" type="time" id="jam_masuk" name="jam_masuk"
                           value="<?= e(jam_indo($old['jam_masuk'] ?? '08:00:00')) ?>">
                    <span class="form-help">Batas normal kehadiran masuk.</span>
                </div>
                <div class="form-group">
                    <label class="form-label" for="jam_pulang">Jam Pulang</label>
                    <input class="form-control" type="time" id="jam_pulang" name="jam_pulang"
                           value="<?= e(jam_indo($old['jam_pulang'] ?? '17:00:00')) ?>">
                    <span class="form-help">Batas normal kehadiran pulang.</span>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="toleransi_terlambat">Toleransi Terlambat (menit)</label>
                    <input class="form-control" type="number" id="toleransi_terlambat" name="toleransi_terlambat"
                           min="0" max="120" value="<?= (int) ($old['toleransi_terlambat'] ?? 15) ?>">
                    <span class="form-help">Keterlambatan di bawah toleransi ini masih dihitung hadir.</span>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <label class="flex" style="height:42px;gap:8px">
                        <input type="checkbox" name="is_active" value="1"
                            <?= ($old['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <span>Group aktif</span>
                    </label>
                </div>
            </div>

            <div class="flex" style="margin-top:8px">
                <button class="btn btn-primary" type="submit">
                    <?= icon('check-circle', 16) ?> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Group' ?>
                </button>
                <a class="btn btn-outline" href="<?= BASE_URL ?>superadmin/groups.php">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
