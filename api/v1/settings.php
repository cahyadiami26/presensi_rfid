<?php
/**
 * HadirQu — API v1: Pengaturan (WhatsApp Fonnte)
 *
 * GET /api/v1/settings/wa   ?group_id=   superadmin: pilih group | admin: group sendiri
 * PUT /api/v1/settings/wa   {wa_enabled, fonnte_token, wa_template_masuk, ...}
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}


/**
 * Siapkan payload pengaturan WA untuk respons API:
 * token asli TIDAK PERNAH dikirim — hanya versi ter-mask + status.
 */
function api_wa_mask_token(array $cfg): array
{
    $token = (string) ($cfg['fonnte_token'] ?? '');
    unset($cfg['fonnte_token']);
    $cfg['fonnte_token_set']     = $token !== '';
    $cfg['fonnte_token_masked']  = $token !== ''
        ? substr($token, 0, 4) . str_repeat('•', 8) . substr($token, -2)
        : '';
    return $cfg;
}

function api_settings_wa_group(array $user, array $input = []): int
{
    if ($user['role'] === 'superadmin') {
        $gid = (int) ($input['group_id'] ?? 0);
        if ($gid <= 0) {
            json_response('VALIDATION_ERROR', 'Superadmin harus menyertakan group_id.', null, 422);
        }
        return $gid;
    }
    return (int) $user['group_id'];
}

function api_settings_wa_get(array $user): void
{
    $gid  = api_settings_wa_group($user, $_GET);
    if (!db_one('SELECT id FROM app_groups WHERE id = :g', ['g' => $gid])) {
        json_response('NOT_FOUND', 'Group tidak ditemukan.', null, 404);
    }
    json_response('OK', 'Pengaturan WhatsApp group.', ['group_id' => $gid, 'settings' => api_wa_mask_token(wa_settings_all($gid))]);
}

function api_settings_wa_put(array $user): void
{
    $body = json_request_body();
    $gid  = api_settings_wa_group($user, $body);
    if (!db_one('SELECT id FROM app_groups WHERE id = :g', ['g' => $gid])) {
        json_response('NOT_FOUND', 'Group tidak ditemukan.', null, 404);
    }

    $values = [];
    if (array_key_exists('wa_enabled', $body)) {
        $values['wa_enabled'] = ($body['wa_enabled'] === true || $body['wa_enabled'] === 1 || $body['wa_enabled'] === '1') ? '1' : '0';
    }
    foreach (['fonnte_token', 'wa_template_masuk', 'wa_template_pulang', 'wa_template_terlambat'] as $key) {
        if (array_key_exists($key, $body)) {
            $values[$key] = trim((string) $body[$key]);
        }
    }
    foreach (['wa_template_masuk', 'wa_template_pulang', 'wa_template_terlambat'] as $key) {
        if (isset($values[$key]) && $values[$key] === '') {
            json_response('VALIDATION_ERROR', 'Template pesan tidak boleh kosong (' . $key . ').', null, 422);
        }
    }
    if (!$values) {
        json_response('VALIDATION_ERROR', 'Tidak ada pengaturan yang dikirim.', null, 422);
    }

    wa_save_settings($gid, $values);
    log_activity('update', 'settings', 'wa:' . $gid, ['keys' => array_keys($values)], $gid);

    json_response('OK', 'Pengaturan WhatsApp berhasil disimpan.', ['group_id' => $gid, 'settings' => api_wa_mask_token(wa_settings_all($gid))]);
}
