<?php
/**
 * HadirQu — Admin Group: Form Perubahan Kartu Anggota
 *
 * Mengganti kartu RFID anggota (kartu hilang/rusak/dll) — setiap perubahan
 * dicatat permanen di card_changes. Data kehadiran historis TIDAK berubah.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$gid = current_group_id();

$memberId = (int) ($_GET['member_id'] ?? $_POST['member_id'] ?? 0);
$members  = db_all(
    'SELECT id, name, employee_code, rfid1, rfid2 FROM members
      WHERE group_id = :g AND is_active = 1 ORDER BY name',
    ['g' => $gid]
);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Sesi kedaluwarsa, silakan muat ulang halaman.';
    } else {
        $memberId  = (int) ($_POST['member_id'] ?? 0);
        $slot      = $_POST['slot'] ?? '';
        $newRfid   = normalize_rfid($_POST['new_rfid'] ?? '');
        $reason    = trim($_POST['reason'] ?? '');

        $member = db_one('SELECT * FROM members WHERE id = :id AND group_id = :g', ['id' => $memberId, 'g' => $gid]);
        if (!$member) {
            $errors[] = 'Anggota tidak ditemukan atau bukan milik group Anda.';
        }
        if (!in_array($slot, ['rfid1', 'rfid2'], true)) {
            $errors[] = 'Pilih slot kartu yang valid (RFID 1 atau RFID 2).';
        }
        if ($newRfid === '' || !is_valid_rfid($newRfid)) {
            $errors[] = 'Kartu baru wajib diisi dengan UID yang valid (4–30 karakter heksadesimal).';
        }
        if ($reason === '') {
            $errors[] = 'Alasan perubahan wajib diisi (untuk audit).';
        } elseif (mb_strlen($reason) > 255) {
            $errors[] = 'Alasan maksimal 255 karakter.';
        }

        if (!$errors && $member) {
            $oldRfid = normalize_rfid((string) ($member[$slot] ?? ''));
            if ($oldRfid === $newRfid) {
                $errors[] = 'Kartu baru sama dengan kartu yang terdaftar saat ini.';
            }
            // Kartu tidak boleh dipakai anggota lain
            $conflict = find_rfid_conflict($gid, $newRfid, $memberId);
            if ($conflict) {
                $errors[] = 'Kartu ' . $newRfid . ' sudah terdaftar pada anggota "'
                    . $conflict['name'] . '" (' . $conflict['slot'] . ').';
            }
            // Kartu baru tidak boleh sama dengan kartu cadangan/utama anggota tsb di slot lain
            $otherSlot = $slot === 'rfid1' ? 'rfid2' : 'rfid1';
            if (normalize_rfid((string) ($member[$otherSlot] ?? '')) === $newRfid) {
                $errors[] = 'Kartu tersebut sudah terdaftar pada slot lain anggota yang sama.';
            }
        }

        if (!$errors) {
            $u  = current_user();
            $now = date('Y-m-d H:i:s');

            // 1. Catat riwayat (append-only)
            db()->prepare(
                'INSERT INTO card_changes (group_id, member_id, member_name, slot, old_rfid, new_rfid,
                 reason, changed_by, changed_by_name, created_at)
                 VALUES (:g, :m, :mn, :s, :o, :n, :r, :cb, :cbn, :crt)'
            )->execute([
                'g' => $gid, 'm' => $memberId, 'mn' => $member['name'],
                's' => $slot, 'o' => $oldRfid ?: null, 'n' => $newRfid,
                'r' => $reason, 'cb' => $u['id'], 'cbn' => $u['name'], 'crt' => $now,
            ]);

            // 2. Perbarui data kartu anggota
            db()->prepare(
                "UPDATE members SET $slot = :r, updated_at = :upd WHERE id = :id AND group_id = :g"
            )->execute(['r' => $newRfid, 'upd' => $now, 'id' => $memberId, 'g' => $gid]);

            // 3. Log aktivitas
            log_activity('change_card', 'card_change', (string) $memberId, [
                'member'   => $member['name'],
                'slot'     => $slot,
                'old_rfid' => $oldRfid,
                'new_rfid' => $newRfid,
                'reason'   => $reason,
            ]);

            flash('success', 'Kartu ' . strtoupper($slot) . ' anggota "' . $member['name']
                . '" berhasil diubah ke ' . $newRfid . '. Riwayat tersimpan permanen.');
            redirect('admin/card_changes.php');
        }
    }
}

// Data anggota terpilih untuk info kartu saat ini
$selected = $memberId > 0
    ? db_one('SELECT * FROM members WHERE id = :id AND group_id = :g', ['id' => $memberId, 'g' => $gid])
    : null;

$pageTitle  = 'Ubah Kartu Anggota';
$activeMenu = 'cards';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Ubah Kartu Anggota</h1>
        <p>Ganti kartu RFID anggota (hilang / rusak / ganti baru) dengan audit trail permanen.</p>
    </div>
    <a class="btn btn-outline" href="<?= BASE_URL ?>admin/card_changes.php">&larr; Lihat Riwayat</a>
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
                <h2 class="card-title">Form Perubahan Kartu</h2>
                <p class="card-subtitle">Semua perubahan tercatat permanen — tidak dapat diubah/dihapus</p>
            </div>
        </div>
        <div class="card-body">
            <form method="post">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="member_id">Anggota <span class="req">*</span></label>
                    <select class="form-select" id="member_id" name="member_id" required onchange="this.form.submit()">
                        <option value="0">— Pilih Anggota —</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?= (int) $m['id'] ?>" <?= $memberId === (int) $m['id'] ? 'selected' : '' ?>>
                                <?= e($m['name']) ?><?= $m['employee_code'] ? ' (' . e($m['employee_code']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-help">Pilih anggota untuk melihat kartu yang terdaftar saat ini.</span>
                </div>

                <div class="form-group">
                    <label class="form-label">Slot Kartu <span class="req">*</span></label>
                    <div class="flex" style="gap:20px">
                        <label class="flex" style="gap:8px">
                            <input type="radio" name="slot" value="rfid1" checked>
                            <span>RFID 1 (utama)</span>
                        </label>
                        <label class="flex" style="gap:8px">
                            <input type="radio" name="slot" value="rfid2">
                            <span>RFID 2 (cadangan)</span>
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="new_rfid">Kartu Baru (UID RFID) <span class="req">*</span></label>
                    <input class="form-control" type="text" id="new_rfid" name="new_rfid" maxlength="30"
                           placeholder="04A1B2C3D4" style="text-transform:uppercase;letter-spacing:1px" required>
                    <span class="form-help">Tempelkan kartu baru ke terminal, lalu masukkan UID dari LCD.</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="reason">Alasan Perubahan <span class="req">*</span></label>
                    <input class="form-control" type="text" id="reason" name="reason" maxlength="255"
                           placeholder="Contoh: Kartu lama hilang, diganti kartu baru" required>
                </div>

                <button class="btn btn-primary" type="submit">
                    <?= icon('card', 16) ?> Simpan Perubahan Kartu
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Kartu Saat Ini</h2>
                <p class="card-subtitle"><?= $selected ? e($selected['name']) : 'Pilih anggota terlebih dahulu' ?></p>
            </div>
        </div>
        <div class="card-body">
            <?php if ($selected): ?>
                <dl class="info-list">
                    <dt>RFID 1 (utama)</dt>
                    <dd><?= $selected['rfid1'] ? '<code>' . e($selected['rfid1']) . '</code>' : '<span class="text-muted">belum terdaftar</span>' ?></dd>
                    <dt>RFID 2 (cadangan)</dt>
                    <dd><?= $selected['rfid2'] ? '<code>' . e($selected['rfid2']) . '</code>' : '<span class="text-muted">belum terdaftar</span>' ?></dd>
                    <dt>NIK / Kode</dt>
                    <dd><?= e($selected['employee_code'] ?? '-') ?></dd>
                    <dt>Status</dt>
                    <dd><?= $selected['is_active']
                        ? '<span class="badge badge-success">Aktif</span>'
                        : '<span class="badge badge-secondary">Nonaktif</span>' ?></dd>
                </dl>
            <?php else: ?>
                <div class="empty-state" style="padding:30px 12px">
                    <div class="empty-icon"><?= icon('card', 30) ?></div>
                    <p>Informasi kartu anggota akan tampil di sini.</p>
                </div>
            <?php endif; ?>

            <div class="alert alert-info" style="margin-top:16px">
                <span class="alert-icon"><?= icon('shield') ?></span>
                <span><strong>Garansi immutability:</strong> penggantian kartu tidak pernah
                mengubah/menghapus data kehadiran — setiap baris kehadiran menyimpan
                snapshot kartu &amp; nama saat tap terjadi.</span>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
