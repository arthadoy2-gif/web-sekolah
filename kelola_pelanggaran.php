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

// Logika Fungsi Database[cite: 12]
function jalankan($conn, $sql, $types = '', $params = []) {
    $stmt = mysqli_prepare($conn, $sql);
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    return $stmt;
}
function ambil_satu($conn, $sql, $types = '', $params = []) {
    return mysqli_fetch_assoc(mysqli_stmt_get_result(jalankan($conn, $sql, $types, $params)));
}
function ambil_semua($conn, $sql, $types = '', $params = []) {
    return mysqli_fetch_all(mysqli_stmt_get_result(jalankan($conn, $sql, $types, $params)), MYSQLI_ASSOC);
}

// Hanya admin yang boleh mengelola data master[cite: 12]
$user = ambil_satu($conn, "SELECT id, nama, role, status FROM users WHERE id = ?", "i", [$_SESSION['user_id']]);
if (!$user || $user['status'] !== 'aktif' || $user['role'] !== 'admin') {
    http_response_code(403);
    $pesanAkses = "Akses ditolak. Halaman ini khusus admin.";
    include 'akses_ditolak.php';
    exit;
}
$is_staff = true;

semester_tolak_ubah($conn, 'kelola_pelanggaran.php', 'Aturan pelanggaran');

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];

$filter_kat = (int)($_GET['kat'] ?? 0);
$back = 'kelola_pelanggaran.php' . ($filter_kat ? '?kat=' . $filter_kat : '');

[$cari, $filter, $halaman] = master_param(['kategori', 'status']);

// Kompatibilitas tautan lama ?kat=ID tetap mengisi filter kategori.
if ($filter_kat > 0 && $filter['kategori'] === '') {
    $kat_terpilih = ambil_satu($conn, "SELECT nama_kategori FROM kategori_pelanggaran WHERE id = ?", "i", [$filter_kat]);
    if ($kat_terpilih) {
        $filter['kategori'] = $kat_terpilih['nama_kategori'];
        $_GET['kategori'] = $filter['kategori'];
    }
}

// ---------- Proses form[cite: 12] ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok = ''; $err = '';
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        $err = 'Formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            switch ($_POST['aksi'] ?? '') {
                case 'simpan_kategori':
                    $id   = (int)($_POST['id'] ?? 0);
                    $nama = trim($_POST['nama_kategori'] ?? '');
                    $desk = trim($_POST['deskripsi'] ?? '');
                    if ($nama === '') throw new Exception('Nama kategori wajib diisi.');
                    if ($id > 0) {
                        jalankan($conn, "UPDATE kategori_pelanggaran SET nama_kategori = ?, deskripsi = ? WHERE id = ?", "ssi", [$nama, $desk, $id]);
                    } else {
                        jalankan($conn, "INSERT INTO kategori_pelanggaran (nama_kategori, deskripsi) VALUES (?, ?)", "ss", [$nama, $desk]);
                    }
                    $ok = 'Kategori disimpan.';
                    break;
                case 'hapus_kategori':
                    $id = (int)($_POST['id'] ?? 0);
                    $n = ambil_satu($conn, "SELECT COUNT(*) AS n FROM pelanggaran WHERE kategori_id = ?", "i", [$id])['n'];
                    if ($n > 0) throw new Exception('Kategori ini masih punya jenis pelanggaran, jadi tidak bisa dihapus.');
                    jalankan($conn, "DELETE FROM kategori_pelanggaran WHERE id = ?", "i", [$id]);
                    $ok = 'Kategori dihapus.';
                    break;
                case 'simpan_pelanggaran':
                    $id     = (int)($_POST['id'] ?? 0);
                    $kat    = (int)($_POST['kategori_id'] ?? 0);
                    $nama   = trim($_POST['nama_pelanggaran'] ?? '');
                    $poin   = (int)($_POST['poin'] ?? 0);
                    $desk   = trim($_POST['deskripsi'] ?? '');
                    $status = ($_POST['status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
                    if ($kat <= 0) throw new Exception('Pilih kategori dulu.');
                    if ($nama === '') throw new Exception('Nama pelanggaran wajib diisi.');
                    if ($poin < 0) throw new Exception('Poin tidak boleh negatif.');
                    $desk = $desk === '' ? null : $desk;
                    if ($id > 0) {
                        jalankan($conn, "UPDATE pelanggaran SET kategori_id = ?, nama_pelanggaran = ?, poin = ?, deskripsi = ?, status = ? WHERE id = ?", "isissi", [$kat, $nama, $poin, $desk, $status, $id]);
                    } else {
                        jalankan($conn, "INSERT INTO pelanggaran (kategori_id, nama_pelanggaran, poin, deskripsi, status) VALUES (?, ?, ?, ?, ?)", "isiss", [$kat, $nama, $poin, $desk, $status]);
                    }
                    $ok = 'Jenis pelanggaran disimpan.';
                    break;
                case 'toggle_pelanggaran':
                    $id = (int)($_POST['id'] ?? 0);
                    jalankan($conn, "UPDATE pelanggaran SET status = IF(status = 'aktif', 'nonaktif', 'aktif') WHERE id = ?", "i", [$id]);
                    $ok = 'Status pelanggaran diubah.';
                    break;
            }
        } catch (mysqli_sql_exception $ex) {
            $err = 'Gagal menyimpan ke database. Coba lagi.';
        } catch (Exception $ex) {
            $err = $ex->getMessage();
        }
    }
    $_SESSION['flash'] = ['ok' => $ok, 'err' => $err];
    header("Location: " . $back);
    exit;
}

