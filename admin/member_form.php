<?php
/**
 * HadirQu — Admin Group: Form Anggota / Karyawan (tambah / ubah)
 *
 * Perubahan rfid1/rfid2 melalui form ini otomatis dicatat ke
 * riwayat perubahan kartu (card_changes) — data kehadiran tidak berubah.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$gid = current_group_id();

$id      = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit  = $id > 0;
$member  = null;

if ($isEdit) {
    $member = db_one('SELECT * FROM members WHERE id = :id AND group_id = :g', ['id' => $id, 'g' => $gid]);
    if (!$member) {
        flash('error', 'Anggota tidak ditemukan.');
        redirect('admin/members.php');
    }
}

$errors = [];
$old    = $member ?? [];

/**
 * Catat perubahan kartu ke card_changes (append-only).
 */
$recordCardChange = function (int $memberId, string $memberName, string $slot, ?string $oldRfid, ?string $newRfid, string $reason) use ($gid): void {
    $u = current_user();
    db()->prepare(
        'INSERT INTO card_changes (group_id, member_id, member_name, slot, old_rfid, new_rfid,
         reason, changed_by, changed_by_name, created_at)
         VALUES (:g, :m, :mn, :s, :o, :n, :r, :cb, :cbn, :crt)'
    )->execute([
        'g' => $gid, 'm' => $memberId, 'mn' => $memberName,
        's' => $slot, 'o' => $oldRfid, 'n' => $newRfid,
        'r' => $reason, 'cb' => $u['id'], 'cbn' => $u['name'],
        'crt' => date('Y-m-d H:i:s'),
    ]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Sesi kedaluwarsa, silakan muat ulang halaman.';
    } else {
        $old = [
            'id'             => $id,
            'employee_code'  => trim($_POST['employee_code'] ?? ''),
            'name'           => trim($_POST['name'] ?? ''),
            'address'        => trim($_POST['address'] ?? ''),
            'phone'          => trim($_POST['phone'] ?? ''),
            'email'          => trim($_POST['email'] ?? ''),
            'position'       => trim($_POST['position'] ?? ''),
            'division'       => trim($_POST['division'] ?? ''),
            'rfid1'          => normalize_rfid($_POST['rfid1'] ?? ''),
            'rfid2'          => normalize_rfid($_POST['rfid2'] ?? ''),
            'is_active'      => isset($_POST['is_active']) ? 1 : 0,
        ];

        if ($old['name'] === '') {
            $errors[] = 'Nama anggota wajib diisi.';
        } elseif (mb_strlen($old['name']) > 100) {
            $errors[] = 'Nama anggota maksimal 100 karakter.';
        }
        if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }
        foreach (['rfid1' => 'RFID 1', 'rfid2' => 'RFID 2'] as $key => $label) {
            if ($old[$key] !== '' && !is_valid_rfid($old[$key])) {
                $errors[] = $label . ' tidak valid: gunakan 4–30 karakter heksadesimal (contoh: 04A1B2C3D4).';
            }
        }
        if ($old['rfid1'] !== '' && $old['rfid1'] === $old['rfid2']) {
            $errors[] = 'RFID 1 dan RFID 2 tidak boleh sama.';
        }

        // Kartu tidak boleh dipakai dua anggota dalam group yang sama
        if (!$errors) {
            foreach (['rfid1', 'rfid2'] as $key) {
                if ($old[$key] === '') {
                    continue;
                }
                $conflict = find_rfid_conflict($gid, $old[$key], $isEdit ? $id : null);
                if ($conflict) {
                    $errors[] = 'Kartu ' . $old[$key] . ' sudah terdaftar pada anggota "'
                        . $conflict['name'] . '" (' . $conflict['slot'] . ').';
                }
            }
        }

        // NIK / kode karyawan unik per group
        if (!$errors && $old['employee_code'] !== '') {
            $dup = db_one(
                'SELECT id FROM members WHERE group_id = :g AND employee_code = :c AND id <> :id',
                ['g' => $gid, 'c' => $old['employee_code'], 'id' => $id]
            );
            if ($dup) {
                $errors[] = 'Kode karyawan "' . $old['employee_code'] . '" sudah digunakan anggota lain.';
            }
        }

        // Foto
        $photoPath = $member['photo'] ?? null;
        if (!empty($_FILES['photo']['name'])) {
            $uploaded = upload_image($_FILES['photo'], 'member');
            if ($uploaded === null) {
                $errors[] = 'Foto gagal diunggah. Gunakan gambar JPG/PNG/WebP maksimal 2 MB.';
            } else {
                $photoPath = $uploaded;
            }
        }
        if (isset($_POST['remove_photo'])) {
            $photoPath = null;
        }

        if (!$errors) {
            $now = date('Y-m-d H:i:s');
            if ($isEdit) {
                db()->prepare(
                    'UPDATE members SET employee_code = :ec, name = :n, address = :a, phone = :p,
                     email = :e, position = :pos, division = :div, rfid1 = :r1, rfid2 = :r2,
                     photo = :ph, is_active = :act, updated_at = :upd
                     WHERE id = :id AND group_id = :g'
                )->execute([
                    'ec' => $old['employee_code'] ?: null, 'n' => $old['name'],
                    'a' => $old['address'] ?: null, 'p' => $old['phone'] ?: null,
                    'e' => $old['email'] ?: null, 'pos' => $old['position'] ?: null,
                    'div' => $old['division'] ?: null, 'r1' => $old['rfid1'] ?: null,
                    'r2' => $old['rfid2'] ?: null, 'ph' => $photoPath,
                    'act' => $old['is_active'], 'upd' => $now, 'id' => $id, 'g' => $gid,
                ]);

                // Perubahan kartu otomatis tercatat (immutable)
                $oldRfid1 = normalize_rfid((string) ($member['rfid1'] ?? ''));
                $oldRfid2 = normalize_rfid((string) ($member['rfid2'] ?? ''));
                if ($oldRfid1 !== $old['rfid1']) {
                    $recordCardChange($id, $old['name'], 'rfid1', $oldRfid1 ?: null, $old['rfid1'] ?: null,
                        'Perubahan melalui form data anggota');
                }
                if ($oldRfid2 !== $old['rfid2']) {
                    $recordCardChange($id, $old['name'], 'rfid2', $oldRfid2 ?: null, $old['rfid2'] ?: null,
                        'Perubahan melalui form data anggota');
                }

                log_activity('update', 'member', (string) $id, [
                    'name'   => $old['name'],
                    'before' => ['rfid1' => $oldRfid1, 'rfid2' => $oldRfid2, 'is_active' => (int) $member['is_active']],
                    'after'  => ['rfid1' => $old['rfid1'], 'rfid2' => $old['rfid2'], 'is_active' => $old['is_active']],
                ]);
                flash('success', 'Data anggota "' . $old['name'] . '" berhasil diperbarui.');
            } else {
                db()->prepare(
                    'INSERT INTO members (group_id, employee_code, name, address, phone, email,
                     position, division, rfid1, rfid2, photo, is_active, created_at, updated_at)
                     VALUES (:g, :ec, :n, :a, :p, :e, :pos, :div, :r1, :r2, :ph, :act, :crt, :upd)'
                )->execute([
                    'g' => $gid, 'ec' => $old['employee_code'] ?: null, 'n' => $old['name'],
                    'a' => $old['address'] ?: null, 'p' => $old['phone'] ?: null,
                    'e' => $old['email'] ?: null, 'pos' => $old['position'] ?: null,
                    'div' => $old['division'] ?: null, 'r1' => $old['rfid1'] ?: null,
                    'r2' => $old['rfid2'] ?: null, 'ph' => $photoPath,
                    'act' => $old['is_active'], 'crt' => $now, 'upd' => $now,
                ]);
                $newId = (int) db_value('SELECT MAX(id) FROM members');

                // Pendaftaran kartu awal juga dicatat sebagai riwayat
                foreach (['rfid1', 'rfid2'] as $key) {
                    if ($old[$key] !== '') {
                        $recordCardChange($newId, $old['name'], $key, null, $old[$key],
                            'Pendaftaran kartu awal');
                    }
                }

                log_activity('create', 'member', (string) $newId, [
                    'name'  => $old['name'],
                    'rfid1' => $old['rfid1'],
                    'rfid2' => $old['rfid2'],
                ]);
                flash('success', 'Anggota "' . $old['name'] . '" berhasil ditambahkan.');
            }
            redirect('admin/members.php');
        }
    }
}

