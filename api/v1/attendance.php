<?php
/**
 * HadirQu — API v1: Kehadiran & Rekap
 *
 * GET /api/v1/attendance         ?from=&to=&member_id=&group_id=&limit=
 * GET /api/v1/attendance/rekap   ?from=&to=&group_id= | ?periode=&tanggal=&bulan=
 *     (parameter periode memakai helper resolve_periode() yang sama dengan web)
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

function api_attendance_payload(array $a): array
{
    return [
        'id'          => (int) $a['id'],
        'group_id'    => (int) $a['group_id'],
        'member_id'   => (int) $a['member_id'],
        'member_name' => $a['member_name'],
        'rfid'        => $a['rfid'],
        'hwid'        => $a['hwid'],
        'tap_date'    => $a['tap_date'],
        'tap_time'    => $a['tap_time'],
        'tap_type'    => $a['tap_type'],
        'status'      => $a['status'],
    ];
}

function api_attendance_list(array $user): void
{
    $gid = api_scope_group_id($user, $_GET);
    $sql = 'SELECT * FROM attendance WHERE 1=1';
    $params = [];
    if ($gid !== null) {
        $sql .= ' AND group_id = :g';
        $params['g'] = $gid;
    }
    foreach (['from' => 'tap_date >= :from', 'to' => 'tap_date <= :to'] as $key => $clause) {
        if (!empty($_GET[$key])) {
            $sql .= ' AND ' . $clause;
            $params[$key] = $_GET[$key];
        }
    }
    if (!empty($_GET['member_id'])) {
        $sql .= ' AND member_id = :m';
        $params['m'] = (int) $_GET['member_id'];
    }
    $limit = min(1000, max(1, (int) ($_GET['limit'] ?? 200)));
    $sql .= ' ORDER BY tap_time DESC LIMIT ' . $limit;

    $rows = db_all($sql, $params);
    json_response('OK', 'Data kehadiran.', [
        'count'      => count($rows),
        'attendance' => array_map('api_attendance_payload', $rows),
    ]);
}

function api_attendance_rekap(array $user): void
{
    $gid = api_scope_group_id($user, $_GET);
    $periode = resolve_periode($_GET);

    $sql = "SELECT m.id, m.name, m.employee_code, m.division, m.position,
                   COALESCE(SUM(CASE WHEN a.tap_type = 'masuk' THEN 1 ELSE 0 END), 0) AS jml_masuk,
                   COALESCE(SUM(CASE WHEN a.tap_type = 'pulang' THEN 1 ELSE 0 END), 0) AS jml_pulang,
                   COALESCE(SUM(CASE WHEN a.tap_type = 'masuk' AND a.status = 'hadir' THEN 1 ELSE 0 END), 0) AS jml_hadir,
                   COALESCE(SUM(CASE WHEN a.status = 'terlambat' THEN 1 ELSE 0 END), 0) AS jml_telat,
                   COALESCE(SUM(CASE WHEN a.status = 'pulang_cepat' THEN 1 ELSE 0 END), 0) AS jml_pulang_cepat
              FROM members m
              LEFT JOIN attendance a ON a.member_id = m.id
                   AND a.tap_date >= :from AND a.tap_date <= :to";
    $params = ['from' => $periode['from'], 'to' => $periode['to']];
    if ($gid !== null) {
        $sql .= ' WHERE m.group_id = :g';
        $params['g'] = $gid;
    }
    $sql .= ' GROUP BY m.id, m.name, m.employee_code, m.division, m.position ORDER BY m.name LIMIT 1000';

    $rows = db_all($sql, $params);
    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        foreach (['jml_masuk', 'jml_pulang', 'jml_hadir', 'jml_telat', 'jml_pulang_cepat'] as $k) {
            $r[$k] = (int) $r[$k];
        }
    }
    unset($r);

    json_response('OK', 'Rekap kehadiran.', [
        'periode' => $periode,
        'rekap'   => $rows,
    ]);
}
