<?php
/**
 * HadirQu — Admin Group: Terminal Presensi (daftar)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$gid = current_group_id();

/* ------------------------------------------------------------------ */
/* Aksi POST: hapus terminal                                           */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!csrf_check()) {
        flash('error', 'Sesi kedaluwarsa, silakan coba lagi.');
        redirect('admin/terminals.php');
    }
    $id = (int) ($_POST['id'] ?? 0);
    $terminal = db_one('SELECT * FROM terminals WHERE id = :id AND group_id = :g', ['id' => $id, 'g' => $gid]);
    if (!$terminal) {
        flash('error', 'Terminal tidak ditemukan.');
        redirect('admin/terminals.php');
    }
    db()->prepare('DELETE FROM terminals WHERE id = :id AND group_id = :g')->execute(['id' => $id, 'g' => $gid]);
    log_activity('delete', 'terminal', (string) $id, [
        'hwid' => $terminal['hwid'],
        'name' => $terminal['name'],
    ]);
    flash('success', 'Terminal "' . $terminal['name'] . '" berhasil dihapus. '
        . 'Riwayat presensi yang tercatat tetap aman (snapshot HWID tersimpan).');
    redirect('admin/terminals.php');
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
    $where[] = '(name LIKE :q OR hwid LIKE :q OR location LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if ($statusF === '1' || $statusF === '0') {
    $where[] = 'is_active = :st';
    $params['st'] = $statusF;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$total = (int) db_value("SELECT COUNT(*) FROM terminals $whereSql", $params);
$pg    = paginate($total, $page, 10);

$terminals = db_all(
    "SELECT * FROM terminals $whereSql ORDER BY name LIMIT :lim OFFSET :off",
    $params + ['lim' => $pg['per_page'], 'off' => $pg['offset']]
);

$pageTitle  = 'Terminal Presensi';
$activeMenu = 'terminals';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Terminal Presensi</h1>
        <p>Kelola perangkat terminal RFID (ESP32) milik group Anda — HWID harus cocok dengan yang di-set di firmware.</p>
    </div>
    <div class="card-actions">
        <a class="btn btn-primary" href="<?= BASE_URL ?>admin/terminal_form.php">
            <?= icon('plus', 16) ?> Tambah Terminal
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group" style="flex:2">
                <label class="form-label" for="q">Pencarian</label>
                <input class="form-control" type="text" id="q" name="q"
                       placeholder="Nama / HWID / lokasi..." value="<?= e($q) ?>">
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
                <a class="btn btn-outline filter-reset" href="<?= BASE_URL ?>admin/terminals.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Terminal</th>
                <th>HWID</th>
                <th>Lokasi</th>
                <th>Terakhir Aktif</th>
                <th>Status</th>
                <th class="text-right">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$terminals): ?>
                <tr><td colspan="6">
                    <div class="table-empty"><?= icon('terminal', 40) ?><div>Belum ada terminal terdaftar.</div></div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($terminals as $t): ?>
                <tr>
                    <td>
                        <div class="cell-user">
                            <span class="avatar-sm"><?= icon('cpu', 18) ?></span>
                            <span class="cell-meta">
                                <strong><?= e($t['name']) ?></strong>
                                <small><?= e($t['firmware_ver'] ? 'fw ' . $t['firmware_ver'] : 'firmware -') ?>
                                    <?= $t['ip_address'] ? ' · ' . e($t['ip_address']) : '' ?></small>
                            </span>
                        </div>
                    </td>
                    <td><code><?= e($t['hwid']) ?></code></td>
                    <td><?= e($t['location'] ?? '-') ?></td>
                    <td>
                        <?= $t['last_seen']
                            ? e(datetime_indo($t['last_seen']))
                            : '<span class="text-muted">Belum ada</span>' ?>
                    </td>
                    <td>
                        <?= $t['is_active']
                            ? '<span class="badge badge-success">Aktif</span>'
                            : '<span class="badge badge-secondary">Nonaktif</span>' ?>
                    </td>
                    <td class="text-right">
                        <div class="row-actions" style="justify-content:flex-end">
                            <a class="btn btn-outline btn-icon btn-sm"
                               href="<?= BASE_URL ?>admin/terminal_form.php?id=<?= (int) $t['id'] ?>"
                               title="Ubah"><?= icon('edit', 15) ?></a>
                            <form method="post"
                                  data-confirm="Yakin menghapus terminal &quot;<?= e($t['name']) ?>&quot; (HWID <?= e($t['hwid']) ?>)?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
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
