<?php
/**
 * HadirQu — Log Aktivitas
 * (Modul ini diimplementasikan pada Batch 3)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('superadmin');

$pageTitle  = 'Log Aktivitas';
$activeMenu = 'logs';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('file-text', 34); ?></div>
            <h3>Log Aktivitas</h3>
            <p>Audit seluruh aktivitas sistem (immutable).</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 3</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
