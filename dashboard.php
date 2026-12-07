<?php
/**
 * HadirQu — Dashboard (sesuai role: superadmin / admin group)
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity_log.php';

require_login();

$user      = current_user();
$isSuper   = is_superadmin();
$groupId   = current_group_id();
$today     = date('Y-m-d');
$monthStart = date('Y-m-01');
$start7    = date('Y-m-d', strtotime('-6 days'));

/* ================================================================== */
/* Data Statistik                                                      */
/* ================================================================== */
if ($isSuper) {
    $statGroups   = (int) db_value('SELECT COUNT(*) FROM app_groups WHERE is_active = 1');
    $statAdmins   = (int) db_value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");
    $statMembers  = (int) db_value('SELECT COUNT(*) FROM members WHERE is_active = 1');
    $statTerminals= (int) db_value('SELECT COUNT(*) FROM terminals WHERE is_active = 1');
    $statHadir    = (int) db_value("SELECT COUNT(*) FROM attendance WHERE tap_date = :t AND tap_type = 'masuk'", ['t' => $today]);
    $statTelat    = (int) db_value("SELECT COUNT(*) FROM attendance WHERE tap_date = :t AND status = 'terlambat'", ['t' => $today]);

    // Tren 7 hari (semua group)
    $trendRows = db_all(
        "SELECT tap_date, COUNT(*) AS c FROM attendance
          WHERE tap_type = 'masuk' AND tap_date >= :s AND tap_date <= :t
          GROUP BY tap_date ORDER BY tap_date",
        ['s' => $start7, 't' => $today]
    );

    // Jumlah anggota per group (top 6)
    $barRows = db_all(
        'SELECT g.name AS label, COUNT(m.id) AS c
           FROM app_groups g
           LEFT JOIN members m ON m.group_id = g.id AND m.is_active = 1
          WHERE g.is_active = 1
          GROUP BY g.id, g.name
          ORDER BY c DESC
          LIMIT 6'
    );
    $barTitle = 'Anggota per Group';
} else {
    $statMembers = (int) db_value(
        'SELECT COUNT(*) FROM members WHERE group_id = :g AND is_active = 1',
        ['g' => $groupId]
    );
    $statTerminals = (int) db_value(
        'SELECT COUNT(*) FROM terminals WHERE group_id = :g AND is_active = 1',
        ['g' => $groupId]
    );
    $statHadir = (int) db_value(
        "SELECT COUNT(*) FROM attendance WHERE group_id = :g AND tap_date = :t AND tap_type = 'masuk'",
        ['g' => $groupId, 't' => $today]
    );
    $statTelat = (int) db_value(
        "SELECT COUNT(*) FROM attendance WHERE group_id = :g AND tap_date = :t AND status = 'terlambat'",
        ['g' => $groupId, 't' => $today]
    );

    // Tren 7 hari (group ini)
    $trendRows = db_all(
        "SELECT tap_date, COUNT(*) AS c FROM attendance
          WHERE group_id = :g AND tap_type = 'masuk' AND tap_date >= :s AND tap_date <= :t
          GROUP BY tap_date ORDER BY tap_date",
        ['g' => $groupId, 's' => $start7, 't' => $today]
    );

    // Kehadiran per divisi bulan ini (top 6)
    $barRows = db_all(
        'SELECT COALESCE(NULLIF(m.division, \'\'), \'-\') AS label, COUNT(a.id) AS c
           FROM attendance a
           JOIN members m ON m.id = a.member_id
          WHERE a.group_id = :g AND a.tap_type = \'masuk\'
            AND a.tap_date >= :s AND a.tap_date <= :t
          GROUP BY COALESCE(NULLIF(m.division, \'\'), \'-\')
          ORDER BY c DESC
          LIMIT 6',
        ['g' => $groupId, 's' => $monthStart, 't' => $today]
    );
    $barTitle = 'Kehadiran per Divisi (bulan ini)';
}

/* Lengkapi tren 7 hari agar semua tanggal tampil */
$trendMap = [];
foreach ($trendRows as $r) {
    $trendMap[$r['tap_date']] = (int) $r['c'];
}
$trendLabels = [];
$trendData   = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $trendLabels[] = tanggal_pendek_grafik($d);
    $trendData[]   = $trendMap[$d] ?? 0;
}

$barLabels = array_column($barRows, 'label');
$barData   = array_map('intval', array_column($barRows, 'c'));

/* ================================================================== */
/* Tabel: Presensi Terbaru                                             */
/* ================================================================== */
if ($isSuper) {
    $recentTaps = db_all(
        'SELECT a.*, g.name AS group_name
           FROM attendance a
           LEFT JOIN app_groups g ON g.id = a.group_id
          ORDER BY a.tap_time DESC
          LIMIT 8'
    );
} else {
    $recentTaps = db_all(
        'SELECT a.*, m.division
           FROM attendance a
           LEFT JOIN members m ON m.id = a.member_id
          WHERE a.group_id = :g
          ORDER BY a.tap_time DESC
          LIMIT 8',
        ['g' => $groupId]
    );
}

/* Tabel: Log aktivitas terakhir */
if ($isSuper) {
    $recentLogs = db_all('SELECT * FROM activity_logs ORDER BY id DESC LIMIT 6');
} else {
    $recentLogs = db_all(
        'SELECT * FROM activity_logs WHERE group_id = :g ORDER BY id DESC LIMIT 6',
        ['g' => $groupId]
    );
}

$pageTitle  = 'Dashboard';
$activeMenu = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<!-- Hero -->
<section class="hero">
    <div>
        <h1>Halo, <?= e($user['name']) ?>! 👋</h1>
        <p>
            <?= $isSuper
                ? 'Pantau seluruh aktivitas presensi group Anda dari satu tempat.'
                : 'Berikut ringkasan aktivitas presensi <strong style="color:#fff">' . e($user['group_name']) . '</strong> hari ini.' ?>
        </p>
    </div>
    <div class="hero-side">
        <div class="hero-clock">
            <div class="clock-time" id="clockTime">--:--:--</div>
            <div class="clock-date" id="clockDate"><?= e(tanggal_panjang()) ?></div>
        </div>
        <span class="hero-chip">
            <?= $isSuper ? '🛡️ Superadmin' : '🏢 Admin Group' ?>
        </span>
    </div>
</section>

<!-- Statistik -->
<section class="stats-grid">
    <?php if ($isSuper): ?>
    <div class="stat-card">
        <span class="stat-icon primary"><?= icon('building', 24) ?></span>
        <div class="stat-info">
            <p class="stat-label">Group Aktif</p>
            <div class="stat-value"><?= number_format($statGroups) ?></div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon info"><?= icon('shield', 24) ?></span>
        <div class="stat-info">
            <p class="stat-label">Admin Group</p>
            <div class="stat-value"><?= number_format($statAdmins) ?></div>
        </div>
    </div>
    <?php else: ?>
    <div class="stat-card">
        <span class="stat-icon primary"><?= icon('users', 24) ?></span>
        <div class="stat-info">
            <p class="stat-label">Anggota Aktif</p>
            <div class="stat-value"><?= number_format($statMembers) ?></div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon info"><?= icon('terminal', 24) ?></span>
        <div class="stat-info">
            <p class="stat-label">Terminal Aktif</p>
            <div class="stat-value"><?= number_format($statTerminals) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <div class="stat-card">
        <span class="stat-icon success"><?= icon('check-circle', 24) ?></span>
        <div class="stat-info">
            <p class="stat-label">Hadir Hari Ini</p>
            <div class="stat-value"><?= number_format($statHadir) ?></div>
        </div>
    </div>
    <div class="stat-card">
        <span class="stat-icon warning"><?= icon('clock', 24) ?></span>
        <div class="stat-info">
            <p class="stat-label">Terlambat Hari Ini</p>
            <div class="stat-value"><?= number_format($statTelat) ?></div>
        </div>
    </div>
</section>

<!-- Grafik -->
<section class="grid grid-2-1">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Tren Kehadiran 7 Hari</h2>
                <p class="card-subtitle">Jumlah presensi masuk per hari</p>
            </div>
        </div>
        <div class="card-body">
            <div class="chart-box chart-box-lg">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title"><?= e($barTitle) ?></h2>
                <p class="card-subtitle"><?= $isSuper ? 'Perbandingan jumlah anggota' : 'Presensi masuk bulan berjalan' ?></p>
            </div>
        </div>
        <div class="card-body">
            <div class="chart-box chart-box-lg">
                <canvas id="barChart"></canvas>
            </div>
        </div>
    </div>
</section>

<!-- Tabel bawah -->
<section class="grid grid-2-1">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Presensi Terbaru</h2>
                <p class="card-subtitle">8 transaksi tap terakhir</p>
            </div>
        </div>
        <div class="card-body pt0">
            <div class="table-wrap">
                <?php if (!$recentTaps): ?>
                    <div class="table-empty">
                        <?= icon('activity', 40) ?>
                        <div>Belum ada data presensi.</div>
                    </div>
                <?php else: ?>
                <table class="table">
                    <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Nama</th>
                        <?php if ($isSuper): ?><th>Group</th><?php else: ?><th>Divisi</th><?php endif; ?>
                        <th>Jenis</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentTaps as $t): ?>
                        <tr>
                            <td><?= e(jam_indo($t['tap_time'], true)) ?><br>
                                <small class="text-muted"><?= e(tanggal_indo($t['tap_date'])) ?></small></td>
                            <td class="strong"><?= e($t['member_name']) ?></td>
                            <td><?= e($isSuper ? ($t['group_name'] ?? '-') : ($t['division'] ?? '-')) ?></td>
                            <td><?= tap_badge($t['tap_type']) ?></td>
                            <td><?= status_badge($t['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Aktivitas Terakhir</h2>
                <p class="card-subtitle">Log sistem (immutable)</p>
            </div>
        </div>
        <div class="card-body pt0">
            <?php if (!$recentLogs): ?>
                <div class="table-empty">
                    <?= icon('file-text', 40) ?>
                    <div>Belum ada aktivitas tercatat.</div>
                </div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr><th>Aktivitas</th><th>Waktu</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentLogs as $lg): ?>
                        <tr>
                            <td>
                                <span class="strong"><?= e(ucfirst($lg['action'])) ?></span>
                                <small class="text-muted"> — <?= e($lg['entity']) ?> <?= e($lg['entity_id'] ?? '') ?></small>
                                <?php if (!empty($lg['username'])): ?>
                                    <br><small class="text-muted">oleh <?= e($lg['username']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><small><?= e(datetime_indo($lg['created_at'])) ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php
$pageScripts = '
<script>
(function () {
    var trendLabels = ' . json_encode($trendLabels) . ';
    var trendData   = ' . json_encode($trendData) . ';
    var barLabels   = ' . json_encode($barLabels) . ';
    var barData     = ' . json_encode($barData) . ';

    // Tren kehadiran (line + area)
    var ctxTrend = document.getElementById("trendChart");
    if (ctxTrend && window.Chart) {
        var grad = ctxTrend.getContext("2d").createLinearGradient(0, 0, 0, 320);
        grad.addColorStop(0, "rgba(122, 90, 248, .30)");
        grad.addColorStop(1, "rgba(122, 90, 248, 0)");
        new Chart(ctxTrend, {
            type: "line",
            data: {
                labels: trendLabels,
                datasets: [{
                    label: "Presensi Masuk",
                    data: trendData,
                    borderColor: "#7a5af8",
                    backgroundColor: grad,
                    fill: true,
                    tension: .38,
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointBackgroundColor: "#fff",
                    pointBorderColor: "#7a5af8",
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { drawBorder: false } },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    // Bar chart
    var ctxBar = document.getElementById("barChart");
    if (ctxBar && window.Chart) {
        new Chart(ctxBar, {
            type: "bar",
            data: {
                labels: barLabels,
                datasets: [{
                    label: "Jumlah",
                    data: barData,
                    backgroundColor: "#7a5af8",
                    borderRadius: 8,
                    maxBarThickness: 38
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { drawBorder: false } },
                    x: { grid: { display: false } }
                }
            }
        });
    }
})();
</script>';

require __DIR__ . '/includes/footer.php';
?>
