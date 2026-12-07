<?php
/**
 * HadirQu — MOCK endpoint Fonnte (HANYA untuk pengembangan/pengujian lokal).
 *
 * Meniru respons API Fonnte (https://api.fonnte.com/send) tanpa kirim sungguhan.
 * Pakai dengan: HADIRQU_WA_ENDPOINT=http://localhost:8080/dev-mock-wa.php
 *
 * - Default          -> {"status":"success", ...}
 * - ?fail=1          -> {"status":false, "reason":"mock failure"}
 * - ?down=1          -> respons HTTP 500 (mensimulasikan Fonnte gangguan)
 *
 * JANGAN gunakan/deploy file ini di produksi.
 */

// Catat payload yang diterima untuk inspeksi
@file_put_contents(
    rtrim(sys_get_temp_dir(), '/') . '/hadirqu_wa_mock.log',
    date('Y-m-d H:i:s') . ' ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' '
        . json_encode($_POST) . "\n",
    FILE_APPEND
);

header('Content-Type: application/json; charset=utf-8');

if (($_GET['down'] ?? '') === '1') {
    http_response_code(500);
    echo json_encode(['status' => false, 'reason' => 'mock: server down']);
    exit;
}
if (($_GET['fail'] ?? '') === '1') {
    echo json_encode(['status' => false, 'reason' => 'mock: pengiriman gagal']);
    exit;
}

echo json_encode([
    'status' => 'success',
    'id'     => 'mock-' . substr(md5(uniqid('', true)), 0, 8),
    'detail' => ['target' => $_POST['target'] ?? null],
]);
