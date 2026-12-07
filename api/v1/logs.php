<?php
/**
 * HadirQu — API v1: Log Aktivitas (immutable)
 *
 * GET /api/v1/logs   ?action=&group_id=&limit=
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

function api_logs_list(array $user): void
{
    $sql = 'SELECT * FROM activity_logs WHERE 1=1';
    $params = [];

    if ($user['role'] !== 'superadmin') {
        // Admin: log milik group sendiri + log user-nya sendiri
        $sql .= ' AND (group_id = :g OR user_id = :u)';
        $params['g'] = (int) $user['group_id'];
        $params['u'] = (int) $user['id'];
    } elseif (!empty($_GET['group_id'])) {
        $sql .= ' AND group_id = :g';
        $params['g'] = (int) $_GET['group_id'];
    }

    if (!empty($_GET['action'])) {
        $sql .= ' AND action = :a';
        $params['a'] = (string) $_GET['action'];
    }

    $limit = min(500, max(1, (int) ($_GET['limit'] ?? 200)));
    $sql .= ' ORDER BY id DESC LIMIT ' . $limit;

    $rows = db_all($sql, $params);
    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['user_id'] = $r['user_id'] !== null ? (int) $r['user_id'] : null;
        $r['group_id'] = $r['group_id'] !== null ? (int) $r['group_id'] : null;
        $r['detail'] = json_decode((string) $r['detail'], true);
    }
    unset($r);

    json_response('OK', 'Log aktivitas.', ['logs' => $rows]);
}