$flash = $_SESSION['flash'] ?? ['ok' => '', 'err' => ''];
unset($_SESSION['flash']);

// ---------- Data untuk tampilan[cite: 12] ----------
$kategori = ambil_semua($conn, "
    SELECT k.id, k.nama_kategori, k.deskripsi, COUNT(p.id) AS jumlah
    FROM kategori_pelanggaran k
    LEFT JOIN pelanggaran p ON p.kategori_id = k.id
    GROUP BY k.id, k.nama_kategori, k.deskripsi
    ORDER BY k.id");

// Kartu kategori: 3 per halaman; daftar lengkap tetap dipakai form dan filter.
$kat_per_halaman = 3;
$total_kategori = count($kategori);
$total_kat_halaman = max(1, (int)ceil($total_kategori / $kat_per_halaman));
$kat_halaman = max(1, (int)($_GET['kat_halaman'] ?? 1));
$kat_halaman = min($kat_halaman, $total_kat_halaman);
$kat_offset = ($kat_halaman - 1) * $kat_per_halaman;
$kategori_tampil = array_slice($kategori, $kat_offset, $kat_per_halaman);

// Jenis pelanggaran: 10 per halaman + pencarian dan filter.
$per_halaman = 10;

$where_pelanggaran = master_kondisi(
    $conn,
    $cari,
    ['p.nama_pelanggaran', 'p.deskripsi'],
    $filter,
    ['kategori' => 'k.nama_kategori', 'status' => 'p.status']
);

$base_pelanggaran = "
    FROM pelanggaran p
    JOIN kategori_pelanggaran k ON k.id = p.kategori_id
    $where_pelanggaran
";

$hitungan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total $base_pelanggaran"));
$total_data = (int)$hitungan['total'];
$total_halaman = max(1, (int)ceil($total_data / $per_halaman));
$halaman = min($halaman, $total_halaman);
$offset = ($halaman - 1) * $per_halaman;

$q_pelanggaran = mysqli_query($conn, "
    SELECT p.*, k.nama_kategori
    $base_pelanggaran
    ORDER BY k.id, p.poin DESC, p.nama_pelanggaran
    LIMIT $offset, $per_halaman
");

$daftar = [];
while ($r = mysqli_fetch_assoc($q_pelanggaran)) {
    $daftar[] = $r;
}

$base_params = [
    'cari' => $cari,
    'kategori' => $filter['kategori'],
    'status' => $filter['status'],
    'kat_halaman' => $kat_halaman,
];

$base_params_kategori = [
    'cari' => $cari,
    'kategori' => $filter['kategori'],
    'status' => $filter['status'],
    'halaman' => $halaman,
];

function render_baris_pelanggaran($rows, $back, $csrf, $filter_kat)
{
    if (empty($rows)) {
        return '<tr><td colspan="5" class="px-2 py-8 text-center text-gray-400">Belum ada jenis pelanggaran di sini.</td></tr>';
    }

    $html = '';
    foreach ($rows as $p) {
        $html .= '<tr class="hover:bg-gray-50/50 transition ' . ($p['status'] === 'nonaktif' ? 'opacity-50' : '') . '">';
        $html .= '<td class="py-3 px-2"><p class="text-gray-800 font-medium">' . e($p['nama_pelanggaran']) . '</p>';
        if ($p['deskripsi']) {
            $html .= '<p class="text-xs text-gray-500 mt-0.5">' . e($p['deskripsi']) . '</p>';
        }
        $html .= '</td>';
        $html .= '<td class="py-3 px-2 text-gray-500 whitespace-nowrap text-xs">' . e($p['nama_kategori']) . '</td>';
        $html .= '<td class="py-3 px-2 text-right font-bold text-orange-500">+' . e($p['poin']) . '</td>';
        $html .= '<td class="py-3 px-2 text-gray-500 text-xs"><span class="px-2 py-1 rounded-md ' . ($p['status'] === 'aktif' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600') . '">' . strtoupper(e($p['status'])) . '</span></td>';
        $html .= '<td class="py-3 px-2 text-right whitespace-nowrap"><div class="flex items-center justify-end gap-2">';
        $html .= '<button type="button" class="aksi-trigger w-10 h-10 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-[#1e3a5f] hover:bg-gray-100 transition" aria-haspopup="true" aria-expanded="false" aria-controls="aksiMenu" aria-label="Menu aksi untuk ' . e($p['nama_pelanggaran']) . '" title="Aksi">';
        $html .= '<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="12" cy="19" r="2"></circle></svg></button>';
        $html .= '<div class="aksi-holder">';
        $html .= '<a href="?edit_p=' . (int)$p['id'] . ($filter_kat ? '&kat=' . $filter_kat : '') . '" class="bg-gray-100 text-gray-700 hover:bg-gray-200 font-semibold transition border border-gray-100">Ubah</a>';
        $html .= '<form method="POST" action="' . e($back) . '" class="inline">';
        $html .= '<input type="hidden" name="csrf" value="' . e($csrf) . '">';
        $html .= '<input type="hidden" name="aksi" value="toggle_pelanggaran">';
        $html .= '<input type="hidden" name="id" value="' . (int)$p['id'] . '">';
        $html .= '<button type="submit" class="font-semibold transition border ' . ($p['status'] === 'aktif' ? 'bg-red-50 text-red-500 hover:text-red-700 border-red-100' : 'bg-green-50 text-green-600 hover:text-green-700 border-green-100') . '">';
        $html .= $p['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan';
        $html .= '</button></form>';
        $html .= '</div></div></td></tr>';
    }

    return $html;
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_pelanggaran($daftar, $back, $csrf, $filter_kat),
        'info' => master_info('jenis pelanggaran', $total_data, $offset, count($daftar)),
        'halaman' => master_halaman($halaman, $total_halaman, $base_params),
    ]);
    exit;
}

$edit_k = null; $edit_p = null;
if (isset($_GET['edit_k'])) $edit_k = ambil_satu($conn, "SELECT * FROM kategori_pelanggaran WHERE id = ?", "i", [(int)$_GET['edit_k']]);
if (isset($_GET['edit_p'])) $edit_p = ambil_satu($conn, "SELECT * FROM pelanggaran WHERE id = ?", "i", [(int)$_GET['edit_p']]);

$input = "w-full px-3 py-2.5 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#3b82f6] text-sm";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pelanggaran - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="autocomplete.js" defer></script>
    <script src="tabel_master.js" defer></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
    <style>
    /* Sidebar drawer di HP: sembunyi/tampil lewat tombol menu */
    #sidebarBtn:focus-visible { outline: 3px solid #0B4F7C; outline-offset: 2px; }
    @media (max-width: 767px) {
      #portalSidebar { position: fixed; top: 0; left: 0; bottom: 0; z-index: 40; display: flex !important; transform: translateX(-105%); transition: transform .25s ease; box-shadow: 0 0 40px rgba(0,0,0,.18); }
      body.sidebar-open #portalSidebar { transform: none; }
      #sidebarScrim { position: fixed; inset: 0; z-index: 30; background: rgba(15,35,55,.45); }
      #sidebarScrim[hidden] { display: none; }
    }
    @media (prefers-reduced-motion: reduce) { #portalSidebar { transition: none; } }
    </style>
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
        
        <!-- Sidebar -->
       <?php include 'sidebar.php'; ?>

        <!-- Main Content Area -->
        <main class="flex-1 p-6 md:p-10 overflow-y-auto">
            
            <div class="mb-8">
                <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">Kelola Pelanggaran</h2>
                <p class="text-sm text-gray-500">Atur kategori dan daftar pelanggaran tata tertib.</p>
            </div>

            <?php if ($flash['ok']): ?>
                <div class="bg-green-50 border-l-4 border-green-500 text-green-700 p-3 rounded-r-lg text-sm mb-4 shadow-sm"><?= e($flash['ok']) ?></div>
            <?php endif; ?>
            <?php if ($flash['err']): ?>
                <div class="bg-red-50 border-l-4 border-red-500 text-red-600 p-3 rounded-r-lg text-sm mb-4 shadow-sm"><?= e($flash['err']) ?></div>
            <?php endif; ?>

            <!-- Kategori -->
            <section class="bg-white rounded-2xl p-6 shadow-sm mb-6 border border-gray-200">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h3 class="font-bold text-[#1e3a5f]">Kategori</h3>
                    <button type="button" data-form-open="kategori" class="inline-flex items-center gap-2 min-h-[44px] bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold px-4 py-2.5 rounded-xl text-sm shadow-sm transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6Z" /></svg>
                        Tambah Kategori
                    </button>
                </div>

                <div class="grid md:grid-cols-3 gap-3 mb-6">
                    <?php foreach ($kategori_tampil as $k): ?>
                        <div class="border border-gray-100 bg-gray-50/50 rounded-xl p-4 flex flex-col justify-between">
                            <div>
                                <p class="font-semibold text-gray-800"><?= e($k['nama_kategori']) ?></p>
                                <p class="text-xs text-gray-500 mt-1"><?= e($k['deskripsi']) ?></p>
                                <p class="text-xs text-[#3b82f6] mt-2 font-medium"><?= e($k['jumlah']) ?> jenis pelanggaran</p>
                            </div>
                            <div class="flex gap-3 mt-3 text-sm">
                                <a href="?edit_k=<?= (int)$k['id'] ?>" class="text-[#1e3a8a] font-semibold hover:underline">Ubah</a>
                                <form method="POST" onsubmit="return confirm('Hapus kategori ini?')">
                                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="aksi" value="hapus_kategori">
                                    <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                                    <button class="text-red-500 font-semibold hover:underline">Hapus</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$kategori_tampil): ?>
                        <p class="text-sm text-gray-500 md:col-span-3">Belum ada kategori. Tambahkan lewat tombol <span class="font-semibold">Tambah Kategori</span> di atas.</p>
                    <?php endif; ?>
                </div>

                <?php if ($total_kategori > 0): ?>
                    <div>
                        <p class="text-xs text-gray-500 mb-2" role="status"><?= e(master_info('kategori', $total_kategori, $kat_offset, count($kategori_tampil))) ?></p>
                        <?= master_halaman($kat_halaman, $total_kat_halaman, $base_params_kategori, 'kat_halaman') ?>
                    </div>
                <?php endif; ?>

                <?php form_modal_start('kategori', $edit_k ? 'Ubah Kategori' : 'Tambah Kategori Baru', 'Kategori dipakai untuk mengelompokkan jenis pelanggaran.'); ?>
                    <form method="POST">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="aksi" value="simpan_kategori">
                        <input type="hidden" name="id" value="<?= e($edit_k['id'] ?? 0) ?>">
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Nama kategori</label>
                            <input type="text" name="nama_kategori" required maxlength="100" value="<?= e($edit_k['nama_kategori'] ?? '') ?>" class="<?= $input ?>">
                        </div>
                        <div class="mb-5">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Deskripsi</label>
                            <input type="text" name="deskripsi" value="<?= e($edit_k['deskripsi'] ?? '') ?>" class="<?= $input ?>">
                        </div>
                        <div class="flex gap-2">
                            <?php if ($edit_k): ?>
                                <a href="kelola_pelanggaran.php" class="flex-1 text-center border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</a>
                            <?php else: ?>
                                <button type="button" data-form-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                            <?php endif; ?>
                            <button type="submit" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl text-sm transition shadow-sm min-h-[48px]">
                                <?= $edit_k ? 'Simpan perubahan' : 'Tambah kategori' ?>
                            </button>
                        </div>
                    </form>
                <?php form_modal_end(); ?>
                <?php if ($edit_k): ?>
                    <script>document.addEventListener('DOMContentLoaded', function () { window.bukaForm('kategori'); });</script>
                <?php endif; ?>
            </section>

            <!-- Daftar pelanggaran -->
            <section class="bg-white rounded-2xl p-6 shadow-sm border border-gray-200">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h3 class="font-bold text-[#1e3a5f]">Daftar pelanggaran</h3>
                    <button type="button" data-form-open="pelanggaran" class="inline-flex items-center gap-2 min-h-[44px] bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold px-4 py-2.5 rounded-xl text-sm shadow-sm transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                        Tambah Pelanggaran
                    </button>
                </div>

                <?php form_modal_start('pelanggaran', $edit_p ? 'Ubah Jenis Pelanggaran' : 'Tambah Jenis Pelanggaran', 'Tentukan kategori, poin, dan keterangannya.'); ?>
                    <form method="POST">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="aksi" value="simpan_pelanggaran">
                        <input type="hidden" name="id" value="<?= e($edit_p['id'] ?? 0) ?>">
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Kategori</label>
                            <select name="kategori_id" required class="<?= $input ?>">
                                <option value="">Pilih kategori</option>
                                <?php foreach ($kategori as $k):
                                    $dipilih = ($edit_p['kategori_id'] ?? $filter_kat) == $k['id']; ?>
                                    <option value="<?= (int)$k['id'] ?>" <?= $dipilih ? 'selected' : '' ?>><?= e($k['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Nama pelanggaran</label>
                            <input type="text" name="nama_pelanggaran" required maxlength="150" value="<?= e($edit_p['nama_pelanggaran'] ?? '') ?>" class="<?= $input ?>">
                        </div>
                        <div class="grid grid-cols-2 gap-3 mb-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1">Poin</label>
                                <input type="number" name="poin" required min="0" value="<?= e($edit_p['poin'] ?? 0) ?>" class="<?= $input ?>">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1">Status</label>
                                <select name="status" class="<?= $input ?>">
                                    <option value="aktif" <?= ($edit_p['status'] ?? 'aktif') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                    <option value="nonaktif" <?= ($edit_p['status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-5">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Keterangan (opsional)</label>
                            <input type="text" name="deskripsi" value="<?= e($edit_p['deskripsi'] ?? '') ?>" class="<?= $input ?>">
                        </div>
                        <div class="flex gap-2">
                            <?php if ($edit_p): ?>
                                <a href="<?= e($back) ?>" class="flex-1 text-center border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</a>
                            <?php else: ?>
                                <button type="button" data-form-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                            <?php endif; ?>
                            <button type="submit" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl text-sm transition shadow-sm min-h-[48px]">
                                <?= $edit_p ? 'Simpan' : 'Tambah' ?>
                            </button>
                        </div>
                    </form>
                <?php form_modal_end(); ?>
                <?php if ($edit_p): ?>
                    <script>document.addEventListener('DOMContentLoaded', function () { window.bukaForm('pelanggaran'); });</script>
                <?php endif; ?>

                <div class="mt-6">
                    <form method="GET" action="" id="filterForm" class="flex flex-col gap-2" role="search">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative min-w-[200px] flex-1">
                                <input type="text" id="liveCari" name="cari" value="<?= e($cari) ?>" placeholder="Cari pelanggaran..." autocomplete="off" aria-label="Cari daftar pelanggaran" class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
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
                                    <input type="text" name="kategori" data-filter data-autocomplete="daftarKategoriPelanggaran" data-semua="Semua Kategori" value="<?= e($filter['kategori']) ?>" placeholder="Kategori (ketik/cari)" autocomplete="off" aria-label="Filter kategori" class="w-full min-h-[44px] px-3 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarKategoriPelanggaran" hidden>
                                        <?php foreach ($kategori as $k): ?><option value="<?= e($k['nama_kategori']) ?>"></option><?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="relative min-w-[180px] flex-1">
                                    <input type="text" name="status" data-filter data-autocomplete="daftarStatusPelanggaran" data-semua="Semua Status" value="<?= e($filter['status']) ?>" placeholder="Status (ketik/cari)" autocomplete="off" aria-label="Filter status" class="w-full min-h-[44px] px-3 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarStatusPelanggaran" hidden>
                                        <option value="aktif"></option>
                                        <option value="nonaktif"></option>
                                    </datalist>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="overflow-x-auto mt-4">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 border-b border-gray-200 uppercase text-[10px] font-bold tracking-wider">
                                <th class="pb-3 px-2">Pelanggaran</th>
                                <th class="pb-3 px-2">Kategori</th>
                                <th class="pb-3 px-2 text-right">Poin</th>
                                <th class="pb-3 px-2">Status</th>
                                <th class="pb-3 px-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100" id="masterBody">
                            <?= render_baris_pelanggaran($daftar, $back, $csrf, $filter_kat) ?>
                        </tbody>
                    </table>
                </div>

                <div class="pt-4">
                    <p id="hasilCount" class="text-xs text-gray-500 mb-2" role="status"><?= e(master_info('jenis pelanggaran', $total_data, $offset, count($daftar))) ?></p>
                    <div id="halamanArea"><?= master_halaman($halaman, $total_halaman, $base_params) ?></div>
                </div>
            </section>
        </main>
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
<?php include 'aksi_menu.php'; ?>
</body>
</html>