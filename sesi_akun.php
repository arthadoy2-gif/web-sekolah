<?php
// Satu akun hanya aktif di satu sesi/login. Token login disimpan di tabel users.
function cek_sesi_akun($conn)
{
    if (!isset($_SESSION['user_id'])) {
        return true;
    }

    $uid = (int)$_SESSION['user_id'];
    $q = mysqli_query($conn, "SELECT session_token FROM users WHERE id = $uid");
    if (!$q || !($u = mysqli_fetch_assoc($q))) {
        return false;
    }

    $tersimpan = trim((string)($u['session_token'] ?? ''));
    $token = (string)($_SESSION['login_token'] ?? '');

    // Sesi lama sebelum fitur ini aktif langsung diambil alih, bukan ditendang.
    if ($tersimpan === '') {
        $baru = bin2hex(random_bytes(32));
        mysqli_query($conn, "UPDATE users SET session_token = '$baru' WHERE id = $uid");
        $_SESSION['login_token'] = $baru;
        return true;
    }

    return $token !== '' && hash_equals($tersimpan, $token);
}
