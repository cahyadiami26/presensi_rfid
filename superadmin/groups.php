<?php
/**
 * HadirQu — Data Group
 * (Modul ini diimplementasikan pada Batch 3)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

$pageTitle  = 'Data Group';
$activeMenu = 'groups';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('building', 34); ?></div>
            <h3>Data Group</h3>
            <p>Kelola data group / institusi: tambah, ubah, hapus, dan lihat detail group beserta pengaturannya.</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 3</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
