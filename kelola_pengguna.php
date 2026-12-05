<?php
session_start();
require 'koneksi.php';
require_once 'semester.php';
require_once 'modal_form.php';
require_once 'tabel_master.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// Cek hak akses & Ambil data user
$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id"));

// KHUSUS ADMIN
if (!$user || $user['status'] !== 'aktif' || $user['role'] !== 'admin') {
    $pesanAkses = "Akses ditolak. Halaman ini khusus Administrator.";
    include 'akses_ditolak.php';
    exit;
}
$is_staff = true;

semester_tolak_ubah($conn, 'kelola_pengguna.php', 'Data pengguna');

// Proses Simpan Pengguna Baru
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan'])) {
    $nama = mysqli_real_escape_string($conn, $_POST['nama']);
    $nisn = mysqli_real_escape_string($conn, $_POST['nisn']);
    $role = mysqli_real_escape_string($conn, $_POST['role']);
    $password_raw = $_POST['password'];
    $hash = password_hash($password_raw, PASSWORD_DEFAULT);

    // Cek duplikasi NISN
    $cek = mysqli_query($conn, "SELECT id FROM users WHERE NISN = '$nisn'");
    if (mysqli_num_rows($cek) > 0) {
        flash('error', 'Gagal: NISN / Username tersebut sudah terdaftar!');
    } else {
        $query = "INSERT INTO users (NISN, password, nama, role, status) VALUES ('$nisn', '$hash', '$nama', '$role', 'aktif')";
        if (mysqli_query($conn, $query)) {
            flash('success', 'Pengguna baru berhasil ditambahkan!');
        } else {
            flash('error', 'Gagal menambahkan pengguna: ' . mysqli_error($conn));
        }
    }
    header("Location: kelola_pengguna.php");
    exit;
}

// Proses Hapus Pengguna
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    if ($id_hapus != $user_id) { // Mencegah admin menghapus akunnya sendiri
        mysqli_query($conn, "DELETE FROM users WHERE id = $id_hapus");
        flash('success', 'Akun pengguna berhasil dihapus!');
    } else {
        flash('error', 'Gagal: tidak bisa menghapus akun sendiri!');
    }
    header("Location: kelola_pengguna.php");
    exit;
}

