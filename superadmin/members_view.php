<?php
/**
 * HadirQu — Superadmin: Data Anggota Seluruh Group (read-only)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

/* Filter & paginasi */
$q        = trim($_GET['q'] ?? '');
$groupIdF = (int) ($_GET['group_id'] ?? 0);
$statusF  = $_GET['status'] ?? '';
$page     = max(1, (int) ($_GET['page'] ?? 1));

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(m.name LIKE :q OR m.employee_code LIKE :q OR m.rfid1 LIKE :q OR m.rfid2 LIKE :q OR m.division LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if ($groupIdF > 0) {
    $where[] = 'm.group_id = :g';
    $params['g'] = $groupIdF;
}
if ($statusF === '1' || $statusF === '0') {
    $where[] = 'm.is_active = :st';
    $params['st'] = $statusF;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_value("SELECT COUNT(*) FROM members m $whereSql", $params);
$pg    = paginate($total, $page, 15);

$members = db_all(
    "SELECT m.*, g.name AS group_name
       FROM members m
       LEFT JOIN app_groups g ON g.id = m.group_id
       $whereSql
      ORDER BY g.name, m.name
      LIMIT :lim OFFSET :off",
    $params + ['lim' => $pg['per_page'], 'off' => $pg['offset']]
);

$allGroups = db_all('SELECT id, name FROM app_groups ORDER BY name');

$pageTitle  = 'Data Anggota';
$activeMenu = 'members';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Data Anggota Seluruh Group</h1>
        <p>Lihat data anggota/karyawan dari setiap group (read-only — pengelolaan dilakukan oleh admin group).</p>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group" style="flex:2">
                <label class="form-label" for="q">Pencarian</label>
                <input class="form-control" type="text" id="q" name="q"
                       placeholder="Nama / NIK / RFID / divisi..." value="<?= e($q) ?>">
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
            <div class="form-group">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">— Semua —</option>
                    <option value="1" <?= $statusF === '1' ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $statusF === '0' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Filter</button>
            <?php if ($q !== '' || $groupIdF > 0 || $statusF !== ''): ?>
                <a class="btn btn-outline filter-reset" href="<?= BASE_URL ?>superadmin/members_view.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Anggota</th>
                <th>Group</th>
                <th>Jabatan / Divisi</th>
                <th>Kontak</th>
                <th>RFID 1</th>
                <th>RFID 2</th>
                <th>Status</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$members): ?>
                <tr><td colspan="7">
                    <div class="table-empty"><?= icon('users', 40) ?><div>Tidak ada data anggota yang cocok.</div></div>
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
                    <td><?= e($m['group_name'] ?? '-') ?></td>
                    <td>
                        <?= e($m['position'] ?? '-') ?><br>
                        <small class="text-muted"><?= e($m['division'] ?? '-') ?></small>
                    </td>
                    <td>
                        <?= e($m['phone'] ?? '-') ?><br>
                        <small class="text-muted"><?= e($m['email'] ?? '-') ?></small>
                    </td>
                    <td><?= $m['rfid1'] ? '<code>' . e($m['rfid1']) . '</code>' : '-' ?></td>
                    <td><?= $m['rfid2'] ? '<code>' . e($m['rfid2']) . '</code>' : '-' ?></td>
                    <td>
                        <?= $m['is_active']
                            ? '<span class="badge badge-success">Aktif</span>'
                            : '<span class="badge badge-secondary">Nonaktif</span>' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pagination_links($pg['page'], $pg['pages'], array_filter([
        'q' => $q !== '' ? $q : null,
        'group_id' => $groupIdF ?: null,
        'status' => $statusF !== '' ? $statusF : null,
    ])) ?>
    <?= pagination_info($pg) ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
