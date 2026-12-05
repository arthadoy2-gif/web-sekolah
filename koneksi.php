<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "buku_point";

$conn = mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Antrian notifikasi melayang. Pakai: flash('success', '...') sebelum redirect.
// Dirender menjadi popup oleh showToast() di sidebar.php.
function flash($type, $msg) {
    if (!in_array($type, ['success', 'error', 'info'], true)) {
        $type = 'info';
    }
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => (string)$msg];
}

require_once __DIR__ . '/sesi_akun.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!cek_sesi_akun($conn)) {
    $_SESSION = [];
    session_destroy();
    session_start();
    session_regenerate_id(true);
    flash('error', 'Akun Anda telah dipakai di perangkat lain.');
    header('Location: index.php');
    exit;
}
?>