<?php
/**
 * HadirQu — Rekap Kehadiran
 * (Modul ini diimplementasikan pada Batch 5)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle  = 'Rekap Kehadiran';
$activeMenu = 'rekap';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('chart', 34); ?></div>
            <h3>Rekap Kehadiran</h3>
            <p>Rekap kehadiran harian / mingguan / bulanan / custom dan cetak PDF.</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 5</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
