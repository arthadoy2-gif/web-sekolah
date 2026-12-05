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

if (!$user || $user['status'] !== 'aktif' || $user['role'] !== 'admin') {
    $pesanAkses = "Akses ditolak. Halaman ini khusus Administrator.";
    include 'akses_ditolak.php';
    exit;
}
$is_staff = true;

semester_tolak_ubah($conn, 'kelola_kelas.php', 'Data kelas');

// Proses Simpan / Update Kelas
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan'])) {
    $id_kelas = (int)$_POST['id_kelas'];
    $nama_kelas = mysqli_real_escape_string($conn, trim($_POST['nama_kelas']));
    $jurusan_id = (int)$_POST['jurusan_id'];
    $wali_kelas_id = (int)($_POST['wali_kelas_id'] ?? 0);
    $wali_sql = ($wali_kelas_id > 0) ? $wali_kelas_id : "NULL";
    
    if ($nama_kelas === '' || $jurusan_id === 0) {
        flash('error', 'Nama kelas dan jurusan tidak boleh kosong!');
    } elseif ($wali_kelas_id > 0) {
        // Validasi: guru tidak boleh jadi wali kelas di dua kelas berbeda
        $cek_wali = mysqli_query($conn, "SELECT k.id, k.nama_kelas, u.nama FROM kelas k LEFT JOIN users u ON k.wali_kelas_id = u.id WHERE k.wali_kelas_id = $wali_kelas_id AND k.id != $id_kelas LIMIT 1");
        if (mysqli_num_rows($cek_wali) > 0) {
            $kls_lain = mysqli_fetch_assoc($cek_wali);
            flash('error', 'Gagal menyimpan: ' . e($kls_lain['nama']) . ' sudah terpilih sebagai wali kelas di ' . e($kls_lain['nama_kelas']) . '.');
        } else {
            if ($id_kelas > 0) {
                $query = "UPDATE kelas SET nama_kelas = '$nama_kelas', jurusan_id = $jurusan_id, wali_kelas_id = $wali_sql WHERE id = $id_kelas";
                $msg = "Data kelas berhasil diperbarui!";
            } else {
                $query = "INSERT INTO kelas (nama_kelas, jurusan_id, wali_kelas_id) VALUES ('$nama_kelas', $jurusan_id, $wali_sql)";
                $msg = "Kelas baru berhasil ditambahkan!";
            }

            if (mysqli_query($conn, $query)) {
                flash('success', $msg);
            } else {
                flash('error', 'Gagal menyimpan: ' . mysqli_error($conn));
            }
        }
    } else {
        if ($id_kelas > 0) {
            $query = "UPDATE kelas SET nama_kelas = '$nama_kelas', jurusan_id = $jurusan_id, wali_kelas_id = $wali_sql WHERE id = $id_kelas";
            $msg = "Data kelas berhasil diperbarui!";
        } else {
            $query = "INSERT INTO kelas (nama_kelas, jurusan_id, wali_kelas_id) VALUES ('$nama_kelas', $jurusan_id, $wali_sql)";
            $msg = "Kelas baru berhasil ditambahkan!";
        }

        if (mysqli_query($conn, $query)) {
            flash('success', $msg);
        } else {
            flash('error', 'Gagal menyimpan: ' . mysqli_error($conn));
        }
    }
    header("Location: kelola_kelas.php");
    exit;
}

// Proses Hapus Kelas
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    $cek = mysqli_query($conn, "SELECT id FROM siswa WHERE kelas_id = $id_hapus");
    if (mysqli_num_rows($cek) > 0) {
        flash('error', 'Gagal dihapus: Kelas ini masih berisi data siswa! Pindahkan atau hapus siswa tersebut terlebih dahulu.');
    } else {
        mysqli_query($conn, "DELETE FROM kelas WHERE id = $id_hapus");
        flash('success', 'Data kelas berhasil dihapus!');
    }
    header("Location: kelola_kelas.php");
    exit;
}

// Ambil data untuk mode edit
$edit_data = null;
if (isset($_GET['edit'])) {
    $id_edit = (int)$_GET['edit'];
    $edit_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM kelas WHERE id = $id_edit"));
}

// Ambil daftar jurusan untuk dropdown form
$jurusan_q = mysqli_query($conn, "SELECT * FROM jurusan ORDER BY nama_jurusan ASC");
$list_jurusan = [];
while ($j = mysqli_fetch_assoc($jurusan_q)) {
    $list_jurusan[] = $j;
}

