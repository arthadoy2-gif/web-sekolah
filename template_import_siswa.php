<?php
session_start();
ob_start();
require 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT role, status FROM users WHERE id = $user_id"));
if (!$user || $user['status'] !== 'aktif' || !in_array($user['role'], ['admin', 'guru'], true)) {
    http_response_code(403);
    ob_end_clean();
    echo 'Akses ditolak.';
    exit;
}

require_once 'import_siswa.php';
$berkas = import_siswa_template_xlsx();

ob_end_clean();
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="template_import_siswa.xlsx"');
header('Content-Length: ' . strlen($berkas));
header('Cache-Control: no-store');
echo $berkas;
