<?php
/**
 * HadirQu — Admin Group: Riwayat Perubahan Data Kartu (immutable)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$gid = current_group_id();

/* Filter & paginasi */
$q     = trim($_GET['q'] ?? '');
$slot  = $_GET['slot'] ?? '';
$from  = $_GET['from'] ?? '';
$to    = $_GET['to'] ?? '';
$page  = max(1, (int) ($_GET['page'] ?? 1));

$where  = ['group_id = :g'];
$params = ['g' => $gid];
if ($q !== '') {
    $where[] = '(member_name LIKE :q OR old_rfid LIKE :q OR new_rfid LIKE :q OR reason LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if (in_array($slot, ['rfid1', 'rfid2'], true)) {
    $where[] = 'slot = :slot';
    $params['slot'] = $slot;
}
if ($from !== '') {
    $where[] = 'created_at >= :from';
    $params['from'] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 'created_at <= :to';
    $params['to'] = $to . ' 23:59:59';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$total = (int) db_value("SELECT COUNT(*) FROM card_changes $whereSql", $params);
$pg    = paginate($total, $page, 15);

$changes = db_all(
    "SELECT * FROM card_changes $whereSql ORDER BY id DESC LIMIT :lim OFFSET :off",
    $params + ['lim' => $pg['per_page'], 'off' => $pg['offset']]
);

$pageTitle  = 'Perubahan Kartu';
$activeMenu = 'cards';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Riwayat Perubahan Kartu</h1>
        <p>Audit trail penggantian/pendaftaran kartu RFID — bersifat <strong>immutable</strong> dan tidak memengaruhi data kehadiran.</p>
    </div>
    <div class="card-actions">
        <a class="btn btn-primary" href="<?= BASE_URL ?>admin/card_change_form.php">
            <?= icon('card', 16) ?> Ubah Kartu Anggota
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group" style="flex:2">
                <label class="form-label" for="q">Pencarian</label>
                <input class="form-control" type="text" id="q" name="q"
                       placeholder="Nama anggota / RFID / alasan..." value="<?= e($q) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="slot">Slot Kartu</label>
                <select class="form-select" id="slot" name="slot">
                    <option value="">— Semua —</option>
                    <option value="rfid1" <?= $slot === 'rfid1' ? 'selected' : '' ?>>RFID 1 (utama)</option>
                    <option value="rfid2" <?= $slot === 'rfid2' ? 'selected' : '' ?>>RFID 2 (cadangan)</option>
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
            <?php if ($q !== '' || $slot !== '' || $from !== '' || $to !== ''): ?>
                <a class="btn btn-outline filter-reset" href="<?= BASE_URL ?>admin/card_changes.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Waktu</th>
                <th>Anggota</th>
                <th>Slot</th>
                <th>Perubahan Kartu</th>
                <th>Alasan</th>
                <th>Oleh</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$changes): ?>
                <tr><td colspan="6">
                    <div class="table-empty"><?= icon('card', 40) ?><div>Belum ada riwayat perubahan kartu.</div></div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($changes as $c): ?>
                <tr>
                    <td><small><?= e(datetime_indo($c['created_at'])) ?></small></td>
                    <td><span class="strong"><?= e($c['member_name']) ?></span></td>
                    <td>
                        <?= $c['slot'] === 'rfid1'
                            ? '<span class="badge badge-primary">RFID 1</span>'
                            : '<span class="badge badge-info">RFID 2</span>' ?>
                    </td>
                    <td>
                        <code><?= e($c['old_rfid'] ?? '(kosong)') ?></code>
                        <span style="color:var(--muted);margin:0 6px">&rarr;</span>
                        <code><?= e($c['new_rfid'] ?? '(dilepas)') ?></code>
                    </td>
                    <td><small class="text-muted"><?= e($c['reason'] ?? '-') ?></small></td>
                    <td><small class="text-muted"><?= e($c['changed_by_name'] ?? '-') ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pagination_links($pg['page'], $pg['pages'], array_filter([
        'q' => $q !== '' ? $q : null,
        'slot' => $slot !== '' ? $slot : null,
        'from' => $from !== '' ? $from : null,
        'to' => $to !== '' ? $to : null,
    ])) ?>
    <?= pagination_info($pg) ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
