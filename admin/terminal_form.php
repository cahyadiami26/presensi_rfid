<?php
/**
 * HadirQu — Admin Group: Form Terminal Presensi (tambah / ubah)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$gid = current_group_id();

$id     = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;
$terminal = null;

if ($isEdit) {
    $terminal = db_one('SELECT * FROM terminals WHERE id = :id AND group_id = :g', ['id' => $id, 'g' => $gid]);
    if (!$terminal) {
        flash('error', 'Terminal tidak ditemukan.');
        redirect('admin/terminals.php');
    }
}

$errors = [];
$old    = $terminal ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Sesi kedaluwarsa, silakan muat ulang halaman.';
    } else {
        $old = [
            'id'           => $id,
            'hwid'         => strtoupper(trim($_POST['hwid'] ?? '')),
            'name'         => trim($_POST['name'] ?? ''),
            'location'     => trim($_POST['location'] ?? ''),
            'ip_address'   => trim($_POST['ip_address'] ?? ''),
            'firmware_ver' => trim($_POST['firmware_ver'] ?? ''),
            'is_active'    => isset($_POST['is_active']) ? 1 : 0,
        ];

        if ($old['hwid'] === '') {
            $errors[] = 'HWID wajib diisi.';
        } elseif (!preg_match('/^[0-9A-F]{4}$/', $old['hwid'])) {
            $errors[] = 'HWID harus 4 digit heksadesimal (contoh: A1B2) — sesuai yang di-set di firmware terminal.';
        }
        if ($old['name'] === '') {
            $errors[] = 'Nama terminal wajib diisi.';
        } elseif (mb_strlen($old['name']) > 100) {
            $errors[] = 'Nama terminal maksimal 100 karakter.';
        }

        // HWID unik global (menyebar ke seluruh group pada sistem)
        if ($old['hwid'] !== '') {
            $dup = db_one('SELECT id, name FROM terminals WHERE hwid = :h AND id <> :id', ['h' => $old['hwid'], 'id' => $id]);
            if ($dup) {
                $errors[] = 'HWID ' . $old['hwid'] . ' sudah terdaftar pada terminal "' . $dup['name'] . '".';
            }
        }

        if (!$errors) {
            $now = date('Y-m-d H:i:s');
            if ($isEdit) {
                db()->prepare(
                    'UPDATE terminals SET hwid = :h, name = :n, location = :l, ip_address = :ip,
                     firmware_ver = :fw, is_active = :act, updated_at = :upd
                     WHERE id = :id AND group_id = :g'
                )->execute([
                    'h' => $old['hwid'], 'n' => $old['name'], 'l' => $old['location'] ?: null,
                    'ip' => $old['ip_address'] ?: null, 'fw' => $old['firmware_ver'] ?: null,
                    'act' => $old['is_active'], 'upd' => $now, 'id' => $id, 'g' => $gid,
                ]);
                log_activity('update', 'terminal', (string) $id, [
                    'hwid' => $old['hwid'],
                    'before' => ['hwid' => $terminal['hwid'], 'name' => $terminal['name'], 'is_active' => (int) $terminal['is_active']],
                    'after'  => ['hwid' => $old['hwid'], 'name' => $old['name'], 'is_active' => $old['is_active']],
                ]);
                flash('success', 'Terminal "' . $old['name'] . '" berhasil diperbarui.');
            } else {
                db()->prepare(
                    'INSERT INTO terminals (group_id, hwid, name, location, ip_address, firmware_ver,
                     is_active, created_at, updated_at)
                     VALUES (:g, :h, :n, :l, :ip, :fw, :act, :crt, :upd)'
                )->execute([
                    'g' => $gid, 'h' => $old['hwid'], 'n' => $old['name'],
                    'l' => $old['location'] ?: null, 'ip' => $old['ip_address'] ?: null,
                    'fw' => $old['firmware_ver'] ?: null, 'act' => $old['is_active'],
                    'crt' => $now, 'upd' => $now,
                ]);
                $newId = (int) db_value('SELECT MAX(id) FROM terminals');
                log_activity('create', 'terminal', (string) $newId, [
                    'hwid' => $old['hwid'], 'name' => $old['name'],
                ]);
                flash('success', 'Terminal "' . $old['name'] . '" (HWID ' . $old['hwid'] . ') berhasil didaftarkan.');
            }
            redirect('admin/terminals.php');
        }
    }
}

$pageTitle  = $isEdit ? 'Ubah Terminal' : 'Tambah Terminal';
$activeMenu = 'terminals';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Terminal' : 'Tambah Terminal' ?></h1>
        <p>Daftarkan perangkat terminal presensi agar dapat mengirim data tap ke server.</p>
    </div>
    <a class="btn btn-outline" href="<?= BASE_URL ?>admin/terminals.php">&larr; Kembali</a>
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
                    <label class="form-label" for="hwid">HWID <span class="req">*</span></label>
                    <input class="form-control" type="text" id="hwid" name="hwid" maxlength="4"
                           placeholder="A1B2" style="text-transform:uppercase;letter-spacing:2px"
                           value="<?= e($old['hwid'] ?? '') ?>" required>
                    <span class="form-help">4 digit heksadesimal — harus sama dengan konstanta HWID di firmware ESP32.</span>
                </div>
                <div class="form-group">
                    <label class="form-label" for="name">Nama Terminal <span class="req">*</span></label>
                    <input class="form-control" type="text" id="name" name="name" maxlength="100"
                           placeholder="Contoh: Terminal Pintu Utama" value="<?= e($old['name'] ?? '') ?>" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="location">Lokasi</label>
                    <input class="form-control" type="text" id="location" name="location" maxlength="150"
                           placeholder="Contoh: Lobi Utama" value="<?= e($old['location'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="ip_address">Alamat IP (opsional)</label>
                    <input class="form-control" type="text" id="ip_address" name="ip_address" maxlength="45"
                           placeholder="192.168.1.50" value="<?= e($old['ip_address'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="firmware_ver">Versi Firmware</label>
                    <input class="form-control" type="text" id="firmware_ver" name="firmware_ver" maxlength="20"
                           placeholder="1.0.0" value="<?= e($old['firmware_ver'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <label class="flex" style="height:42px;gap:8px">
                        <input type="checkbox" name="is_active" value="1"
                            <?= ($old['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <span>Terminal aktif (dapat mencatat presensi)</span>
                    </label>
                </div>
            </div>

            <div class="alert alert-info" style="margin-top:4px">
                <span class="alert-icon"><?= icon('info') ?></span>
                <span>Terminal yang <strong>nonaktif</strong> tidak akan dilayani server saat mengirim tap —
                gunakan untuk menonaktifkan perangkat sementara tanpa menghapusnya.</span>
            </div>

            <div class="flex" style="margin-top:8px">
                <button class="btn btn-primary" type="submit">
                    <?= icon('check-circle', 16) ?> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Terminal' ?>
                </button>
                <a class="btn btn-outline" href="<?= BASE_URL ?>admin/terminals.php">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
