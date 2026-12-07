<?php
/**
 * HadirQu — Entry point
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

redirect('dashboard.php');
