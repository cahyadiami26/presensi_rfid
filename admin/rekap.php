<?php
/**
 * HadirQu — Admin Group: Rekap Kehadiran (harian/mingguan/bulanan/custom)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/laporan.php';
require_role('admin');

$gid   = current_group_id();
$group = db_one('SELECT * FROM app_groups WHERE id = :g', ['g' => $gid]);

$periode = resolve_periode($_GET);
$fromDate = $periode['from'];
$toDate   = $periode['to'];

$rows = laporan_rows_rekap($gid, $fromDate, $toDate);

$totMasuk = $totHadir = $totTelat = $totPulang = $totCepat = 0;
foreach ($rows as $r) {
    $totMasuk += (int) $r['jml_masuk'];
    $totHadir += (int) $r['jml_hadir'];
    $totTelat += (int) $r['jml_telat'];
    $totPulang += (int) $r['jml_pulang'];
    $totCepat += (int) $r['jml_pulang_cepat'];
}
$persenHadir = $totMasuk > 0 ? round($totHadir / $totMasuk * 100, 1) : 0;

// Parameter URL untuk tombol cetak
$qsBase = http_build_query(array_filter([
    'periode' => $periode['periode'],
    'tanggal' => $_GET['tanggal'] ?? null,
    'bulan'   => $_GET['bulan'] ?? null,
    'from'    => $_GET['from'] ?? null,
    'to'      => $_GET['to'] ?? null,
]));

$pageTitle  = 'Rekap Kehadiran';
$activeMenu = 'rekap';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Rekap Kehadiran</h1>
        <p>Ringkasan kehadiran group <strong><?= e($group['name']) ?></strong> — per anggota, sesuai periode.</p>
    </div>
    <div class="card-actions">
        <a class="btn btn-primary" target="_blank"
           href="<?= BASE_URL ?>admin/cetak.php?tipe=rekap&<?= e($qsBase) ?>">
            <?= icon('printer', 16) ?> Cetak Rekap (PDF)
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form class="filter-bar" method="get">
            <div class="form-group">
                <label class="form-label" for="periode">Periode</label>
                <select class="form-select" id="periode" name="periode">
                    <?php foreach (['harian', 'mingguan', 'bulanan', 'custom'] as $p): ?>
                        <option value="<?= $p ?>" <?= $periode['periode'] === $p ? 'selected' : '' ?>><?= ucfirst($p) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="tanggal">Tanggal (harian/mingguan)</label>
                <input class="form-control" type="date" id="tanggal" name="tanggal"
                       value="<?= e($_GET['tanggal'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="bulan">Bulan (bulanan)</label>
                <input class="form-control" type="month" id="bulan" name="bulan"
                       value="<?= e($_GET['bulan'] ?? date('Y-m')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="from">Dari (custom)</label>
                <input class="form-control" type="date" id="from" name="from"
                       value="<?= e($_GET['from'] ?? date('Y-m-01')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="to">Sampai (custom)</label>
                <input class="form-control" type="date" id="to" name="to"
                       value="<?= e($_GET['to'] ?? date('Y-m-d')) ?>">
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('chart', 16) ?> Tampilkan</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Periode: <?= e($periode['label']) ?></h2>
            <p class="card-subtitle"><?= e(tanggal_indo($fromDate)) ?> s/d <?= e(tanggal_indo($toDate)) ?></p>
        </div>
    </div>
    <div class="card-body">
        <div class="rekap-summary">
            <div class="rekap-item">
                <div class="rekap-value"><?= count($rows) ?></div>
                <div class="rekap-label">Anggota</div>
            </div>
            <div class="rekap-item">
                <div class="rekap-value"><?= number_format($totMasuk) ?></div>
                <div class="rekap-label">Total Presensi Masuk</div>
            </div>
            <div class="rekap-item">
                <div class="rekap-value" style="color:var(--success)"><?= number_format($totHadir) ?></div>
                <div class="rekap-label">Hadir Tepat Waktu</div>
            </div>
            <div class="rekap-item">
                <div class="rekap-value" style="color:var(--warning)"><?= number_format($totTelat) ?></div>
                <div class="rekap-label">Terlambat</div>
            </div>
            <div class="rekap-item">
                <div class="rekap-value" style="color:var(--info)"><?= number_format($totPulang) ?></div>
                <div class="rekap-label">Presensi Pulang</div>
            </div>
            <div class="rekap-item">
                <div class="rekap-value" style="color:var(--primary)"><?= $persenHadir ?>%</div>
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
                    <tr><td colspan="8">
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
                               href="<?= BASE_URL ?>admin/cetak.php?tipe=detail&member_id=<?= (int) $r['id'] ?>&<?= e($qsBase) ?>">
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
                        <td><?= number_format($totCepat) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
        <p class="chart-legend-note">
            Tombol cetak menghasilkan <strong>PDF</strong> (domPDF): rekap keseluruhan
            (landscape) atau detail per anggota (portrait). Semua angka berasal dari
            data kehadiran historis yang immutable.
        </p>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
