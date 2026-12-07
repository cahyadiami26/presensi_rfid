<?php
/**
 * HadirQu — Terminal Presensi
 * (Modul ini diimplementasikan pada Batch 4)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle  = 'Terminal Presensi';
$activeMenu = 'terminals';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('terminal', 34); ?></div>
            <h3>Terminal Presensi</h3>
            <p>Kelola terminal presensi: HWID, nama, lokasi, dan status perangkat.</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 4</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
