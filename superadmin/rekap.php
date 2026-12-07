<?php
/**
 * HadirQu — Superadmin: Rekap Data Kehadiran per Group
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

$allGroups = db_all('SELECT id, name, jam_masuk, jam_pulang FROM app_groups ORDER BY name');

/* ------------------------------------------------------------------ */
/* Parameter periode                                                   */
/* ------------------------------------------------------------------ */
$groupId   = (int) ($_GET['group_id'] ?? 0);
$periode   = $_GET['periode'] ?? 'bulanan';
$tanggal   = $_GET['tanggal'] ?? date('Y-m-d');
$bulan     = $_GET['bulan'] ?? date('Y-m');
$from      = $_GET['from'] ?? date('Y-m-01');
$to        = $_GET['to'] ?? date('Y-m-d');

$fromDate = null;
$toDate   = null;
if ($periode === 'harian') {
    $fromDate = $toDate = $tanggal;
} elseif ($periode === 'mingguan') {
    $ts = strtotime($tanggal);
    $start = strtotime('monday this week', $ts);
    $fromDate = date('Y-m-d', $start);
    $toDate   = date('Y-m-d', strtotime('+6 days', $start));
} elseif ($periode === 'bulanan') {
    $fromDate = $bulan . '-01';
    $toDate   = date('Y-m-t', strtotime($fromDate));
} else { // custom
    $fromDate = $from;
    $toDate   = $to;
    if (strtotime($fromDate) > strtotime($toDate)) {
        [$fromDate, $toDate] = [$toDate, $fromDate];
    }
}

$summary  = null;
$rows     = [];
$totMasuk = $totHadir = $totTelat = $totPulang = 0;

if ($groupId > 0) {
    $group = db_one('SELECT * FROM app_groups WHERE id = :g', ['g' => $groupId]);
    if (!$group) {
        flash('error', 'Group tidak ditemukan.');
        redirect('superadmin/rekap.php');
    }

    $rows = db_all(
        "SELECT m.id, m.name, m.employee_code, m.division, m.position,
                COALESCE(SUM(CASE WHEN a.tap_type = 'masuk' THEN 1 ELSE 0 END), 0) AS jml_masuk,
                COALESCE(SUM(CASE WHEN a.tap_type = 'pulang' THEN 1 ELSE 0 END), 0) AS jml_pulang,
                COALESCE(SUM(CASE WHEN a.tap_type = 'masuk' AND a.status = 'hadir' THEN 1 ELSE 0 END), 0) AS jml_hadir,
                COALESCE(SUM(CASE WHEN a.status = 'terlambat' THEN 1 ELSE 0 END), 0) AS jml_telat,
                COALESCE(SUM(CASE WHEN a.status = 'pulang_cepat' THEN 1 ELSE 0 END), 0) AS jml_pulang_cepat
           FROM members m
           LEFT JOIN attendance a ON a.member_id = m.id
                AND a.tap_date >= :from AND a.tap_date <= :to
          WHERE m.group_id = :g
          GROUP BY m.id, m.name, m.employee_code, m.division, m.position
          ORDER BY m.name",
        ['from' => $fromDate, 'to' => $toDate, 'g' => $groupId]
    );

    foreach ($rows as $r) {
        $totMasuk += (int) $r['jml_masuk'];
        $totHadir += (int) $r['jml_hadir'];
        $totTelat += (int) $r['jml_telat'];
        $totPulang += (int) $r['jml_pulang'];
    }
    $summary = [
        'anggota' => count($rows),
        'masuk'   => $totMasuk,
        'hadir'   => $totHadir,
        'telat'   => $totTelat,
        'pulang'  => $totPulang,
        'persen_hadir' => $totMasuk > 0 ? round($totHadir / $totMasuk * 100, 1) : 0,
    ];
}

$periodeLabel = [
    'harian' => 'Harian', 'mingguan' => 'Mingguan',
    'bulanan' => 'Bulanan', 'custom' => 'Custom',
][$periode] ?? 'Bulanan';

