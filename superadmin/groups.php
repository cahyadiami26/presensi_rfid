<?php
/**
 * HadirQu — Superadmin: Data Group / Institusi (daftar)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

/* ------------------------------------------------------------------ */
/* Aksi POST: hapus group                                              */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!csrf_check()) {
        flash('error', 'Sesi kedaluwarsa, silakan coba lagi.');
        redirect('superadmin/groups.php');
    }
    $id = (int) ($_POST['id'] ?? 0);
    $group = db_one('SELECT * FROM app_groups WHERE id = :id', ['id' => $id]);
    if (!$group) {
        flash('error', 'Group tidak ditemukan.');
        redirect('superadmin/groups.php');
    }

    // Data kehadiran bersifat immutable — jangan sampai ikut terhapus (cascade).
    $attCount = (int) db_value('SELECT COUNT(*) FROM attendance WHERE group_id = :g', ['g' => $id]);
    if ($attCount > 0) {
        flash('error', 'Group "' . $group['name'] . '" memiliki ' . $attCount
            . ' riwayat kehadiran dan tidak dapat dihapus demi menjaga data historis. '
            . 'Silakan nonaktifkan group tersebut (ubah status menjadi Nonaktif).');
        redirect('superadmin/groups.php');
    }

    db()->prepare('DELETE FROM app_groups WHERE id = :id')->execute(['id' => $id]);
    log_activity('delete', 'group', (string) $id, [
        'name' => $group['name'],
        'phone' => $group['phone'],
    ]);
    flash('success', 'Group "' . $group['name'] . '" berhasil dihapus.');
    redirect('superadmin/groups.php');
}

/* ------------------------------------------------------------------ */
/* Filter & paginasi                                                   */
/* ------------------------------------------------------------------ */
$q    = trim($_POST['q'] ?? $_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(name LIKE :q OR address LIKE :q OR phone LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_value("SELECT COUNT(*) FROM app_groups $whereSql", $params);
$pg    = paginate($total, $page, 10);

$groups = db_all(
    "SELECT g.*,
            (SELECT COUNT(*) FROM members m WHERE m.group_id = g.id AND m.is_active = 1) AS member_count,
            (SELECT COUNT(*) FROM terminals t WHERE t.group_id = g.id AND t.is_active = 1) AS terminal_count
       FROM app_groups g
       $whereSql
      ORDER BY g.name
      LIMIT :lim OFFSET :off",
    $params + ['lim' => $pg['per_page'], 'off' => $pg['offset']]
);

$pageTitle  = 'Data Group';
$activeMenu = 'groups';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Data Group</h1>
        <p>Kelola group / institusi: tambah, ubah, hapus, dan lihat ringkasan datanya.</p>
    </div>
    <div class="card-actions">
        <a class="btn btn-primary" href="<?= BASE_URL ?>superadmin/group_form.php">
            <?= icon('plus', 16) ?> Tambah Group
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group" style="flex:3">
                <label class="form-label" for="q">Pencarian</label>
                <input class="form-control" type="text" id="q" name="q"
                       placeholder="Cari nama / alamat / telepon group..." value="<?= e($q) ?>">
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Cari</button>
            <?php if ($q !== ''): ?>
                <a class="btn btn-outline filter-reset" href="<?= BASE_URL ?>superadmin/groups.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Group</th>
                <th>Kontak</th>
                <th>Jam Kerja</th>
                <th>Anggota</th>
                <th>Terminal</th>
                <th>Status</th>
                <th class="text-right">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$groups): ?>
                <tr><td colspan="7">
                    <div class="table-empty"><?= icon('building', 40) ?><div>Belum ada data group.</div></div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($groups as $g): ?>
                <tr>
                    <td>
                        <div class="cell-user">
                            <span class="avatar-sm">
                                <?php if (!empty($g['logo'])): ?>
                                    <img src="<?= UPLOAD_URL . e($g['logo']) ?>" alt="logo">
                                <?php else: ?>
                                    <?= e(strtoupper(substr($g['name'], 0, 1))) ?>
                                <?php endif; ?>
                            </span>
                            <span class="cell-meta">
                                <strong><?= e($g['name']) ?></strong>
                                <small><?= e(truncate($g['address'] ?? '-', 40)) ?></small>
                            </span>
                        </div>
                    </td>
                    <td>
                        <?= e($g['phone'] ?? '-') ?><br>
                        <small class="text-muted"><?= e($g['email'] ?? '-') ?></small>
                    </td>
                    <td>
                        <?= e(jam_indo($g['jam_masuk'])) ?> &ndash; <?= e(jam_indo($g['jam_pulang'])) ?><br>
                        <small class="text-muted">toleransi <?= (int) $g['toleransi_terlambat'] ?> menit</small>
                    </td>
                    <td><span class="strong"><?= (int) $g['member_count'] ?></span></td>
                    <td><span class="strong"><?= (int) $g['terminal_count'] ?></span></td>
                    <td>
                        <?= $g['is_active']
                            ? '<span class="badge badge-success">Aktif</span>'
                            : '<span class="badge badge-secondary">Nonaktif</span>' ?>
                    </td>
                    <td class="text-right">
                        <div class="row-actions" style="justify-content:flex-end">
                            <a class="btn btn-outline btn-icon btn-sm"
                               href="<?= BASE_URL ?>superadmin/members_view.php?group_id=<?= (int) $g['id'] ?>"
                               title="Lihat anggota"><?= icon('users', 15) ?></a>
                            <a class="btn btn-outline btn-icon btn-sm"
                               href="<?= BASE_URL ?>superadmin/rekap.php?group_id=<?= (int) $g['id'] ?>"
                               title="Rekap kehadiran"><?= icon('chart', 15) ?></a>
                            <a class="btn btn-outline btn-icon btn-sm"
                               href="<?= BASE_URL ?>superadmin/group_form.php?id=<?= (int) $g['id'] ?>"
                               title="Ubah"><?= icon('edit', 15) ?></a>
                            <form method="post"
                                  data-confirm="Yakin menghapus group &quot;<?= e($g['name']) ?>&quot;? Tindakan ini tidak dapat dibatalkan.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                                <button class="btn btn-outline btn-icon btn-sm btn-danger-soft" type="submit" title="Hapus">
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
    <?= pagination_links($pg['page'], $pg['pages'], $q !== '' ? ['q' => $q] : []) ?>
    <?= pagination_info($pg) ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
