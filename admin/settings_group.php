<?php
/**
 * HadirQu — Pengaturan Group
 * (Modul ini diimplementasikan pada Batch 4)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle  = 'Pengaturan Group';
$activeMenu = 'settings';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('settings', 34); ?></div>
            <h3>Pengaturan Group</h3>
            <p>Ubah nama, alamat, nomor telepon, dan logo group.</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 4</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
