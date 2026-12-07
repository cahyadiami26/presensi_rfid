<?php
/**
 * HadirQu — Superadmin: Log Aktivitas Global (immutable)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

/* Filter & paginasi */
$q      = trim($_GET['q'] ?? '');
$action = $_GET['action'] ?? '';
$entity = $_GET['entity'] ?? '';
$from   = $_GET['from'] ?? '';
$to     = $_GET['to'] ?? '';
$page   = max(1, (int) ($_GET['page'] ?? 1));

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(username LIKE :q OR entity_id LIKE :q OR detail LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if ($action !== '') {
    $where[] = 'action = :act';
    $params['act'] = $action;
}
if ($entity !== '') {
    $where[] = 'entity = :ent';
    $params['ent'] = $entity;
}
if ($from !== '') {
    $where[] = 'created_at >= :from';
    $params['from'] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 'created_at <= :to';
    $params['to'] = $to . ' 23:59:59';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_value("SELECT COUNT(*) FROM activity_logs $whereSql", $params);
$pg    = paginate($total, $page, 20);

$logs = db_all(
    "SELECT * FROM activity_logs $whereSql ORDER BY id DESC LIMIT :lim OFFSET :off",
    $params + ['lim' => $pg['per_page'], 'off' => $pg['offset']]
);

$actions = db_all('SELECT DISTINCT action FROM activity_logs ORDER BY action');
$entities = db_all('SELECT DISTINCT entity FROM activity_logs ORDER BY entity');

$pageTitle  = 'Log Aktivitas';
$activeMenu = 'logs';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Log Aktivitas Sistem</h1>
        <p>Audit trail seluruh aktivitas — bersifat <strong>immutable</strong> (hanya dapat ditambah, tidak dapat diubah/dihapus).</p>
    </div>
    <span class="badge badge-primary"><?= icon('shield', 14) ?> Append-Only</span>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group" style="flex:2">
                <label class="form-label" for="q">Pencarian</label>
                <input class="form-control" type="text" id="q" name="q"
                       placeholder="Username / ID / detail..." value="<?= e($q) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="action">Aksi</label>
                <select class="form-select" id="action" name="action">
                    <option value="">— Semua —</option>
                    <?php foreach ($actions as $a): ?>
                        <option value="<?= e($a['action']) ?>" <?= $action === $a['action'] ? 'selected' : '' ?>>
                            <?= e(ucfirst($a['action'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="entity">Entitas</label>
                <select class="form-select" id="entity" name="entity">
                    <option value="">— Semua —</option>
                    <?php foreach ($entities as $en): ?>
                        <option value="<?= e($en['entity']) ?>" <?= $entity === $en['entity'] ? 'selected' : '' ?>>
                            <?= e(ucfirst($en['entity'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="from">Dari</label>
                <input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="to">Sampai</label>
                <input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>">
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Filter</button>
            <?php if ($q !== '' || $action !== '' || $entity !== '' || $from !== '' || $to !== ''): ?>
                <a class="btn btn-outline filter-reset" href="<?= BASE_URL ?>superadmin/logs.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Waktu</th>
                <th>Pengguna</th>
                <th>Aksi</th>
                <th>Entitas</th>
                <th>Detail</th>
                <th>IP</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$logs): ?>
                <tr><td colspan="6">
                    <div class="table-empty"><?= icon('file-text', 40) ?><div>Tidak ada log yang cocok.</div></div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $lg): ?>
                <tr>
                    <td><small><?= e(datetime_indo($lg['created_at'])) ?></small></td>
                    <td>
                        <span class="strong"><?= e($lg['username'] ?? 'sistem') ?></span>
                        <?php if ($lg['group_id']): ?>
                            <br><small class="text-muted">group #<?= (int) $lg['group_id'] ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?= action_badge($lg['action']) ?></td>
                    <td>
                        <span class="strong"><?= e($lg['entity']) ?></span>
                        <?php if ($lg['entity_id'] !== null && $lg['entity_id'] !== ''): ?>
                            <small class="text-muted">#<?= e($lg['entity_id']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><small class="text-muted"><?= $lg['detail'] ? e(truncate($lg['detail'], 70)) : '-' ?></small></td>
                    <td><small class="text-muted"><?= e($lg['ip_address'] ?? '-') ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pagination_links($pg['page'], $pg['pages'], array_filter([
        'q' => $q !== '' ? $q : null,
        'action' => $action !== '' ? $action : null,
        'entity' => $entity !== '' ? $entity : null,
        'from' => $from !== '' ? $from : null,
        'to' => $to !== '' ? $to : null,
    ])) ?>
    <?= pagination_info($pg) ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