$pageTitle  = 'Rekap Group';
$activeMenu = 'rekap';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Rekap Data Group</h1>
        <p>Ringkasan kehadiran per anggota untuk setiap group pada periode tertentu.</p>
    </div>
    <?php if ($summary !== null): ?>
    <div class="card-actions">
        <a class="btn btn-primary" target="_blank"
           href="<?= BASE_URL ?>superadmin/cetak.php?tipe=rekap&group_id=<?= $groupId ?>&periode=<?= e($periode) ?>&tanggal=<?= e($tanggal) ?>&bulan=<?= e($bulan) ?>&from=<?= e($from) ?>&to=<?= e($to) ?>">
            <?= icon('printer', 16) ?> Cetak Rekap (PDF)
        </a>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group">
                <label class="form-label" for="group_id">Group</label>
                <select class="form-select" id="group_id" name="group_id" required>
                    <option value="0">— Pilih Group —</option>
                    <?php foreach ($allGroups as $g): ?>
                        <option value="<?= (int) $g['id'] ?>" <?= $groupId === (int) $g['id'] ? 'selected' : '' ?>>
                            <?= e($g['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="periode">Periode</label>
                <select class="form-select" id="periode" name="periode">
                    <?php foreach (['harian', 'mingguan', 'bulanan', 'custom'] as $p): ?>
                        <option value="<?= $p ?>" <?= $periode === $p ? 'selected' : '' ?>>
                            <?= ucfirst($p) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="tanggal">Tanggal (harian/mingguan)</label>
                <input class="form-control" type="date" id="tanggal" name="tanggal" value="<?= e($tanggal) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="bulan">Bulan (bulanan)</label>
                <input class="form-control" type="month" id="bulan" name="bulan" value="<?= e($bulan) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="from">Dari (custom)</label>
                <input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="to">Sampai (custom)</label>
                <input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>">
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('chart', 16) ?> Tampilkan</button>
        </form>
    </div>
</div>

<?php if ($summary !== null): ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Ringkasan — <?= e($group['name']) ?></h2>
                <p class="card-subtitle">
                    Periode <?= e($periodeLabel) ?>: <?= e(tanggal_indo($fromDate)) ?>
                    &ndash; <?= e(tanggal_indo($toDate)) ?>
                </p>
            </div>
            <div class="card-actions">
                <span class="badge badge-primary"><?= icon('calendar', 14) ?> <?= e($periodeLabel) ?></span>
            </div>
        </div>
        <div class="card-body">
            <div class="rekap-summary">
                <div class="rekap-item">
                    <div class="rekap-value"><?= number_format($summary['anggota']) ?></div>
                    <div class="rekap-label">Anggota</div>
                </div>
                <div class="rekap-item">
                    <div class="rekap-value"><?= number_format($summary['masuk']) ?></div>
                    <div class="rekap-label">Total Presensi Masuk</div>
                </div>
                <div class="rekap-item">
                    <div class="rekap-value" style="color:var(--success)"><?= number_format($summary['hadir']) ?></div>
                    <div class="rekap-label">Hadir Tepat Waktu</div>
                </div>
                <div class="rekap-item">
                    <div class="rekap-value" style="color:var(--warning)"><?= number_format($summary['telat']) ?></div>
                    <div class="rekap-label">Terlambat</div>
                </div>
                <div class="rekap-item">
                    <div class="rekap-value" style="color:var(--info)"><?= number_format($summary['pulang']) ?></div>
                    <div class="rekap-label">Presensi Pulang</div>
                </div>
                <div class="rekap-item">
                    <div class="rekap-value" style="color:var(--primary)"><?= $summary['persen_hadir'] ?>%</div>
                    <div class="rekap-label">Ketepatan Waktu</div>
                </div>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Anggota</th>
                        <th>Divisi</th>
                        <th>Masuk</th>
                        <th>Hadir</th>
                        <th>Terlambat</th>
                        <th>Pulang</th>
                        <th>Pulang Cepat</th>
                        <th class="text-right">Cetak</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$rows): ?>
                        <tr><td colspan="7">
                            <div class="table-empty"><?= icon('users', 40) ?><div>Belum ada anggota pada group ini.</div></div>
                        </td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td>
                                <span class="strong"><?= e($r['name']) ?></span><br>
                                <small class="text-muted"><?= e($r['employee_code'] ?? '-') ?> — <?= e($r['position'] ?? '-') ?></small>
                            </td>
                            <td><?= e($r['division'] ?? '-') ?></td>
                            <td><span class="strong"><?= (int) $r['jml_masuk'] ?></span></td>
                            <td style="color:var(--success);font-weight:600"><?= (int) $r['jml_hadir'] ?></td>
                            <td style="color:var(--warning);font-weight:600"><?= (int) $r['jml_telat'] ?></td>
                            <td><span class="strong"><?= (int) $r['jml_pulang'] ?></span></td>
                            <td style="color:var(--danger);font-weight:600"><?= (int) $r['jml_pulang_cepat'] ?></td>
                            <td class="text-right">
                                <a class="btn btn-outline btn-icon btn-sm" target="_blank" title="Cetak detail anggota"
                                   href="<?= BASE_URL ?>superadmin/cetak.php?tipe=detail&member_id=<?= (int) $r['id'] ?>&group_id=<?= $groupId ?>&periode=<?= e($periode) ?>&tanggal=<?= e($tanggal) ?>&bulan=<?= e($bulan) ?>&from=<?= e($from) ?>&to=<?= e($to) ?>">
                                    <?= icon('printer', 15) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <?php if ($rows): ?>
                    <tfoot>
                        <tr>
                            <td colspan="2">TOTAL</td>
                            <td><?= number_format($totMasuk) ?></td>
                            <td><?= number_format($totHadir) ?></td>
                            <td><?= number_format($totTelat) ?></td>
                            <td><?= number_format($totPulang) ?></td>
                            <td><?= number_format(array_sum(array_map(fn($r) => (int) $r['jml_pulang_cepat'], $rows))) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
            <p class="chart-legend-note">
                Tombol cetak menghasilkan <strong>PDF</strong> (domPDF) — rekap keseluruhan
                atau detail per anggota. Data kehadiran bersifat immutable —
                rekap selalu mencerminkan kondisi historis aktual.
            </p>
        </div>
    </div>
<?php elseif ($groupId > 0): ?>
    <div class="card"><div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?= icon('alert-triangle', 34) ?></div>
            <h3>Group tidak ditemukan</h3>
        </div>
    </div></div>
<?php else: ?>
    <div class="card"><div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?= icon('chart', 34) ?></div>
            <h3>Pilih Group &amp; Periode</h3>
            <p>Gunakan filter di atas untuk menampilkan rekap kehadiran group.</p>
        </div>
    </div></div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
