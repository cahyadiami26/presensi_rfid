<?php
/**
 * HadirQu — Superadmin: Form Admin Group (tambah / ubah)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

$id     = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;
$admin  = null;

if ($isEdit) {
    $admin = db_one("SELECT * FROM users WHERE id = :id AND role = 'admin'", ['id' => $id]);
    if (!$admin) {
        flash('error', 'Akun admin tidak ditemukan.');
        redirect('superadmin/admins.php');
    }
}

$allGroups = db_all('SELECT id, name FROM app_groups WHERE is_active = 1 ORDER BY name');

$errors = [];
$old    = $admin ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Sesi kedaluwarsa, silakan muat ulang halaman.';
    } else {
        $old = [
            'id'         => $id,
            'group_id'   => (int) ($_POST['group_id'] ?? 0),
            'username'   => trim($_POST['username'] ?? ''),
            'name'       => trim($_POST['name'] ?? ''),
            'email'      => trim($_POST['email'] ?? ''),
            'phone'      => trim($_POST['phone'] ?? ''),
            'password'   => $_POST['password'] ?? '',
            'is_active'  => isset($_POST['is_active']) ? 1 : 0,
        ];

        if ($old['group_id'] <= 0) {
            $errors[] = 'Group tujuan wajib dipilih.';
        } else {
            $groupExists = db_one('SELECT id FROM app_groups WHERE id = :g', ['g' => $old['group_id']]);
            if (!$groupExists) {
                $errors[] = 'Group tujuan tidak ditemukan. Silakan pilih group lain.';
            }
        }
        if ($old['username'] === '') {
            $errors[] = 'Username wajib diisi.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $old['username'])) {
            $errors[] = 'Username 3–50 karakter (huruf, angka, titik, strip, underscore).';
        }
        if ($old['name'] === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        }
        if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }
        if (!$isEdit && strlen($old['password']) < 6) {
            $errors[] = 'Password minimal 6 karakter.';
        } elseif ($isEdit && $old['password'] !== '' && strlen($old['password']) < 6) {
            $errors[] = 'Password baru minimal 6 karakter (atau kosongkan untuk mempertahankan password lama).';
        }

        // Unik username
        if ($old['username'] !== '') {
            $dup = db_one(
                'SELECT id FROM users WHERE username = :u AND id <> :id',
                ['u' => $old['username'], 'id' => $id]
            );
            if ($dup) {
                $errors[] = 'Username "' . $old['username'] . '" sudah digunakan.';
            }
        }

        if (!$errors) {
            $now = date('Y-m-d H:i:s');
            if ($isEdit) {
                $sql = 'UPDATE users SET group_id = :g, username = :u, name = :n, email = :e,
                        phone = :p, is_active = :act, updated_at = :upd';
                $params = [
                    'g' => $old['group_id'], 'u' => $old['username'], 'n' => $old['name'],
                    'e' => $old['email'] ?: null, 'p' => $old['phone'] ?: null,
                    'act' => $old['is_active'], 'upd' => $now, 'id' => $id,
                ];
                if ($old['password'] !== '') {
                    $sql .= ', password_hash = :ph';
                    $params['ph'] = password_hash($old['password'], PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id = :id';
                db()->prepare($sql)->execute($params);
                log_activity('update', 'user', (string) $id, [
                    'username' => $old['username'],
                    'before' => ['username' => $admin['username'], 'group_id' => $admin['group_id'], 'is_active' => (int) $admin['is_active']],
                    'after'  => ['username' => $old['username'], 'group_id' => $old['group_id'], 'is_active' => $old['is_active']],
                ]);
                flash('success', 'Akun admin "' . $old['username'] . '" berhasil diperbarui.');
            } else {
                db()->prepare(
                    'INSERT INTO users (group_id, username, password_hash, name, email, phone, role,
                     api_token, is_active, created_at, updated_at)
                     VALUES (:g, :u, :ph, :n, :e, :p, \'admin\', :tok, :act, :crt, :upd)'
                )->execute([
                    'g' => $old['group_id'], 'u' => $old['username'],
                    'ph' => password_hash($old['password'], PASSWORD_DEFAULT),
                    'n' => $old['name'], 'e' => $old['email'] ?: null, 'p' => $old['phone'] ?: null,
                    'tok' => generate_api_token(), 'act' => $old['is_active'],
                    'crt' => $now, 'upd' => $now,
                ]);
                $newId = (int) db_value('SELECT MAX(id) FROM users');
                log_activity('create', 'user', (string) $newId, [
                    'username' => $old['username'],
                    'role' => 'admin',
                    'group_id' => $old['group_id'],
                ]);
                flash('success', 'Akun admin "' . $old['username'] . '" berhasil ditambahkan.');
            }
            redirect('superadmin/admins.php');
        }
    }
}

$pageTitle  = $isEdit ? 'Ubah Admin Group' : 'Tambah Admin Group';
$activeMenu = 'admins';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Admin Group' : 'Tambah Admin Group' ?></h1>
        <p><?= $isEdit
            ? 'Perbarui data akun admin group.'
            : 'Buat akun pengelola baru untuk sebuah group.' ?></p>
    </div>
    <a class="btn btn-outline" href="<?= BASE_URL ?>superadmin/admins.php">&larr; Kembali</a>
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
        <form method="post">
            <?= csrf_field() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $id ?>">
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="name">Nama Lengkap <span class="req">*</span></label>
                    <input class="form-control" type="text" id="name" name="name" maxlength="100"
                           placeholder="Nama lengkap" value="<?= e($old['name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="group_id">Group <span class="req">*</span></label>
                    <select class="form-select" id="group_id" name="group_id" required>
                        <option value="0">— Pilih Group —</option>
                        <?php foreach ($allGroups as $g): ?>
                            <option value="<?= (int) $g['id'] ?>"
                                <?= (int) ($old['group_id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>>
                                <?= e($g['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="username">Username <span class="req">*</span></label>
                    <input class="form-control" type="text" id="username" name="username" maxlength="50"
                           placeholder="contoh: admin.sekolah" value="<?= e($old['username'] ?? '') ?>" required>
                    <span class="form-help">3–50 karakter: huruf, angka, titik, strip, underscore.</span>
                </div>
                <div class="form-group">
                    <label class="form-label" for="password">
                        Password <?= $isEdit ? '(kosongkan jika tidak diubah)' : '<span class="req">*</span>' ?>
                    </label>
                    <div class="input-group">
                        <input class="form-control" type="password" id="password" name="password"
                               placeholder="<?= $isEdit ? 'Password baru (opsional)' : 'Minimal 6 karakter' ?>"
                               <?= $isEdit ? '' : 'required' ?>>
                        <button class="input-group-btn" type="button" data-toggle-password="password" aria-label="Tampilkan password">
                            <?= icon('eye', 18) ?>
                        </button>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" maxlength="100"
                           placeholder="admin@contoh.co.id" value="<?= e($old['email'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="phone">Nomor Telepon</label>
                    <input class="form-control" type="text" id="phone" name="phone" maxlength="30"
                           placeholder="0812xxxxxxx" value="<?= e($old['phone'] ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <label class="flex" style="gap:8px">
                    <input type="checkbox" name="is_active" value="1"
                        <?= ($old['is_active'] ?? 1) ? 'checked' : '' ?>>
                    <span>Akun aktif (dapat digunakan untuk login)</span>
                </label>
            </div>

            <div class="flex" style="margin-top:8px">
                <button class="btn btn-primary" type="submit">
                    <?= icon('check-circle', 16) ?> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Admin' ?>
                </button>
                <a class="btn btn-outline" href="<?= BASE_URL ?>superadmin/admins.php">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
