<?php
/**
 * HadirQu — Admin Group: Cetak Laporan Kehadiran (PDF)
 *
 * GET params: tipe=rekap|detail, member_id (untuk detail),
 *             periode=harian|mingguan|bulanan|custom,
 *             tanggal, bulan, from, to
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/laporan.php';

require_role('admin');
laporan_cetak_handler(current_group_id());
