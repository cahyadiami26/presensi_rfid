<?php
/**
 * HadirQu — Logout
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

logout();
flash('success', 'Anda telah keluar dari sistem. Sampai jumpa!');
redirect('login.php');
