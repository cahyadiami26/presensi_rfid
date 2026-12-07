<?php
/**
 * HadirQu — Admin Group: Data Anggota / Karyawan (daftar)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$gid = current_group_id();

/* ------------------------------------------------------------------ */
/* Aksi POST: hapus anggota                                            */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!csrf_check()) {
        flash('error', 'Sesi kedaluwarsa, silakan coba lagi.');
        redirect('admin/members.php');
    }
    $id = (int) ($_POST['id'] ?? 0);
    $member = db_one('SELECT * FROM members WHERE id = :id AND group_id = :g', ['id' => $id, 'g' => $gid]);
    if (!$member) {
        flash('error', 'Anggota tidak ditemukan.');
        redirect('admin/members.php');
    }

    // Data kehadiran bersifat immutable — tolak hapus bila sudah ada riwayat.
    $attCount = (int) db_value('SELECT COUNT(*) FROM attendance WHERE member_id = :m', ['m' => $id]);
    if ($attCount > 0) {
        flash('error', 'Anggota "' . $member['name'] . '" memiliki ' . $attCount
            . ' riwayat kehadiran dan tidak dapat dihapus demi menjaga data historis. '
            . 'Silakan nonaktifkan anggota tersebut.');
        redirect('admin/members.php');
    }

    db()->prepare('DELETE FROM members WHERE id = :id AND group_id = :g')->execute(['id' => $id, 'g' => $gid]);
    log_activity('delete', 'member', (string) $id, [
        'name'  => $member['name'],
        'rfid1' => $member['rfid1'],
        'rfid2' => $member['rfid2'],
    ]);
    flash('success', 'Anggota "' . $member['name'] . '" berhasil dihapus.');
    redirect('admin/members.php');
}

/* ------------------------------------------------------------------ */
/* Filter & paginasi                                                   */
/* ------------------------------------------------------------------ */
$q       = trim($_POST['q'] ?? $_GET['q'] ?? '');
$statusF = $_GET['status'] ?? '';
$page    = max(1, (int) ($_GET['page'] ?? 1));

$where  = ['group_id = :g'];
$params = ['g' => $gid];
if ($q !== '') {
    $where[] = '(name LIKE :q OR employee_code LIKE :q OR rfid1 LIKE :q OR rfid2 LIKE :q
                 OR division LIKE :q OR position LIKE :q OR phone LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if ($statusF === '1' || $statusF === '0') {
    $where[] = 'is_active = :st';
    $params['st'] = $statusF;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$total = (int) db_value("SELECT COUNT(*) FROM members $whereSql", $params);
$pg    = paginate($total, $page, 15);

$members = db_all(
    "SELECT * FROM members $whereSql ORDER BY name LIMIT :lim OFFSET :off",
    $params + ['lim' => $pg['per_page'], 'off' => $pg['offset']]
);

$divisions = db_all(
    'SELECT DISTINCT division FROM members WHERE group_id = :g AND division IS NOT NULL ORDER BY division',
    ['g' => $gid]
);

$pageTitle  = 'Data Anggota';
$activeMenu = 'members';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Data Anggota / Karyawan</h1>
        <p>Kelola data anggota group Anda, termasuk kartu RFID utama (rfid1) dan cadangan (rfid2).</p>
    </div>
    <div class="card-actions">
        <a class="btn btn-primary" href="<?= BASE_URL ?>admin/member_form.php">
            <?= icon('plus', 16) ?> Tambah Anggota
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group" style="flex:2">
                <label class="form-label" for="q">Pencarian</label>
                <input class="form-control" type="text" id="q" name="q"
                       placeholder="Nama / NIK / RFID / jabatan / divisi..." value="<?= e($q) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">— Semua —</option>
                    <option value="1" <?= $statusF === '1' ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $statusF === '0' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Filter</button>
            <?php if ($q !== '' || $statusF !== ''): ?>
                <a class="btn btn-outline filter-reset" href="<?= BASE_URL ?>admin/members.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Anggota</th>
                <th>Jabatan / Divisi</th>
                <th>Kontak</th>
                <th>RFID 1</th>
                <th>RFID 2</th>
                <th>Status</th>
                <th class="text-right">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$members): ?>
                <tr><td colspan="7">
                    <div class="table-empty"><?= icon('users', 40) ?><div>Belum ada data anggota.</div></div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($members as $m): ?>
                <tr>
                    <td>
                        <div class="cell-user">
                            <span class="avatar-sm">
                                <?php if (!empty($m['photo'])): ?>
                                    <img src="<?= UPLOAD_URL . e($m['photo']) ?>" alt="foto">
                                <?php else: ?>
                                    <?= e(strtoupper(substr($m['name'], 0, 1))) ?>
                                <?php endif; ?>
                            </span>
                            <span class="cell-meta">
                                <strong><?= e($m['name']) ?></strong>
                                <small><?= e($m['employee_code'] ?? '-') ?></small>
                            </span>
                        </div>
                    </td>
                    <td>
                        <?= e($m['position'] ?? '-') ?><br>
                        <small class="text-muted"><?= e($m['division'] ?? '-') ?></small>
                    </td>
                    <td>
                        <?= e($m['phone'] ?? '-') ?><br>
                        <small class="text-muted"><?= e($m['email'] ?? '-') ?></small>
                    </td>
                    <td><?= $m['rfid1'] ? '<code>' . e($m['rfid1']) . '</code>' : '<span class="text-muted">-</span>' ?></td>
                    <td><?= $m['rfid2'] ? '<code>' . e($m['rfid2']) . '</code>' : '<span class="text-muted">-</span>' ?></td>
                    <td>
                        <?= $m['is_active']
                            ? '<span class="badge badge-success">Aktif</span>'
                            : '<span class="badge badge-secondary">Nonaktif</span>' ?>
                    </td>
                    <td class="text-right">
                        <div class="row-actions" style="justify-content:flex-end">
                            <a class="btn btn-outline btn-icon btn-sm"
                               href="<?= BASE_URL ?>admin/card_change_form.php?member_id=<?= (int) $m['id'] ?>"
                               title="Ubah kartu RFID"><?= icon('card', 15) ?></a>
                            <a class="btn btn-outline btn-icon btn-sm"
                               href="<?= BASE_URL ?>admin/member_form.php?id=<?= (int) $m['id'] ?>"
                               title="Ubah data"><?= icon('edit', 15) ?></a>
                            <form method="post"
                                  data-confirm="Yakin menghapus anggota &quot;<?= e($m['name']) ?>&quot;?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                <button class="btn btn-outline btn-icon btn-sm" type="submit" title="Hapus">
                                    <?= icon('trash', 15) ?>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pagination_links($pg['page'], $pg['pages'], array_filter(['q' => $q !== '' ? $q : null, 'status' => $statusF !== '' ? $statusF : null])) ?>
    <?= pagination_info($pg) ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
