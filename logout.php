<?php
session_start();
require 'koneksi.php';

if (isset($_SESSION['user_id'])) {
    mysqli_query($conn, "UPDATE users SET session_token = NULL WHERE id = " . (int)$_SESSION['user_id']);
}

$_SESSION = [];
session_destroy();
header("Location: index.php");
exit;
