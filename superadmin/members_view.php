<?php
/**
 * HadirQu — Data Anggota
 * (Modul ini diimplementasikan pada Batch 3)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

$pageTitle  = 'Data Anggota';
$activeMenu = 'members';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('users', 34); ?></div>
            <h3>Data Anggota</h3>
            <p>Lihat data anggota/karyawan dari seluruh group.</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 3</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