// Proses Edit Pengguna
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_pengguna'])) {
    $id_edit = (int)$_POST['id'];
    $lama = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, NISN, nama, role FROM users WHERE id = $id_edit"));
    if (!$lama) {
        flash('error', 'Akun pengguna tidak ditemukan!');
        header("Location: kelola_pengguna.php");
        exit;
    }

    $nama = trim($_POST['nama'] ?? '');
    $nisn = trim($_POST['nisn'] ?? '');
    $role = $_POST['role'] ?? '';
    $password_raw = (string)($_POST['password'] ?? '');

    // Akun sendiri: role dikunci agar tidak mengunci diri sendiri dari halaman ini
    if ($id_edit === $user_id) {
        $role = $lama['role'];
    }

    if ($nama === '' || $nisn === '' || !in_array($role, ['admin', 'guru', 'siswa'], true)) {
        flash('error', 'Gagal: nama, NISN / username, dan role wajib diisi dengan benar!');
        header("Location: kelola_pengguna.php");
        exit;
    }

    $nama_esc = mysqli_real_escape_string($conn, $nama);
    $nisn_esc = mysqli_real_escape_string($conn, $nisn);

    $q_dup = mysqli_query($conn, "SELECT id FROM users WHERE NISN = '$nisn_esc' AND id <> $id_edit");
    if (mysqli_num_rows($q_dup) > 0) {
        flash('error', 'Gagal: NISN / Username tersebut sudah dipakai akun lain!');
        header("Location: kelola_pengguna.php");
        exit;
    }

    // Jaga tautan ke data siswa bila akun ini terhubung ke satu siswa
    $nisn_lama = (string)$lama['NISN'];
    $siswa_linked = null;
    if ($nisn_lama !== '') {
        $siswa_linked = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM siswa WHERE nisn = '" . mysqli_real_escape_string($conn, $nisn_lama) . "' LIMIT 1"));
    }
    if ($siswa_linked && $nisn !== $nisn_lama) {
        $q_siswa = mysqli_query($conn, "SELECT id FROM siswa WHERE nisn = '$nisn_esc' AND id <> {$siswa_linked['id']}");
        if (mysqli_num_rows($q_siswa) > 0) {
            flash('error', 'Gagal: NISN tersebut sudah dipakai siswa lain!');
            header("Location: kelola_pengguna.php");
            exit;
        }
    }

    $pass_sql = '';
    if ($password_raw !== '') {
        $hash = mysqli_real_escape_string($conn, password_hash($password_raw, PASSWORD_DEFAULT));
        $pass_sql = ", password = '$hash'";
    }

    if (!mysqli_query($conn, "UPDATE users SET nama = '$nama_esc', NISN = '$nisn_esc', role = '$role'$pass_sql WHERE id = $id_edit")) {
        flash('error', 'Gagal memperbarui akun: ' . mysqli_error($conn));
        header("Location: kelola_pengguna.php");
        exit;
    }

    if ($siswa_linked) {
        if ($nisn !== $nisn_lama) {
            mysqli_query($conn, "UPDATE siswa SET nisn = '$nisn_esc' WHERE id = {$siswa_linked['id']}");
        }
        mysqli_query($conn, "UPDATE siswa SET nama = '$nama_esc' WHERE id = {$siswa_linked['id']}");
    }

    flash('success', 'Akun pengguna berhasil diperbarui!');
    header("Location: kelola_pengguna.php");
    exit;
}

// Proses Aktif / Nonaktifkan Akun
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['akun_status'])) {
    $id_akun = (int)$_POST['id_akun'];
    if ($id_akun === $user_id) {
        flash('error', 'Gagal: tidak bisa menonaktifkan akun sendiri!');
        header("Location: kelola_pengguna.php");
        exit;
    }
    $akun = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, nama, status FROM users WHERE id = $id_akun"));
    if (!$akun) {
        flash('error', 'Akun pengguna tidak ditemukan!');
        header("Location: kelola_pengguna.php");
        exit;
    }
    $baru = ($akun['status'] === 'aktif') ? 'nonaktif' : 'aktif';
    mysqli_query($conn, "UPDATE users SET status = '$baru' WHERE id = $id_akun");
    flash('success', $baru === 'aktif'
        ? 'Akun "' . $akun['nama'] . '" berhasil diaktifkan!'
        : 'Akun "' . $akun['nama'] . '" berhasil dinonaktifkan!');
    header("Location: kelola_pengguna.php");
    exit;
}

// Ambil daftar pengguna (10 per halaman + filter)
$per_halaman = 10;
[$cari, $filter, $halaman] = master_param(['role', 'status']);

$where_users = master_kondisi(
    $conn,
    $cari,
    ['nama', 'NISN'],
    $filter,
    ['role' => 'role', 'status' => 'status']
);

$base_users = "FROM users $where_users";

$hitungan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total $base_users"));
$total_data = (int)$hitungan['total'];
$total_halaman = max(1, (int)ceil($total_data / $per_halaman));
$halaman = min($halaman, $total_halaman);
$offset = ($halaman - 1) * $per_halaman;

