<?php
/**
 * HadirQu — Layout Header (navbar atas ala Azia)
 * Variabel yang bisa di-set sebelum include:
 *   $pageTitle  (string) judul halaman
 *   $activeMenu (string) kunci menu aktif
 */

if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}

$user       = current_user();
$pageTitle  = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? '';
$avatarText = strtoupper(substr(trim($user['name'] ?? 'U'), 0, 1));

/* Definisi menu sesuai role */
if (is_superadmin()) {
    $menus = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'url' => 'dashboard.php'],
        ['key' => 'groups',    'label' => 'Group',     'icon' => 'building',  'url' => 'superadmin/groups.php'],
        ['key' => 'admins',    'label' => 'Admin',     'icon' => 'shield',    'url' => 'superadmin/admins.php'],
        ['key' => 'members',   'label' => 'Anggota',   'icon' => 'users',     'url' => 'superadmin/members_view.php'],
        ['key' => 'rekap',     'label' => 'Rekap',     'icon' => 'chart',     'url' => 'superadmin/rekap.php'],
        ['key' => 'logs',      'label' => 'Log',       'icon' => 'file-text', 'url' => 'superadmin/logs.php'],
    ];
} else {
    $menus = [
        ['key' => 'dashboard',    'label' => 'Dashboard',  'icon' => 'dashboard', 'url' => 'dashboard.php'],
        ['key' => 'members',      'label' => 'Anggota',    'icon' => 'users',     'url' => 'admin/members.php'],
        ['key' => 'terminals',    'label' => 'Terminal',   'icon' => 'terminal',  'url' => 'admin/terminals.php'],
        ['key' => 'cards',        'label' => 'Kartu',      'icon' => 'card',      'url' => 'admin/card_changes.php'],
        ['key' => 'rekap',        'label' => 'Rekap',      'icon' => 'chart',     'url' => 'admin/rekap.php'],
        ['key' => 'settings_wa',  'label' => 'WhatsApp',   'icon' => 'bell',      'url' => 'admin/settings_wa.php'],
        ['key' => 'settings',     'label' => 'Pengaturan', 'icon' => 'settings',  'url' => 'admin/settings_group.php'],
        ['key' => 'logs',         'label' => 'Log',        'icon' => 'file-text', 'url' => 'admin/logs.php'],
    ];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/app.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= BASE_URL ?>dashboard.php">
            <span class="brand-mark">H</span>
            <span class="brand-name">Hadir<span class="brand-accent">Qu</span></span>
        </a>

        <button class="nav-toggle" id="navToggle" aria-label="Buka menu">
            <?= icon('menu', 22) ?>
        </button>

        <nav class="mainnav" id="mainNav">
            <?php foreach ($menus as $m): ?>
                <a class="nav-link<?= $activeMenu === $m['key'] ? ' is-active' : '' ?>"
                   href="<?= BASE_URL . $m['url'] ?>">
                    <?= icon($m['icon'], 17) ?><span><?= e($m['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="topbar-right">
            <div class="dropdown user-dropdown" id="userDropdown">
                <button class="user-chip" type="button" data-dropdown-toggle>
                    <span class="avatar"><?= e($avatarText) ?></span>
                    <span class="user-meta">
                        <strong><?= e($user['name'] ?? '-') ?></strong>
                        <small><?= $user['role'] === 'superadmin' ? 'Superadmin' : 'Admin Group' ?></small>
                    </span>
                    <?= icon('chevron-down', 15) ?>
                </button>
                <div class="dropdown-menu">
                    <div class="dropdown-head">
                        <strong><?= e($user['name'] ?? '-') ?></strong>
                        <small><?= $user['role'] === 'superadmin' ? 'Superadmin' : e($user['group_name']) ?></small>
                    </div>
                    <a class="dropdown-item" href="<?= BASE_URL ?>dashboard.php">
                        <?= icon('dashboard', 16) ?> Dashboard
                    </a>
                    <a class="dropdown-item dropdown-item-danger" href="<?= BASE_URL ?>logout.php">
                        <?= icon('log-out', 16) ?> Keluar
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<main class="container page">
    <?= flash_render() ?>