// HANYA ambil akun yang rolenya 'guru' dan 'aktif' (Admin tidak dimasukkan)
$guru_q = mysqli_query($conn, "SELECT id, nama FROM users WHERE role = 'guru' AND status = 'aktif' ORDER BY nama ASC");
$list_guru = [];
while ($g = mysqli_fetch_assoc($guru_q)) {
    $list_guru[] = $g;
}

// Ambil daftar kelas beserta detailnya (10 per halaman + pencarian)
$per_halaman = 10;
[$cari, , $halaman] = master_param();

$where_kelas = master_kondisi(
    $conn,
    $cari,
    ['k.nama_kelas', 'j.nama_jurusan', 'u.nama']
);

$base_kelas = "
    FROM kelas k
    LEFT JOIN jurusan j ON k.jurusan_id = j.id
    LEFT JOIN users u ON k.wali_kelas_id = u.id
    LEFT JOIN siswa s ON k.id = s.kelas_id
    $where_kelas
";

$hitungan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(DISTINCT k.id) AS total $base_kelas"));
$total_data = (int)$hitungan['total'];
$total_halaman = max(1, (int)ceil($total_data / $per_halaman));
$halaman = min($halaman, $total_halaman);
$offset = ($halaman - 1) * $per_halaman;

$q_kelas = mysqli_query($conn, "
    SELECT k.*, j.nama_jurusan, u.nama AS nama_wali, COUNT(s.id) AS jumlah_siswa
    $base_kelas
    GROUP BY k.id
    ORDER BY k.nama_kelas ASC
    LIMIT $offset, $per_halaman
");

$rows_kelas = [];
while ($r = mysqli_fetch_assoc($q_kelas)) {
    $rows_kelas[] = $r;
}

$base_params = ['cari' => $cari];

function render_baris_kelas($rows)
{
    if (empty($rows)) {
        return '<tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada data kelas.</td></tr>';
    }

    $html = '';
    foreach ($rows as $row) {
        $html .= '<tr class="hover:bg-gray-50/50 transition">';
        $html .= '<td class="px-4 py-3 font-bold text-gray-800">' . e($row['nama_kelas']) . '</td>';
        $html .= '<td class="px-4 py-3 text-gray-600">' . e($row['nama_jurusan'] ?? '<i class="text-gray-400">Belum diatur</i>') . '</td>';
        $html .= '<td class="px-4 py-3 text-gray-700 font-medium">' . e($row['nama_wali'] ?? '-') . '</td>';
        $html .= '<td class="px-4 py-3 text-center"><span class="bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1 rounded-md border border-blue-100">' . (int)$row['jumlah_siswa'] . ' Siswa</span></td>';
        $html .= '<td class="px-4 py-3"><div class="flex items-center justify-end gap-2">';
        $html .= '<button type="button" class="aksi-trigger w-10 h-10 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-[#1e3a5f] hover:bg-gray-100 transition" aria-haspopup="true" aria-expanded="false" aria-controls="aksiMenu" aria-label="Menu aksi untuk kelas ' . e($row['nama_kelas']) . '" title="Aksi">';
        $html .= '<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="12" cy="19" r="2"></circle></svg></button>';
        $html .= '<div class="aksi-holder">';
        $html .= '<a href="?edit=' . (int)$row['id'] . '" class="bg-gray-100 text-gray-700 hover:bg-gray-200 font-semibold transition border border-gray-100">Edit</a>';
        $html .= '<a href="?hapus=' . (int)$row['id'] . '" onclick="return confirm(\'Yakin ingin menghapus kelas ini? Pastikan kelas sudah kosong.\')" class="text-red-500 hover:text-red-700 font-semibold bg-red-50 transition border border-red-100">Hapus</a>';
        $html .= '</div></div></td></tr>';
    }

    return $html;
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_kelas($rows_kelas),
        'info' => master_info('kelas', $total_data, $offset, count($rows_kelas)),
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
    <title>Kelola Kelas - Buku Tatib</title>
    
    <!-- CSS Tom Select untuk Live Search -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <style>
        .ts-control { border-radius: 0.5rem; padding: 0.6rem 0.75rem; border-color: #e5e7eb; font-size: 0.875rem; background-color: #f9fafb; }
        .ts-control.focus { border-color: #0073E6; box-shadow: 0 0 0 2px rgba(0, 115, 230, 0.2); }
    </style>
    
    <script src="https://cdn.tailwindcss.com"></script>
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
        
        <!-- Sidebar -->
       <?php include 'sidebar.php'; ?>

        <!-- Main Content Area -->
        <main class="flex-1 p-6 md:p-10 overflow-y-auto">
            
            <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
                <div>
                    <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">Kelola Kelas</h2>
                    <p class="text-sm text-gray-500">Atur daftar kelas master dan tentukan Wali Kelas.</p>
                </div>
                <button type="button" data-form-open="kelas" class="inline-flex items-center gap-2 min-h-[44px] bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold px-4 py-2.5 rounded-xl text-sm shadow-sm transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" /></svg>
                    Tambah Kelas
                </button>
            </div>

            <?php form_modal_start('kelas', $edit_data ? 'Ubah Data Kelas' : 'Tambah Kelas Baru', $edit_data ? 'Perbarui nama kelas dan wali kelas.' : 'Buat kelas baru dan tentukan wali kelasnya.'); ?>
                    <form method="POST" action="">
                        <input type="hidden" name="id_kelas" value="<?= $edit_data['id'] ?? 0 ?>">
                        
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Kelas</label>
                            <input type="text" name="nama_kelas" required value="<?= e($edit_data['nama_kelas'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm" placeholder="Contoh: X RPL 1">
                        </div>

                        <!-- Dropdown Jurusan -->
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Pilih Jurusan</label>
                            <select name="jurusan_id" required class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                                <option value="">-- Pilih Jurusan --</option>
                                <?php foreach($list_jurusan as $j): ?>
                                    <option value="<?= $j['id'] ?>" <?= ($edit_data && $edit_data['jurusan_id'] == $j['id']) ? 'selected' : '' ?>>
                                        <?= e($j['nama_jurusan']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Live Search Pilih Wali Kelas (TomSelect) -->
                        <div class="mb-5">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Pilih Wali Kelas (Khusus Guru)</label>
                            <select id="pilih_walas" name="wali_kelas_id" class="w-full">
                                <option value="">-- Cari atau Pilih Nama Guru --</option>
                                <?php foreach($list_guru as $g): ?>
                                    <option value="<?= $g['id'] ?>" <?= ($edit_data && isset($edit_data['wali_kelas_id']) && $edit_data['wali_kelas_id'] == $g['id']) ? 'selected' : '' ?>>
                                        <?= e($g['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="flex gap-2">
                            <?php if($edit_data): ?>
                                <a href="kelola_kelas.php" class="flex-1 text-center border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px] pt-3">Batal</a>
                            <?php else: ?>
                                <button type="button" data-form-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                            <?php endif; ?>
                            <button type="submit" name="simpan" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl transition text-sm min-h-[48px]">
                                <?= $edit_data ? 'Simpan Perubahan' : 'Tambah Kelas' ?>
                            </button>
                        </div>
                    </form>
            <?php form_modal_end(); ?>
            <?php if($edit_data): ?>
                <script>document.addEventListener('DOMContentLoaded', function () { window.bukaForm('kelas'); });</script>
            <?php endif; ?>

                <!-- Tabel Data Kelas -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200">
                    <h3 class="text-lg font-bold text-[#1e3a8a] mb-4">Daftar Kelas Terdaftar</h3>

                    <div class="mb-4">
                        <form method="GET" action="" id="filterForm" class="flex flex-col gap-2" role="search">
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="relative min-w-[200px] flex-1">
                                    <input type="text" id="liveCari" name="cari" value="<?= e($cari) ?>" placeholder="Cari kelas, jurusan, atau wali..." autocomplete="off" aria-label="Cari kelas" class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] font-bold tracking-wider rounded-lg border-b border-gray-100">
                                <tr>
                                    <th class="px-4 py-3">Nama Kelas</th>
                                    <th class="px-4 py-3">Jurusan</th>
                                    <th class="px-4 py-3">Wali Kelas</th>
                                    <th class="px-4 py-3 text-center">Jumlah Siswa</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100" id="masterBody">
                                <?= render_baris_kelas($rows_kelas) ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-4">
                        <p id="hasilCount" class="text-xs text-gray-500 mb-2" role="status"><?= e(master_info('kelas', $total_data, $offset, count($rows_kelas))) ?></p>
                        <div id="halamanArea"><?= master_halaman($halaman, $total_halaman, $base_params) ?></div>
                    </div>
                </div>

        </main>
    </div>
    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>

    <!-- Script JS Tom Select -->
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            if(document.getElementById('pilih_walas')) {
                new TomSelect("#pilih_walas", { 
                    create: false, 
                    sortField: { field: "text", direction: "asc" }
                });
            }
        });
    </script>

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