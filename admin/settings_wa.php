<?php
/**
 * HadirQu — Notifikasi WhatsApp
 * (Modul ini diimplementasikan pada Batch 6)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle  = 'Notifikasi WhatsApp';
$activeMenu = 'settings_wa';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('bell', 34); ?></div>
            <h3>Notifikasi WhatsApp</h3>
            <p>Pengaturan notifikasi WhatsApp via Fonnte: token, template pesan, aktif/nonaktif.</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 6</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