$pageTitle  = $isEdit ? 'Ubah Anggota' : 'Tambah Anggota';
$activeMenu = 'members';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Data Anggota' : 'Tambah Anggota' ?></h1>
        <p>Lengkapi data anggota/karyawan beserta kartu RFID-nya (maksimal 2 kartu per anggota).</p>
    </div>
    <a class="btn btn-outline" href="<?= BASE_URL ?>admin/members.php">&larr; Kembali</a>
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
                    <label class="form-label" for="name">Nama Lengkap <span class="req">*</span></label>
                    <input class="form-control" type="text" id="name" name="name" maxlength="100"
                           placeholder="Nama lengkap anggota" value="<?= e($old['name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="employee_code">NIK / Kode Karyawan</label>
                    <input class="form-control" type="text" id="employee_code" name="employee_code" maxlength="30"
                           placeholder="EMP-001" value="<?= e($old['employee_code'] ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">Alamat</label>
                <input class="form-control" type="text" id="address" name="address" maxlength="255"
                       placeholder="Alamat domisili" value="<?= e($old['address'] ?? '') ?>">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="phone">Nomor Telepon</label>
                    <input class="form-control" type="text" id="phone" name="phone" maxlength="30"
                           placeholder="0812xxxxxxx (untuk notifikasi WA)" value="<?= e($old['phone'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" maxlength="100"
                           placeholder="nama@contoh.co.id" value="<?= e($old['email'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="position">Jabatan</label>
                    <input class="form-control" type="text" id="position" name="position" maxlength="60"
                           placeholder="Contoh: Operator" value="<?= e($old['position'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="division">Divisi / Bagian</label>
                    <input class="form-control" type="text" id="division" name="division" maxlength="60"
                           placeholder="Contoh: Produksi" value="<?= e($old['division'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="rfid1">RFID 1 (kartu utama)</label>
                    <input class="form-control" type="text" id="rfid1" name="rfid1" maxlength="30"
                           placeholder="04A1B2C3D4" style="text-transform:uppercase;letter-spacing:1px"
                           value="<?= e($old['rfid1'] ?? '') ?>">
                    <span class="form-help">Tempelkan kartu ke terminal, lalu masukkan UID yang tampil di LCD.</span>
                </div>
                <div class="form-group">
                    <label class="form-label" for="rfid2">RFID 2 (kartu cadangan)</label>
                    <input class="form-control" type="text" id="rfid2" name="rfid2" maxlength="30"
                           placeholder="(opsional)" style="text-transform:uppercase;letter-spacing:1px"
                           value="<?= e($old['rfid2'] ?? '') ?>">
                    <span class="form-help">Kosongkan bila tidak ada kartu cadangan.</span>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="photo">Foto Anggota</label>
                <input class="form-control" type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp">
                <span class="form-help">JPG/PNG/WebP, maksimal 2 MB.</span>
                <?php if (!empty($member['photo'])): ?>
                    <div class="flex" style="margin-top:10px">
                        <img src="<?= UPLOAD_URL . e($member['photo']) ?>" alt="foto"
                             style="height:56px;width:56px;object-fit:cover;border-radius:12px;border:1px solid var(--line)">
                        <label class="flex" style="gap:6px;font-size:12.5px;color:var(--muted)">
                            <input type="checkbox" name="remove_photo" value="1"> Hapus foto
                        </label>
                    </div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="flex" style="gap:8px">
                    <input type="checkbox" name="is_active" value="1"
                        <?= ($old['is_active'] ?? 1) ? 'checked' : '' ?>>
                    <span>Anggota aktif (dapat melakukan presensi)</span>
                </label>
            </div>

            <?php if ($isEdit): ?>
                <div class="alert alert-info">
                    <span class="alert-icon"><?= icon('shield') ?></span>
                    <span>Perubahan kartu RFID akan tercatat permanen di <strong>Riwayat Perubahan Kartu</strong>.
                    Data kehadiran historis <strong>tidak akan berubah</strong>.</span>
                </div>
            <?php endif; ?>

            <div class="flex" style="margin-top:8px">
                <button class="btn btn-primary" type="submit">
                    <?= icon('check-circle', 16) ?> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Anggota' ?>
                </button>
                <a class="btn btn-outline" href="<?= BASE_URL ?>admin/members.php">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
