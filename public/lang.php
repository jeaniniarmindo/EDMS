<?php
// public/lang.php?set=en&back=/EDMS/public/dashboard.php - ganti bahasa lalu kembali
require_once __DIR__ . '/../includes/auth.php';

set_lang((string) ($_GET['set'] ?? ''));

// Hanya boleh kembali ke halaman di dalam aplikasi ini (cegah open redirect)
$back = (string) ($_GET['back'] ?? '');
if (!str_starts_with($back, BASE_URL . '/') || str_contains($back, '//') || str_contains($back, '\\')
    || preg_match('/[\r\n]/', $back) || str_contains($back, '/lang.php')) {
    $back = BASE_URL . (current_user() ? '/dashboard.php' : '/login.php');
}
header('Location: ' . $back);
exit;
