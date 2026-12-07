<?php
/**
 * HadirQu — Superadmin: Cetak Laporan Kehadiran Group (PDF)
 *
 * GET params: group_id (wajib), tipe=rekap|detail, member_id,
 *             periode=harian|mingguan|bulanan|custom,
 *             tanggal, bulan, from, to
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/laporan.php';

require_role('superadmin');

$groupId = (int) ($_GET['group_id'] ?? 0);
if ($groupId <= 0) {
    flash('error', 'Pilih group terlebih dahulu untuk mencetak laporan.');
    redirect('superadmin/rekap.php');
}
laporan_cetak_handler($groupId);
