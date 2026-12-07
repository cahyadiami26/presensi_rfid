<?php
/**
 * HadirQu — Data Anggota
 * (Modul ini diimplementasikan pada Batch 4)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$pageTitle  = 'Data Anggota';
$activeMenu = 'members';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <div class="empty-icon"><?php echo icon('users', 34); ?></div>
            <h3>Data Anggota</h3>
            <p>Kelola data anggota/karyawan: nama, alamat, kontak, jabatan, divisi, rfid1 & rfid2.</p>
            <p class="mt-0"><strong>Modul ini sedang dalam pengerjaan</strong> — akan tersedia pada
            <strong>Batch 4</strong> sesuai rencana di <code>progress.md</code>.</p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
