<?php
session_start();
require 'koneksi.php';
require_once 'modal_form.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function profil_tampil($v) { return ($v === null || $v === '') ? '-' : e($v); }

function baris_profil($label, $nilai)
{
    return '<div class="flex flex-col gap-1 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">'
        . '<dt class="text-xs font-semibold uppercase tracking-wide text-gray-500">' . e($label) . '</dt>'
        . '<dd class="text-sm font-medium text-gray-800">' . $nilai . '</dd>'
        . '</div>';
}

$user_id = (int)$_SESSION['user_id'];
$query_profil = "
    SELECT u.*, s.id AS siswa_id, s.nis, s.nisn AS s_nisn, s.jenis_kelamin,
           s.alamat AS s_alamat, s.no_hp AS s_no_hp,
           k.nama_kelas, k.tingkat, k.tahun_ajaran,
           j.nama_jurusan,
           w.nama AS nama_wali
    FROM users u
    LEFT JOIN siswa s ON s.id = (
        SELECT s2.id FROM siswa s2
        WHERE s2.user_id = u.id OR (u.NISN <> '' AND s2.nisn = u.NISN)
        ORDER BY (s2.user_id = u.id) DESC, s2.id ASC
        LIMIT 1
    )
    LEFT JOIN kelas k ON s.kelas_id = k.id
    LEFT JOIN jurusan j ON k.jurusan_id = j.id
    LEFT JOIN users w ON k.wali_kelas_id = w.id
    WHERE u.id = $user_id
";
$user = mysqli_fetch_assoc(mysqli_query($conn, $query_profil));
if (!$user) {
    header("Location: logout.php");
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];

$errors = [];
$pesan = '';
$ubah_password = false;

if (isset($_POST['simpan_profil'])) {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Formulir kedaluwarsa. Tutup form lalu buka kembali.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $no_hp = trim((string)($_POST['no_hp'] ?? ''));
        $alamat = trim((string)($_POST['alamat'] ?? ''));
        $password_lama = (string)($_POST['password_lama'] ?? '');
        $password_baru = (string)($_POST['password_baru'] ?? '');
        $konfirmasi = (string)($_POST['konfirmasi_password'] ?? '');
        $ubah_password = ($password_lama !== '' || $password_baru !== '' || $konfirmasi !== '');
        $siswa_id = !empty($user['siswa_id']) ? (int)$user['siswa_id'] : 0;

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }
        if (strlen($no_hp) > 20) {
            $errors[] = 'Nomor HP maksimal 20 karakter.';
        }
        if (strlen($alamat) > 500) {
            $errors[] = 'Alamat maksimal 500 karakter.';
        }

        if ($ubah_password) {
            if ($password_lama === '' || $password_baru === '' || $konfirmasi === '') {
                $errors[] = 'Lengkapi password lama, password baru, dan konfirmasi password.';
            } else {
                $password_cocok = password_verify($password_lama, (string)$user['password'])
                    || hash_equals((string)$user['password'], $password_lama);
                if (!$password_cocok) {
                    $errors[] = 'Password lama tidak cocok.';
                }
                if ($password_baru !== $konfirmasi) {
                    $errors[] = 'Konfirmasi password baru tidak cocok.';
                }
                if (strlen($password_baru) < 6) {
                    $errors[] = 'Password baru minimal 6 karakter.';
                }
            }
        }

        if (!$errors) {
            $email_sql = mysqli_real_escape_string($conn, $email);
            $hp_sql = mysqli_real_escape_string($conn, $no_hp);
            $alamat_sql = mysqli_real_escape_string($conn, $alamat);
            $berhasil = mysqli_query($conn, "
                UPDATE users SET email = '$email_sql', no_hp = '$hp_sql', alamat = '$alamat_sql'
                WHERE id = $user_id
            ");

            if ($berhasil && $siswa_id) {
                $berhasil = mysqli_query($conn, "
                    UPDATE siswa SET no_hp = '$hp_sql', alamat = '$alamat_sql'
                    WHERE id = $siswa_id
                ");
            }

            if ($berhasil && $ubah_password) {
                $hash = mysqli_real_escape_string($conn, password_hash($password_baru, PASSWORD_DEFAULT));
                $berhasil = mysqli_query($conn, "UPDATE users SET password = '$hash' WHERE id = $user_id");
            }

            if (!$berhasil) {
                $errors[] = 'Gagal menyimpan perubahan. Coba lagi.';
            } else {
                $_SESSION['profil_pesan'] = $ubah_password
                    ? 'Data kontak dan kata sandi berhasil disimpan.'
                    : 'Data kontak berhasil disimpan.';
                header('Location: profil_saya.php');
                exit;
            }
        }
    }
}

