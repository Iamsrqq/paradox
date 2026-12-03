<?php
require_once __DIR__ . '/includes/functions.php';
if (!is_logged_in()) redirect('login.php');
redirect(($_SESSION['role'] ?? '') === 'customer' ? 'customer_dashboard.php' : 'dashboard.php');