$q_users = mysqli_query($conn, "
    SELECT id, NISN, nama, role, status
    $base_users
    ORDER BY role ASC, nama ASC
    LIMIT $offset, $per_halaman
");

$rows_users = [];
while ($r = mysqli_fetch_assoc($q_users)) {
    $rows_users[] = $r;
}

$base_params = ['cari' => $cari, 'role' => $filter['role'], 'status' => $filter['status']];

function render_baris_pengguna($rows, $user_id)
{
    if (empty($rows)) {
        return '<tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada data pengguna.</td></tr>';
    }

    $html = '';
    foreach ($rows as $row) {
        $dataPg = e(json_encode([
            'id' => (int)$row['id'],
            'nama' => (string)$row['nama'],
            'nisn' => (string)$row['NISN'],
            'role' => (string)$row['role'],
            'sendiri' => ($row['id'] == $user_id),
        ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP));

        $html .= '<tr class="hover:bg-gray-50/50 transition">';
        $html .= '<td class="px-4 py-3 font-semibold text-gray-800">' . e($row['nama']);
        if ($row['id'] == $user_id) {
            $html .= '<span class="text-[10px] ml-1 bg-blue-100 text-blue-700 px-1.5 py-0.5 rounded">Anda</span>';
        }
        $html .= '</td>';
        $html .= '<td class="px-4 py-3 text-gray-600 font-medium">' . e($row['NISN']) . '</td>';
        $html .= '<td class="px-4 py-3 text-gray-500 text-xs capitalize">' . e($row['role']) . '</td>';
        $html .= '<td class="px-4 py-3 text-center"><span class="px-2 py-1 text-xs font-semibold rounded-md ' . ($row['status'] == 'aktif' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700') . '">' . strtoupper(e($row['status'])) . '</span></td>';
        $html .= '<td class="px-4 py-3"><div class="flex items-center justify-end gap-2">';
        $html .= '<button type="button" class="aksi-trigger w-10 h-10 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-[#1e3a5f] hover:bg-gray-100 transition" aria-haspopup="true" aria-expanded="false" aria-controls="aksiMenu" aria-label="Menu aksi untuk ' . e($row['nama']) . '" title="Aksi">';
        $html .= '<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="12" cy="19" r="2"></circle></svg></button>';
        $html .= '<div class="aksi-holder">';
        $html .= '<button type="button" data-pg-row=\'' . $dataPg . '\' class="bg-gray-100 text-gray-700 hover:bg-gray-200 font-semibold transition border border-gray-100">Edit</button>';

        if ($row['id'] != $user_id) {
            $confirm = $row['status'] == 'aktif'
                ? 'Nonaktifkan akun ini? Ia tidak akan bisa masuk sampai diaktifkan lagi.'
                : 'Aktifkan kembali akun ini?';
            $html .= '<form method="POST" action="" class="inline" onsubmit="return confirm(\'' . e($confirm) . '\')">';
            $html .= '<input type="hidden" name="id_akun" value="' . (int)$row['id'] . '">';
            $html .= '<button type="submit" name="akun_status" value="1" class="font-semibold transition border ' . ($row['status'] == 'aktif' ? 'bg-red-50 text-red-500 hover:text-red-700 border-red-100' : 'bg-green-50 text-green-600 hover:text-green-700 border-green-100') . '">';
            $html .= $row['status'] == 'aktif' ? 'Nonaktifkan Akun' : 'Aktifkan Akun';
            $html .= '</button></form>';
            $html .= '<a href="?hapus=' . (int)$row['id'] . '" onclick="return confirm(\'Hapus akun ini secara permanen?\')" class="text-red-500 hover:text-red-700 font-semibold bg-red-50 transition border border-red-100">Hapus Akun</a>';
        }

        $html .= '</div></div></td></tr>';
    }

    return $html;
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_pengguna($rows_users, $user_id),
        'info' => master_info('pengguna', $total_data, $offset, count($rows_users)),
        'halaman' => master_halaman($halaman, $total_halaman, $base_params),
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengguna - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="autocomplete.js" defer></script>
    <script src="tabel_master.js" defer></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#f8fafc] min-h-screen flex flex-col">

    <!-- Header Top Bar -->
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

    <!-- Layout Wrapper -->
    <div class="flex flex-1 overflow-hidden">
        
        <!-- Sidebar Terintegrasi -->
        <?php include 'sidebar.php'; ?>

        <!-- Main Content Area -->
        <main class="flex-1 p-6 md:p-10 overflow-y-auto">
            
            <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
                <div>
                    <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">Kelola Pengguna</h2>
                    <p class="text-sm text-gray-500">Atur akun akses untuk Admin, Guru, dan Siswa.</p>
                </div>
                <button type="button" data-form-open="pengguna" class="inline-flex items-center gap-2 min-h-[44px] bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold px-4 py-2.5 rounded-xl text-sm shadow-sm transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z" /></svg>
                    Buat Akun
                </button>
            </div>

            <?php form_modal_start('pengguna', 'Buat Akun Baru', 'Akun untuk Admin, Guru, atau Siswa.'); ?>
                    <form method="POST" action="">
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap</label>
                            <input type="text" name="nama" required class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">NISN / Username</label>
                            <input type="text" name="nisn" required class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm" placeholder="Contoh: 12345678 / admin123">
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Password</label>
                            <input type="password" name="password" required class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                        </div>

                        <div class="mb-6">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Role Akses</label>
                            <select name="role" required class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                                <option value="guru">Guru / Wali Kelas</option>
                                <option value="admin">Administrator</option>
                                <option value="siswa">Siswa</option>
                            </select>
                        </div>

                    <div class="flex gap-2">
                        <button type="button" data-form-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                        <button type="submit" name="simpan" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl transition text-sm min-h-[48px]">Buat Akun</button>
                    </div>
                    </form>
            <?php form_modal_end(); ?>

                <!-- Tabel Daftar Pengguna -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200">
                    <h3 class="text-lg font-bold text-[#1e3a8a] mb-4">Daftar Akun Terdaftar</h3>

                    <div class="px-0 pb-4">
                        <form method="GET" action="" id="filterForm" class="flex flex-col gap-2" role="search">
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="relative min-w-[200px] flex-1">
                                    <input type="text" id="liveCari" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama atau NISN..." autocomplete="off" aria-label="Cari pengguna" class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                </div>
                                <button type="button" id="tombolFilter" aria-expanded="false" aria-controls="panelFilter" class="inline-flex items-center gap-2 min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-[#1e3a5f] hover:bg-gray-50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                                    <span id="labelFilter">Filter</span>
                                </button>
                                <button type="button" id="cariReset" class="min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-red-500 hover:bg-red-50">Reset</button>
                            </div>

                            <div id="panelFilter" hidden>
                                <div class="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-white p-3">
                                    <div class="relative min-w-[180px] flex-1">
                                        <input type="text" name="role" data-filter data-autocomplete="daftarRole" data-semua="Semua Role" value="<?= e($filter['role']) ?>" placeholder="Role (ketik/cari)" autocomplete="off" aria-label="Filter role" class="w-full min-h-[44px] px-3 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                        <datalist id="daftarRole" hidden>
                                            <option value="admin"></option>
                                            <option value="guru"></option>
                                            <option value="siswa"></option>
                                        </datalist>
                                    </div>
                                    <div class="relative min-w-[180px] flex-1">
                                        <input type="text" name="status" data-filter data-autocomplete="daftarStatusUser" data-semua="Semua Status" value="<?= e($filter['status']) ?>" placeholder="Status (ketik/cari)" autocomplete="off" aria-label="Filter status" class="w-full min-h-[44px] px-3 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                        <datalist id="daftarStatusUser" hidden>
                                            <option value="aktif"></option>
                                            <option value="nonaktif"></option>
                                        </datalist>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] font-bold tracking-wider rounded-lg border-b border-gray-100">
                                <tr>
                                    <th class="px-4 py-3">Nama</th>
                                    <th class="px-4 py-3">NISN / Username</th>
                                    <th class="px-4 py-3">Role</th>
                                    <th class="px-4 py-3 text-center">Status</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100" id="masterBody">
                                <?= render_baris_pengguna($rows_users, $user_id) ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-4">
                        <p id="hasilCount" class="text-xs text-gray-500 mb-2" role="status"><?= e(master_info('pengguna', $total_data, $offset, count($rows_users))) ?></p>
                        <div id="halamanArea"><?= master_halaman($halaman, $total_halaman, $base_params) ?></div>
                    </div>
                </div>

        </main>
    </div>

    <!-- POPUP EDIT PENGGUNA -->
    <div id="penggunaModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="penggunaModalTitle">
        <div class="absolute inset-0 bg-[#0f2337]/50" data-pg-close></div>
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 max-h-[85vh] overflow-y-auto">
            <div class="flex items-start justify-between gap-4 mb-1">
                <h3 id="penggunaModalTitle" class="text-lg font-bold text-[#1e3a5f]">Edit Akun Pengguna</h3>
                <button type="button" data-pg-close aria-label="Tutup popup" class="w-9 h-9 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-gray-800 text-xl leading-none shrink-0">&times;</button>
            </div>
            <p class="text-sm text-gray-500 mb-4" id="penggunaModalSub">Perbarui data akun.</p>
            <form method="POST" action="">
                <input type="hidden" name="id" id="pgId">
                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap</label>
                    <input type="text" name="nama" id="pgNama" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                </div>
                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">NISN / Username</label>
                    <input type="text" name="nisn" id="pgNisn" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                </div>
                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Role Akses</label>
                    <select name="role" id="pgRole" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm disabled:bg-gray-200 disabled:text-gray-500">
                        <option value="guru">Guru / Wali Kelas</option>
                        <option value="admin">Administrator</option>
                        <option value="siswa">Siswa</option>
                    </select>
                    <p class="text-[10px] text-gray-400 mt-1 hidden" id="pgRoleNote">Role akun sendiri tidak bisa diubah.</p>
                </div>
                <div class="mb-5">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Password Baru</label>
                    <input type="password" name="password" id="pgPass" autocomplete="new-password" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                    <p class="text-[10px] text-gray-400 mt-1">Kosongkan bila password tidak diganti.</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" data-pg-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                    <button type="submit" name="edit_pengguna" value="1" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>
<?php if (!empty($_SESSION['_flash'])): ?>
<script>
(function () {
    var items = <?php echo json_encode(array_values($_SESSION['_flash']), JSON_UNESCAPED_UNICODE); ?>;
    items.forEach(function (it) { if (window.showToast) showToast(it.msg, it.type); });
})();
</script>
<?php unset($_SESSION['_flash']); ?>
<?php endif; ?>
<script>
(function () {
    var modal = document.getElementById('penggunaModal');
    var sub = document.getElementById('penggunaModalSub');
    var roleSel = document.getElementById('pgRole');
    var roleNote = document.getElementById('pgRoleNote');

    function openPg(data) {
        document.getElementById('pgId').value = data.id;
        document.getElementById('pgNama').value = data.nama;
        document.getElementById('pgNisn').value = data.nisn;
        document.getElementById('pgPass').value = '';
        roleSel.value = data.role;
        if (data.sendiri) {
            roleSel.disabled = true;
            roleNote.classList.remove('hidden');
        } else {
            roleSel.disabled = false;
            roleNote.classList.add('hidden');
        }
        sub.textContent = 'Edit akun ' + data.nama + ' (' + data.nisn + ').';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.getElementById('pgNama').focus();
    }
    function closePg() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-pg-row]') : null;
        if (b) openPg(JSON.parse(b.getAttribute('data-pg-row')));
    });
    document.querySelectorAll('[data-pg-close]').forEach(function (b) {
        b.addEventListener('click', closePg);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) closePg();
    });
})();
</script>
<?php include 'aksi_menu.php'; ?>
</body>
</html>