if (isset($_SESSION['profil_pesan'])) {
    $pesan = (string)$_SESSION['profil_pesan'];
    unset($_SESSION['profil_pesan']);
}

$form_email = isset($_POST['simpan_profil']) ? (string)($_POST['email'] ?? '') : (string)($user['email'] ?? '');
$form_no_hp = isset($_POST['simpan_profil']) ? (string)($_POST['no_hp'] ?? '') : (string)($user['no_hp'] ?? '');
$form_alamat = isset($_POST['simpan_profil']) ? (string)($_POST['alamat'] ?? '') : (string)($user['alamat'] ?? '');

$is_staff = in_array($user['role'], ['admin', 'guru']);
$page = basename($_SERVER['PHP_SELF']);

$profil_nama = $user['nama'] ?? 'Pengguna';
$profil_peran = $user['role'] ?? '';
$profil_nisn = $user['NISN'] !== '' ? $user['NISN'] : ($user['s_nisn'] ?? '');
$profil_email = $user['email'] ?? '';
$profil_nis = $user['nis'] ?? '';
$profil_kelas = $user['nama_kelas'] ?? '';
$profil_jurusan = $user['nama_jurusan'] ?? '';
$profil_tahun = $user['tahun_ajaran'] ?? '';
$profil_kelamin = ($user['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : (($user['jenis_kelamin'] ?? '') === 'P' ? 'Perempuan' : '');
$profil_alamat = $user['alamat'] ?? '';
$profil_hp = $user['no_hp'] ?? '';
$profil_wali = $user['nama_wali'] ?? '';
$profil_status = $user['status'] ?? '';
$ada_siswa = !empty($user['siswa_id']);

$daftar_kelas_binaan = [];
$jumlah_siswa_binaan = 0;
if ($user['role'] === 'guru') {
    $q_kelas_binaan = mysqli_query($conn, "
        SELECT k.nama_kelas,
               (SELECT COUNT(*) FROM siswa s WHERE s.kelas_id = k.id) AS jumlah_siswa
        FROM kelas k
        WHERE k.wali_kelas_id = $user_id
        ORDER BY k.nama_kelas ASC
    ");
    while ($kb = mysqli_fetch_assoc($q_kelas_binaan)) {
        $jumlah = (int)$kb['jumlah_siswa'];
        $daftar_kelas_binaan[] = e($kb['nama_kelas']);
        $jumlah_siswa_binaan += $jumlah;
    }
}

$inisial = strtoupper(substr(trim($profil_nama), 0, 1));
if ($inisial === '') $inisial = 'P';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#f8fafc] min-h-screen flex flex-col">

    <header class="flex min-h-[85px] items-center justify-between px-6 py-4 bg-white border-b border-gray-200 z-10 shrink-0">
        <button id="sidebarBtn" class="md:hidden flex items-center justify-center w-11 h-11 rounded-xl border border-gray-200 text-[#1e3a5f] shrink-0" aria-expanded="false" aria-controls="portalSidebar" aria-label="Buka menu navigasi">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h16M4 17h16" /></svg>
        </button>
        <div class="flex items-center gap-3 md:w-[220px]">
            <img src="assets/logo_skaju.jpeg" alt="Logo SMK Negeri 7 Batam" class="w-10 h-10 object-contain">
            <h1 class="font-bold text-[#1e3a5f] text-lg tracking-tight">Buku Tatib</h1>
        </div>
        <?php include 'profil_menu.php'; ?>
    </header>

    <div class="flex flex-1 overflow-hidden">
        <?php include 'sidebar.php'; ?>

        <main class="flex-1 p-6 md:p-10 overflow-y-auto">
            <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">Profil</h2>
                    <p class="text-sm text-gray-600">Data diri akun yang sedang digunakan.</p>
                </div>
                <button type="button" data-form-open="edit_profil" class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-[#1e3a5f] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6] focus-visible:ring-offset-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a2.25 2.25 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10" /></svg>
                    Edit Profil
                </button>
            </div>

            <?php if ($pesan): ?>
                <div class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700" role="status">
                    <?= e($pesan) ?>
                </div>
            <?php endif; ?>

            <div class="w-full overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-col items-center gap-4 border-b border-gray-100 px-6 py-8 text-center sm:flex-row sm:text-left">
                    <span class="flex h-20 w-20 items-center justify-center rounded-full bg-gray-100 text-2xl font-bold text-gray-700"><?= e($inisial) ?></span>
                    <div>
                        <p class="text-xl font-bold text-[#1e3a5f]"><?= e($profil_nama) ?></p>
                        <p class="mt-1 text-sm capitalize text-gray-600"><?= e($profil_peran) ?></p>
                    </div>
                </div>

                <?php if ($user['role'] === 'siswa' && !$ada_siswa): ?>
                    <p class="border-b border-gray-100 bg-gray-50/70 px-6 py-3 text-xs text-gray-500">
                        Data siswa belum terhubung dengan akun ini.
                    </p>
                <?php endif; ?>

                <dl class="divide-y divide-gray-100">
                    <?php if ($user['role'] === 'siswa'): ?>
                        <?= baris_profil('Nama Lengkap', e($profil_nama)) ?>
                        <?= baris_profil('NISN / Username', profil_tampil($profil_nisn)) ?>
                        <?= baris_profil('NIS', profil_tampil($profil_nis)) ?>
                        <?= baris_profil('Kelas', profil_tampil($profil_kelas)) ?>
                        <?= baris_profil('Jurusan', profil_tampil($profil_jurusan)) ?>
                        <?= baris_profil('Tahun Ajaran', profil_tampil($profil_tahun)) ?>
                        <?= baris_profil('Jenis Kelamin', profil_tampil($profil_kelamin)) ?>
                        <?= baris_profil('Alamat', profil_tampil($profil_alamat)) ?>
                        <?= baris_profil('No. HP', profil_tampil($profil_hp)) ?>
                        <?= baris_profil('Wali Kelas', profil_tampil($profil_wali)) ?>
                        <?= baris_profil('Email', profil_tampil($profil_email)) ?>
                        <?= baris_profil('Peran', profil_tampil(ucfirst($profil_peran))) ?>
                        <?= baris_profil('Status Akun', profil_tampil(ucfirst($profil_status))) ?>
                    <?php elseif ($user['role'] === 'guru'): ?>
                        <?= baris_profil('Nama Lengkap', e($profil_nama)) ?>
                        <?= baris_profil('Username', profil_tampil($profil_nisn)) ?>
                        <?= baris_profil('Email', profil_tampil($profil_email)) ?>
                        <?= baris_profil('No. HP', profil_tampil($profil_hp)) ?>
                        <?= baris_profil('Alamat', profil_tampil($profil_alamat)) ?>
                        <?= baris_profil('Kelas Binaan', $daftar_kelas_binaan ? implode('<br>', $daftar_kelas_binaan) : 'Belum ada kelas binaan') ?>
                        <?= baris_profil('Jumlah Siswa Binaan', $daftar_kelas_binaan ? (string)$jumlah_siswa_binaan : '-') ?>
                        <?= baris_profil('Peran', profil_tampil(ucfirst($profil_peran))) ?>
                        <?= baris_profil('Status Akun', profil_tampil(ucfirst($profil_status))) ?>
                    <?php else: ?>
                        <?= baris_profil('Nama Lengkap', e($profil_nama)) ?>
                        <?= baris_profil('Username', profil_tampil($profil_nisn)) ?>
                        <?= baris_profil('Email', profil_tampil($profil_email)) ?>
                        <?= baris_profil('No. HP', profil_tampil($profil_hp)) ?>
                        <?= baris_profil('Alamat', profil_tampil($profil_alamat)) ?>
                        <?= baris_profil('Cakupan Akses', 'Seluruh data sekolah') ?>
                        <?= baris_profil('Peran', profil_tampil(ucfirst($profil_peran))) ?>
                        <?= baris_profil('Status Akun', profil_tampil(ucfirst($profil_status))) ?>
                    <?php endif; ?>
                </dl>
            </div>

            <?php form_modal_start('edit_profil', 'Edit Profil', 'Ubah data kontak dan kata sandi akun.'); ?>
                <form method="POST" action="">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="simpan_profil" value="1">

                    <?php if ($errors): ?>
                        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                            <p class="font-semibold">Perubahan belum disimpan.</p>
                            <ul class="mt-1 list-disc pl-5">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= e($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <h4 class="text-sm font-bold text-[#1e3a8a]">Data Kontak</h4>
                    <p class="mt-0.5 text-xs text-gray-500"><?= $is_staff ? 'Perubahan tersimpan pada akun.' : 'Perubahan tersimpan pada akun. Data siswa yang terhubung ikut disinkronkan.' ?></p>

                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="profil_email" class="mb-1 block text-xs font-semibold text-gray-700">Email</label>
                            <input id="profil_email" name="email" type="email" autocomplete="email" maxlength="100" value="<?= e($form_email) ?>" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-800 focus:border-[#0073E6] focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                        </div>

                        <div>
                            <label for="profil_no_hp" class="mb-1 block text-xs font-semibold text-gray-700">Nomor HP</label>
                            <input id="profil_no_hp" name="no_hp" type="tel" autocomplete="tel" maxlength="20" value="<?= e($form_no_hp) ?>" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-800 focus:border-[#0073E6] focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                        </div>

                        <div class="sm:col-span-2">
                            <label for="profil_alamat" class="mb-1 block text-xs font-semibold text-gray-700">Alamat</label>
                            <textarea id="profil_alamat" name="alamat" rows="2" maxlength="500" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-800 focus:border-[#0073E6] focus:outline-none focus:ring-2 focus:ring-[#0073E6]"><?= e($form_alamat) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-6 border-t border-gray-100 pt-5">
                        <h4 class="text-sm font-bold text-[#1e3a8a]">Kata Sandi</h4>
                        <p id="catatanPassword" class="mt-0.5 text-xs text-gray-500">Kosongkan semua kolom jika kata sandi tidak ingin diubah.</p>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="password_lama" class="mb-1 block text-xs font-semibold text-gray-700">Password Lama</label>
                                <input id="password_lama" name="password_lama" type="password" autocomplete="current-password" aria-describedby="catatanPassword" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-800 focus:border-[#0073E6] focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                            </div>
                            <div>
                                <label for="password_baru" class="mb-1 block text-xs font-semibold text-gray-700">Password Baru</label>
                                <input id="password_baru" name="password_baru" type="password" autocomplete="new-password" minlength="6" aria-describedby="catatanPassword" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-800 focus:border-[#0073E6] focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                            </div>
                            <div class="sm:col-span-2">
                                <label for="konfirmasi_password" class="mb-1 block text-xs font-semibold text-gray-700">Konfirmasi Password Baru</label>
                                <input id="konfirmasi_password" name="konfirmasi_password" type="password" autocomplete="new-password" minlength="6" aria-describedby="catatanPassword" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-800 focus:border-[#0073E6] focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex gap-2">
                        <button type="button" data-form-close class="min-h-[48px] flex-1 rounded-xl border border-gray-200 text-sm font-bold text-gray-600 transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6]">Batal</button>
                        <button type="submit" class="min-h-[48px] flex-1 rounded-xl bg-[#1e3a5f] text-sm font-bold text-white transition hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6] focus-visible:ring-offset-2">Simpan Perubahan</button>
                    </div>
                </form>
            <?php form_modal_end(); ?>

            <?php if ($errors): ?>
                <script>window.bukaForm && window.bukaForm('edit_profil');</script>
            <?php endif; ?>
        </main>
    </div>

    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
