<?php
/**
 * HadirQu — Log Aktivitas (immutable / append-only)
 *
 * Setiap aksi penting (login, CRUD, export, tap presensi, ubah kartu,
 * kirim WA, dsb) dicatat permanen di tabel activity_logs. Tabel ini
 * TIDAK PERNAH di-update / di-delete oleh aplikasi.
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

/**
 * Tulis satu baris log aktivitas.
 *
 * @param string      $action   Aksi: login, logout, create, update, delete,
 *                              change_card, tap, export, print, send_wa, ...
 * @param string      $entity   Entitas: group, user, member, terminal,
 *                              attendance, card_change, settings, ...
 * @param string|null $entityId ID entitas terkait
 * @param array       $detail   Ringkasan tambahan (disimpan sebagai JSON)
 * @param int|null    $groupId  Override group (untuk aksi tanpa user login,
 *                              mis. tap terminal) — null = milik user login
 */
function log_activity(string $action, string $entity, ?string $entityId = null, array $detail = [], ?int $groupId = null): void
{
    try {
        $u = function_exists('current_user') ? current_user() : null;
        $stmt = db()->prepare(
            'INSERT INTO activity_logs
                (user_id, username, group_id, action, entity, entity_id, detail, ip_address, user_agent, created_at)
             VALUES
                (:user_id, :username, :group_id, :action, :entity, :entity_id, :detail, :ip, :ua, :created_at)'
        );
        $stmt->execute([
            'user_id'    => $u['id'] ?? null,
            'username'   => $u['username'] ?? null,
            'group_id'   => $groupId !== null ? $groupId : ($u['group_id'] ?? null),
            'action'     => $action,
            'entity'     => $entity,
            'entity_id'  => $entityId,
            'detail'     => $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null,
            'ip'         => $_SERVER['REMOTE_ADDR'] ?? null,
            'ua'         => isset($_SERVER['HTTP_USER_AGENT'])
                ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $ex) {
        // Kegagalan pencatatan log tidak boleh mengganggu alur utama.
        error_log('[HadirQu][activity_log] ' . $ex->getMessage());
    }
}
