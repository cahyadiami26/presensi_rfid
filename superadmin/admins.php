<?php
/**
 * HadirQu — Superadmin: Data Admin Group (daftar)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

/* ------------------------------------------------------------------ */
/* Aksi POST: hapus admin                                              */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!csrf_check()) {
        flash('error', 'Sesi kedaluwarsa, silakan coba lagi.');
        redirect('superadmin/admins.php');
    }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id === (int) current_user()['id']) {
        flash('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        redirect('superadmin/admins.php');
    }
    $admin = db_one("SELECT * FROM users WHERE id = :id AND role = 'admin'", ['id' => $id]);
    if (!$admin) {
        flash('error', 'Akun admin tidak ditemukan.');
        redirect('superadmin/admins.php');
    }
    db()->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
    log_activity('delete', 'user', (string) $id, [
        'username' => $admin['username'],
        'group_id' => $admin['group_id'],
    ]);
    flash('success', 'Akun admin "' . $admin['username'] . '" berhasil dihapus.');
    redirect('superadmin/admins.php');
}

/* ------------------------------------------------------------------ */
/* Filter & paginasi                                                   */
/* ------------------------------------------------------------------ */
$q        = trim($_POST['q'] ?? $_GET['q'] ?? '');
$groupIdF = (int) ($_GET['group_id'] ?? 0);
$page     = max(1, (int) ($_GET['page'] ?? 1));

$where  = ["u.role = 'admin'"];
$params = [];
if ($q !== '') {
    $where[] = '(u.name LIKE :q OR u.username LIKE :q OR u.email LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if ($groupIdF > 0) {
    $where[] = 'u.group_id = :g';
    $params['g'] = $groupIdF;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$total = (int) db_value("SELECT COUNT(*) FROM users u $whereSql", $params);
$pg    = paginate($total, $page, 10);

$admins = db_all(
    "SELECT u.*, g.name AS group_name
       FROM users u
       LEFT JOIN app_groups g ON g.id = u.group_id
       $whereSql
      ORDER BY u.name
      LIMIT :lim OFFSET :off",
    $params + ['lim' => $pg['per_page'], 'off' => $pg['offset']]
);

$allGroups = db_all('SELECT id, name FROM app_groups ORDER BY name');

$pageTitle  = 'Admin Group';
$activeMenu = 'admins';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Admin Group</h1>
        <p>Kelola akun pengelola untuk setiap group / institusi.</p>
    </div>
    <div class="card-actions">
        <a class="btn btn-primary" href="<?= BASE_URL ?>superadmin/admin_form.php">
            <?= icon('plus', 16) ?> Tambah Admin
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group" style="flex:2">
                <label class="form-label" for="q">Pencarian</label>
                <input class="form-control" type="text" id="q" name="q"
                       placeholder="Cari nama / username / email..." value="<?= e($q) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="group_id">Group</label>
                <select class="form-select" id="group_id" name="group_id">
                    <option value="0">— Semua Group —</option>
                    <?php foreach ($allGroups as $g): ?>
                        <option value="<?= (int) $g['id'] ?>" <?= $groupIdF === (int) $g['id'] ? 'selected' : '' ?>>
                            <?= e($g['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Filter</button>
            <?php if ($q !== '' || $groupIdF > 0): ?>
                <a class="btn btn-outline filter-reset" href="<?= BASE_URL ?>superadmin/admins.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Nama</th>
                <th>Username</th>
                <th>Group</th>
                <th>Kontak</th>
                <th>Login Terakhir</th>
                <th>Status</th>
                <th class="text-right">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$admins): ?>
                <tr><td colspan="7">
                    <div class="table-empty"><?= icon('shield', 40) ?><div>Belum ada data admin group.</div></div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($admins as $a): ?>
                <tr>
                    <td>
                        <div class="cell-user">
                            <span class="avatar-sm"><?= e(strtoupper(substr($a['name'], 0, 1))) ?></span>
                            <span class="cell-meta">
                                <strong><?= e($a['name']) ?></strong>
                                <small><?= e($a['email'] ?? '-') ?></small>
                            </span>
                        </div>
                    </td>
                    <td><code><?= e($a['username']) ?></code></td>
                    <td><?= e($a['group_name'] ?? '-') ?></td>
                    <td><?= e($a['phone'] ?? '-') ?></td>
                    <td>
                        <?= $a['last_login'] ? e(datetime_indo($a['last_login'])) : '<span class="text-muted">Belum pernah</span>' ?>
                    </td>
                    <td>
                        <?= $a['is_active']
                            ? '<span class="badge badge-success">Aktif</span>'
                            : '<span class="badge badge-secondary">Nonaktif</span>' ?>
                    </td>
                    <td class="text-right">
                        <div class="row-actions" style="justify-content:flex-end">
                            <a class="btn btn-outline btn-icon btn-sm"
                               href="<?= BASE_URL ?>superadmin/admin_form.php?id=<?= (int) $a['id'] ?>"
                               title="Ubah"><?= icon('edit', 15) ?></a>
                            <form method="post"
                                  data-confirm="Yakin menghapus akun admin &quot;<?= e($a['username']) ?>&quot;?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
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
    <?= pagination_links($pg['page'], $pg['pages'], array_filter(['q' => $q, 'group_id' => $groupIdF ?: null])) ?>
    <?= pagination_info($pg) ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
