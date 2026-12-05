<?php
session_start();
require 'koneksi.php';
require_once 'semester.php';
require_once 'modal_form.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function status_pelanggaran_label($status)
{
    $peta = [
        'menunggu' => ['Menunggu', 'bg-[#E8F2F8] text-[#0B4F7C] border-[#BFD8E6]'],
        'diterima' => ['Diterima', 'bg-[#E7F6EF] text-[#176B4B] border-[#BFE3D1]'],
        'ditolak'  => ['Ditolak', 'bg-[#FDECEC] text-[#B42318] border-[#F3C6C6]'],
    ];
    return $peta[$status] ?? [$status, 'bg-gray-100 text-gray-600 border-gray-200'];
}

function info_hasil_poin($total, $offset, $ditampilkan, $kata = 'pelanggaran')
{
    if ($total === 0) {
        return 'Menampilkan 0 dari 0 ' . $kata;
    }
    return 'Menampilkan ' . ($offset + 1) . '–' . ($offset + $ditampilkan) . ' dari ' . $total . ' ' . $kata;
}

function render_baris_riwayat_poin($rows)
{
    if (empty($rows)) {
        return '<tr><td colspan="7" class="px-4 py-8 text-center text-sm text-gray-600">Tidak ada pelanggaran yang cocok.</td></tr>';
    }

    ob_start();
    foreach ($rows as $r): ?>
        <?php [$label_status, $kelas_status] = status_pelanggaran_label($r['status_pelanggaran']); ?>
        <tr class="hover:bg-gray-50/60 transition">
            <td class="px-4 py-3 text-xs text-[#546E80] whitespace-nowrap"><?= e($r['created_at'] ? date('d/m/Y H:i', strtotime($r['created_at'])) : date('d/m/Y', strtotime($r['tanggal']))) ?></td>
            <td class="px-4 py-3">
                <p class="font-bold text-[#15324A]"><?= e($r['nama_siswa'] ?: 'Siswa terhapus') ?></p>
                <p class="text-[10px] text-[#546E80] uppercase"><?= e($r['nama_kelas'] ?: '-') ?></p>
            </td>
            <td class="px-4 py-3">
                <p class="text-xs font-semibold text-[#15324A]"><?= e($r['nama_pelanggaran'] ?: '-') ?></p>
                <?php if (trim((string)$r['keterangan']) !== ''): ?>
                    <p class="mt-0.5 text-[11px] text-[#546E80]"><?= e($r['keterangan']) ?></p>
                <?php endif; ?>
            </td>
            <td class="px-4 py-3">
                <p class="text-xs font-medium text-[#15324A]"><?= e($r['dicatat_oleh'] ?: '-') ?></p>
            </td>
            <td class="px-4 py-3 text-center">
                <span class="rounded-full border px-2.5 py-1 text-xs font-semibold <?= $kelas_status ?>"><?= e($label_status) ?></span>
            </td>
            <td class="px-4 py-3 text-right">
                <span class="text-xs font-bold text-[#B54708]">+<?= (int)$r['poin'] ?></span>
            </td>
            <td class="px-4 py-3 text-right">
                <?php if (!empty($r['foto_bukti'])): ?>
                    <button type="button" class="buka-foto min-h-[44px] inline-flex items-center rounded-lg px-2.5 text-xs font-bold text-[#0B4F7C] underline underline-offset-4 hover:bg-[#E8F2F8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]" data-src="assets/uploads/pelanggaran/<?= e($r['foto_bukti']) ?>" data-judul="Foto bukti pelanggaran" data-keterangan="<?= e(($r['nama_siswa'] ?: 'Siswa') . ' · ' . ($r['nama_pelanggaran'] ?: '-')) ?>">Lihat foto</button>
                <?php else: ?>
                    <span class="text-xs text-[#546E80]">-</span>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach;
    return ob_get_clean();
}

function paginasi_catat_poin($halaman, $total_halaman, $params, $kunci_param, $label)
{
    if ($total_halaman <= 1) {
        return '';
    }

    $mulai = max(1, $halaman - 2);
    $selesai = min($total_halaman, $mulai + 4);
    $mulai = max(1, $selesai - 4);

    $href = function ($n) use ($params, $kunci_param) {
        return e('catat_poin.php?' . http_build_query(array_merge($params, [$kunci_param => $n])));
    };
    $kelas_biasa = 'inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg border border-gray-200 bg-white px-2 text-xs font-semibold text-[#0B4F7C] hover:bg-[#E8F2F8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]';
    $kelas_aktif = 'inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg bg-[#1e3a5f] px-2 text-xs font-bold text-white';

    $html = '<nav class="flex flex-wrap items-center justify-center gap-1.5 mt-4" aria-label="Navigasi ' . e($label) . '">';
    if ($halaman > 1) {
        $html .= '<a href="' . $href($halaman - 1) . '" class="' . $kelas_biasa . '">Sebelumnya</a>';
    }
    for ($n = $mulai; $n <= $selesai; $n++) {
        $html .= $n === $halaman
            ? '<a href="' . $href($n) . '" class="' . $kelas_aktif . '" aria-current="page">' . $n . '</a>'
            : '<a href="' . $href($n) . '" class="' . $kelas_biasa . '">' . $n . '</a>';
    }
    if ($halaman < $total_halaman) {
        $html .= '<a href="' . $href($halaman + 1) . '" class="' . $kelas_biasa . '">Berikutnya</a>';
    }
    return $html . '</nav>';
}

// Cek hak akses & Ambil data user untuk Header
$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, nama, role, status FROM users WHERE id = $user_id"));
if (!$user || !in_array($user['role'], ['admin', 'guru'], true)) {
    $pesanAkses = "Akses ditolak. Hanya guru atau admin yang bisa mencatat poin.";
    include 'akses_ditolak.php';
    exit;
}
$is_staff = true;

semester_tolak_ubah($conn, 'catat_poin.php', 'Catatan pelanggaran');

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        flash('error', 'Formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        header('Location: catat_poin.php');
        exit;
    }

    if (isset($_POST['simpan'])) {
        $siswa_id = (int)($_POST['siswa_id'] ?? 0);
        $pelanggaran_id = (int)($_POST['pelanggaran_id'] ?? 0);
        $keterangan = mysqli_real_escape_string($conn, trim((string)($_POST['keterangan'] ?? '')));
        $jam_ke = mysqli_real_escape_string($conn, trim((string)($_POST['jam_ke'] ?? '')));
        $mapel = mysqli_real_escape_string($conn, trim((string)($_POST['mapel'] ?? '')));
        $tanggal = date('Y-m-d');
        $dicatat_oleh = (int)$user['id'];

        $q_siswa = mysqli_query($conn, "SELECT id FROM siswa WHERE id = $siswa_id AND status = 'aktif' LIMIT 1");
        $q_pel = mysqli_query($conn, "SELECT poin FROM pelanggaran WHERE id = $pelanggaran_id AND status = 'aktif' LIMIT 1");

        if (!$q_siswa || mysqli_num_rows($q_siswa) < 1) {
            flash('error', 'Siswa tidak ditemukan.');
        } elseif (!$q_pel || !($pel = mysqli_fetch_assoc($q_pel))) {
            flash('error', 'Jenis pelanggaran tidak ditemukan.');
        } else {
            $poin = (int)$pel['poin'];
            $status_awal = 'menunggu';

            if ($user['role'] === 'admin') {
                $status_awal = 'diterima';
            } elseif ($user['role'] === 'guru') {
                $q_wali = mysqli_query($conn, "
                    SELECT 1
                    FROM siswa s
                    JOIN kelas k ON s.kelas_id = k.id
                    WHERE s.id = $siswa_id AND k.wali_kelas_id = $dicatat_oleh
                    LIMIT 1
                ");
                if ($q_wali && mysqli_num_rows($q_wali) > 0) {
                    $status_awal = 'diterima';
                }
            }

            $foto_bukti = null;
            $gagal_foto = '';
            if (!empty($_FILES['foto_bukti']['name'])) {
                $ext = strtolower(pathinfo($_FILES['foto_bukti']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
                    $gagal_foto = 'Format foto bukti harus JPG, PNG, atau PDF.';
                } elseif ((int)$_FILES['foto_bukti']['size'] > 3 * 1024 * 1024) {
                    $gagal_foto = 'Ukuran foto bukti maksimal 3 MB.';
                } else {
                    if (!is_dir('assets/uploads/pelanggaran')) {
                        mkdir('assets/uploads/pelanggaran', 0777, true);
                    }
                    $nama_foto = 'bukti_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (!move_uploaded_file($_FILES['foto_bukti']['tmp_name'], 'assets/uploads/pelanggaran/' . $nama_foto)) {
                        $gagal_foto = 'Foto bukti gagal disimpan.';
                    } else {
                        $foto_bukti = $nama_foto;
                    }
                }
            }

            if ($gagal_foto !== '') {
                flash('error', $gagal_foto);
            } else {
                $nilai_foto = $foto_bukti === null ? 'NULL' : "'$foto_bukti'";
                $query = "INSERT INTO pencatatan_poin
                          (siswa_id, pelanggaran_id, poin, tanggal, keterangan, dicatat_oleh, jam_ke, mapel, status_pelanggaran, foto_bukti)
                          VALUES
                          ($siswa_id, $pelanggaran_id, $poin, '$tanggal', '$keterangan', $dicatat_oleh, '$jam_ke', '$mapel', '$status_awal', $nilai_foto)";

                if (mysqli_query($conn, $query)) {
                    flash('success', $status_awal === 'diterima'
                        ? 'Poin pelanggaran berhasil dicatat!'
                        : 'Laporan terkirim. Menunggu konfirmasi admin.');
                } else {
                    flash('error', 'Gagal mencatat poin: ' . mysqli_error($conn));
                    if ($foto_bukti !== null) {
                        @unlink('assets/uploads/pelanggaran/' . $foto_bukti);
                    }
                }
            }
        }

        header('Location: catat_poin.php');
        exit;
    }

    if (isset($_POST['konfirmasi_pelanggaran'])) {
        if ($user['role'] !== 'admin') {
            flash('error', 'Hanya admin yang bisa mengonfirmasi laporan.');
            header('Location: catat_poin.php');
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        $keputusan = ($_POST['keputusan'] ?? '') === 'ditolak' ? 'ditolak' : 'diterima';
        $alasan = mysqli_real_escape_string($conn, trim((string)($_POST['alasan'] ?? '')));

        $q_cek = mysqli_query($conn, "SELECT id FROM pencatatan_poin WHERE id = $id AND status_pelanggaran = 'menunggu' LIMIT 1");
        if (!$q_cek || mysqli_num_rows($q_cek) < 1) {
            flash('error', 'Laporan tidak ditemukan atau sudah dikonfirmasi.');
        } elseif ($keputusan === 'ditolak' && $alasan === '') {
            flash('error', 'Alasan penolakan wajib diisi.');
        } elseif ($keputusan === 'diterima') {
            mysqli_query($conn, "UPDATE pencatatan_poin SET status_pelanggaran = 'diterima', alasan_tolak = NULL, dikonfirmasi_oleh = $user_id, dikonfirmasi_at = NOW() WHERE id = $id AND status_pelanggaran = 'menunggu'");
            flash('success', 'Laporan disetujui. Poin pelanggaran ditambahkan.');
        } else {
            mysqli_query($conn, "UPDATE pencatatan_poin SET status_pelanggaran = 'ditolak', alasan_tolak = '$alasan', dikonfirmasi_oleh = $user_id, dikonfirmasi_at = NOW() WHERE id = $id AND status_pelanggaran = 'menunggu'");
            flash('success', 'Laporan ditolak.');
        }

        header('Location: catat_poin.php');
        exit;
    }
}

// Ambil data untuk dropdown
$siswa = mysqli_query($conn, "SELECT s.id, s.nama, s.nis, k.nama_kelas FROM siswa s JOIN kelas k ON s.kelas_id = k.id WHERE s.status = 'aktif' ORDER BY k.nama_kelas, s.nama");

$pelanggaran = mysqli_query($conn, "SELECT p.id, p.nama_pelanggaran, p.poin, k.nama_kategori FROM pelanggaran p JOIN kategori_pelanggaran k ON p.kategori_id = k.id WHERE p.status = 'aktif' ORDER BY k.nama_kategori, p.nama_pelanggaran");

$pending_per_halaman = 5;
$riwayat_per_halaman = 10;
$pending_halaman = isset($_GET['menunggu_halaman']) ? max(1, (int)$_GET['menunggu_halaman']) : 1;
$riwayat_halaman = isset($_GET['riwayat_halaman']) ? max(1, (int)$_GET['riwayat_halaman']) : 1;

$riwayat_cari = isset($_GET['riwayat_cari']) ? trim((string)$_GET['riwayat_cari']) : '';
$riwayat_kelas = isset($_GET['riwayat_kelas']) ? trim((string)$_GET['riwayat_kelas']) : '';
$riwayat_pelanggaran = isset($_GET['riwayat_pelanggaran']) ? trim((string)$_GET['riwayat_pelanggaran']) : '';

$semua_kelas = [];
$q_semua_kelas = mysqli_query($conn, "SELECT DISTINCT k.nama_kelas FROM kelas k JOIN siswa s ON s.kelas_id = k.id ORDER BY k.nama_kelas ASC");
while ($kk = mysqli_fetch_assoc($q_semua_kelas)) {
    $semua_kelas[] = $kk;
}

$semua_pelanggaran = [];
$q_semua_pelanggaran = mysqli_query($conn, "SELECT DISTINCT p.nama_pelanggaran FROM pelanggaran p ORDER BY p.nama_pelanggaran ASC");
while ($pp_filter = mysqli_fetch_assoc($q_semua_pelanggaran)) {
    $semua_pelanggaran[] = $pp_filter;
}

$pending = [];
$total_pending = 0;
$total_halaman_pending = 1;
$offset_pending = 0;
if ($user['role'] === 'admin') {
    $q_hitung_pending = mysqli_query($conn, "SELECT COUNT(*) AS total FROM pencatatan_poin WHERE status_pelanggaran = 'menunggu'");
    if ($q_hitung_pending) {
        $total_pending = (int)mysqli_fetch_assoc($q_hitung_pending)['total'];
    }
    $total_halaman_pending = max(1, (int)ceil($total_pending / $pending_per_halaman));
    $pending_halaman = min($pending_halaman, $total_halaman_pending);
    $offset_pending = ($pending_halaman - 1) * $pending_per_halaman;

    $q_pending = mysqli_query($conn, "
        SELECT pp.id, pp.tanggal, pp.keterangan, pp.poin, pp.jam_ke, pp.mapel,
               s.nama AS nama_siswa, s.nis, k.nama_kelas,
               p.nama_pelanggaran, u.nama AS dicatat_oleh
        FROM pencatatan_poin pp
        JOIN siswa s ON pp.siswa_id = s.id
        JOIN pelanggaran p ON pp.pelanggaran_id = p.id
        LEFT JOIN kelas k ON s.kelas_id = k.id
        LEFT JOIN users u ON pp.dicatat_oleh = u.id
        WHERE pp.status_pelanggaran = 'menunggu'
        ORDER BY pp.created_at DESC, pp.id DESC
        LIMIT $offset_pending, $pending_per_halaman
    ");
    if ($q_pending) {
        $pending = mysqli_fetch_all($q_pending, MYSQLI_ASSOC);
    }
}

$riwayat = [];
$total_riwayat = 0;
$total_halaman_riwayat = 1;
$offset_riwayat = 0;

$riwayat_where = ['pp.pelanggaran_id IS NOT NULL'];
if ($riwayat_cari !== '') {
    $riwayat_cari_like = mysqli_real_escape_string($conn, $riwayat_cari);
    $riwayat_where[] = "(s.nama LIKE '%$riwayat_cari_like%' OR s.nis LIKE '%$riwayat_cari_like%' OR pp.keterangan LIKE '%$riwayat_cari_like%' OR u.nama LIKE '%$riwayat_cari_like%')";
}
if ($riwayat_kelas !== '') {
    $riwayat_kelas_like = mysqli_real_escape_string($conn, $riwayat_kelas);
    $riwayat_where[] = "k.nama_kelas LIKE '%$riwayat_kelas_like%'";
}
if ($riwayat_pelanggaran !== '') {
    $riwayat_pelanggaran_like = mysqli_real_escape_string($conn, $riwayat_pelanggaran);
    $riwayat_where[] = "p.nama_pelanggaran LIKE '%$riwayat_pelanggaran_like%'";
}
$riwayat_where_sql = $riwayat_where ? 'WHERE ' . implode(' AND ', $riwayat_where) : '';

$riwayat_base = "
    FROM pencatatan_poin pp
    LEFT JOIN siswa s ON pp.siswa_id = s.id
    LEFT JOIN kelas k ON s.kelas_id = k.id
    LEFT JOIN pelanggaran p ON pp.pelanggaran_id = p.id
    LEFT JOIN users u ON pp.dicatat_oleh = u.id
    $riwayat_where_sql
";

$q_hitung_riwayat = mysqli_query($conn, "SELECT COUNT(*) AS total $riwayat_base");
if ($q_hitung_riwayat) {
    $total_riwayat = (int)mysqli_fetch_assoc($q_hitung_riwayat)['total'];
}
$total_halaman_riwayat = max(1, (int)ceil($total_riwayat / $riwayat_per_halaman));
$riwayat_halaman = min($riwayat_halaman, $total_halaman_riwayat);
$offset_riwayat = ($riwayat_halaman - 1) * $riwayat_per_halaman;

$q_riwayat = mysqli_query($conn, "
    SELECT pp.id, pp.tanggal, pp.created_at, pp.poin, pp.keterangan, pp.status_pelanggaran, pp.foto_bukti,
           s.nama AS nama_siswa, k.nama_kelas, p.nama_pelanggaran, u.nama AS dicatat_oleh
    $riwayat_base
    ORDER BY pp.created_at DESC, pp.id DESC
    LIMIT $offset_riwayat, $riwayat_per_halaman
");
if ($q_riwayat) {
    $riwayat = mysqli_fetch_all($q_riwayat, MYSQLI_ASSOC);
}

$riwayat_params = [
    'riwayat_cari' => $riwayat_cari,
    'riwayat_kelas' => $riwayat_kelas,
    'riwayat_pelanggaran' => $riwayat_pelanggaran,
];

if (isset($_GET['ajax']) && $_GET['ajax'] === 'riwayat_poin') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_riwayat_poin($riwayat),
        'info' => info_hasil_poin($total_riwayat, $offset_riwayat, count($riwayat)),
        'halaman' => paginasi_catat_poin($riwayat_halaman, $total_halaman_riwayat, $riwayat_params, 'riwayat_halaman', 'riwayat pelanggaran'),
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catat Poin - Buku Tatib</title>

    <!-- CSS Tom Select -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        .ts-control {
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
            border-color: #e5e7eb;
            font-size: 0.875rem;
            background-color: #f9fafb;
        }

        .ts-control.focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
        }

        #fotoBuktiDialog::backdrop { background: rgba(9, 24, 36, 0.64); }
        #fotoBuktiDialog {
            background: rgba(255, 255, 255, 0.10);
            -webkit-backdrop-filter: blur(16px);
            backdrop-filter: blur(16px);
            color: #fff;
        }
    </style>

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="autocomplete.js" defer></script>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
</head>

<body class="bg-[#f8fafc] min-h-screen flex flex-col">

    <header class="flex min-h-[85px] items-center justify-between px-6 py-4 bg-white border-b border-gray-200 z-10 shrink-0">

        <button id="sidebarBtn" class="md:hidden flex items-center justify-center w-11 h-11 rounded-xl border border-gray-200 text-[#1e3a5f] shrink-0" aria-expanded="false" aria-controls="portalSidebar" aria-label="Buka menu navigasi">

            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">

                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h16M4 17h16" />

            </svg>

        </button>

        <div class="flex items-center gap-3 md:w-[220px]">

            <img src="assets/logo_skaju.jpeg" alt="Logo SMK Negeri 7 Batam" class="w-10 h-10 object-contain">

            <h1 class="font-bold text-[#1e3a5f] text-lg tracking-tight">
                Buku Tatib
            </h1>

        </div>

        <?php include 'profil_menu.php'; ?>

    </header>

    <div class="flex flex-1 overflow-hidden">

        <?php include 'sidebar.php'; ?>
         
        <main class="flex-1 p-6 md:p-10 overflow-y-auto">

            <div class="w-full max-w-5xl space-y-6">

                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">Catat Pelanggaran</h2>
                        <p class="text-sm text-gray-600">Lapor pelanggaran dan pantau riwayatnya.</p>
                    </div>
                    <button type="button" data-form-open="catat_poin" class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[#1e3a5f] px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-[#0B4F7C] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg>
                        Catat poin
                    </button>
                </div>

                <?php if ($user['role'] === 'admin'): ?>
                    <section class="bg-white rounded-[24px] shadow-sm overflow-hidden border border-gray-200">
                        <header class="px-8 py-5 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="font-bold text-[#1e3a5f] text-xl">Menunggu konfirmasi</h2>
                                <p class="mt-1 text-sm text-gray-500">5 laporan per halaman, diurutkan terbaru.</p>
                            </div>
                            <span class="rounded-full bg-[#E8F2F8] px-3 py-1 text-xs font-semibold text-[#0B4F7C]"><?= count($pending) ?> dari <?= $total_pending ?> laporan</span>
                        </header>

                        <div class="p-6 space-y-4">
                            <?php if (!$pending): ?>
                                <p class="text-sm text-gray-500">Belum ada laporan yang menunggu konfirmasi.</p>
                            <?php else: ?>
                                <?php foreach ($pending as $l): ?>
                                    <div class="rounded-2xl border border-gray-200 bg-gray-50/60 p-4">
                                        <div class="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p class="text-sm font-semibold text-[#1e3a5f]"><?= e($l['nama_siswa']) ?> · <?= e($l['nama_kelas']) ?></p>
                                                <p class="mt-1 text-xs text-gray-500"><?= e($l['nis']) ?> · <?= e($l['tanggal']) ?></p>
                                            </div>
                                            <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-[#B54708] border border-gray-200">+<?= (int)$l['poin'] ?> poin</span>
                                        </div>

                                        <p class="mt-3 text-sm font-medium text-gray-800"><?= e($l['nama_pelanggaran']) ?></p>
                                        <?php if (trim((string)$l['keterangan']) !== ''): ?>
                                            <p class="mt-1 text-xs text-gray-500"><?= e($l['keterangan']) ?></p>
                                        <?php endif; ?>
                                        <p class="mt-2 text-xs text-gray-500">
                                            Dicatat oleh <?= e($l['dicatat_oleh'] ?: '-') ?>
                                            <?php if (trim((string)$l['jam_ke']) !== ''): ?> · Jam <?= e($l['jam_ke']) ?><?php endif; ?>
                                            <?php if (trim((string)$l['mapel']) !== ''): ?> · <?= e($l['mapel']) ?><?php endif; ?>
                                        </p>

                                        <div class="mt-4 grid gap-2 sm:grid-cols-2">
                                            <form method="POST" action="">
                                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                                <input type="hidden" name="konfirmasi_pelanggaran" value="1">
                                                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                                                <input type="hidden" name="keputusan" value="diterima">
                                                <button type="submit" class="min-h-[44px] w-full rounded-xl bg-[#1e3a5f] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">Setujui</button>
                                            </form>
                                            <form method="POST" action="">
                                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                                <input type="hidden" name="konfirmasi_pelanggaran" value="1">
                                                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                                                <input type="hidden" name="keputusan" value="ditolak">
                                                <input type="text" name="alasan" required placeholder="Alasan penolakan" aria-label="Alasan penolakan" class="mb-2 min-h-[44px] w-full rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm text-gray-700 focus:border-[#3b82f6] focus:outline-none focus:ring-2 focus:ring-[#3b82f6]/20">
                                                <button type="submit" class="min-h-[44px] w-full rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-sm font-semibold text-red-600 transition hover:bg-red-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">Tolak</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="px-6 pb-5">
                            <?= paginasi_catat_poin($pending_halaman, $total_halaman_pending, [], 'menunggu_halaman', 'menunggu konfirmasi') ?>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
                        <h3 class="text-lg font-bold text-[#0B4F7C]">Riwayat pelanggaran</h3>
                        <p id="infoRiwayatPoin" class="text-xs text-gray-600" role="status"><?= e(info_hasil_poin($total_riwayat, $offset_riwayat, count($riwayat))) ?></p>
                    </div>

                    <form method="GET" action="" id="filterRiwayatPoinForm" class="flex flex-col gap-2 mb-4" role="search">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative flex-1 min-w-[200px]">
                                <i class="bi bi-search text-sm text-gray-400 absolute left-3 top-3.5 pointer-events-none" aria-hidden="true"></i>
                                <input type="text" id="riwayatPoinCari" name="riwayat_cari" value="<?= e($riwayat_cari) ?>" placeholder="Cari siswa, NIS, keterangan, atau pencatat..." autocomplete="off" aria-label="Cari riwayat pelanggaran" class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                            </div>
                            <button type="button" id="tombolFilterRiwayatPoin" aria-expanded="false" aria-controls="panelFilterRiwayatPoin" class="inline-flex items-center gap-2 min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-[#1e3a5f] hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">
                                <span id="labelFilterRiwayatPoin">Filter</span>
                            </button>
                            <button type="button" id="resetRiwayatPoin" class="min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-red-600 hover:bg-red-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">Reset</button>
                        </div>
                        <div id="panelFilterRiwayatPoin" hidden>
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="relative min-w-[180px] flex-1">
                                    <input type="text" id="filterKelasRiwayatPoin" name="riwayat_kelas" data-autocomplete="daftarKelasRiwayatPoin" data-semua="Semua Kelas" value="<?= e($riwayat_kelas) ?>" placeholder="Kelas (ketik/cari)" autocomplete="off" aria-label="Filter kelas riwayat pelanggaran" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarKelasRiwayatPoin" hidden>
                                        <?php foreach ($semua_kelas as $kk): ?>
                                            <option value="<?= e($kk['nama_kelas']) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="relative min-w-[180px] flex-1">
                                    <input type="text" id="filterPelanggaranRiwayat" name="riwayat_pelanggaran" data-autocomplete="daftarPelanggaranRiwayat" data-semua="Semua Pelanggaran" value="<?= e($riwayat_pelanggaran) ?>" placeholder="Pelanggaran (ketik/cari)" autocomplete="off" aria-label="Filter jenis pelanggaran riwayat" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarPelanggaranRiwayat" hidden>
                                        <?php foreach ($semua_pelanggaran as $pp_filter): ?>
                                            <option value="<?= e($pp_filter['nama_pelanggaran']) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                            </div>
                        </div>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-gray-600 uppercase text-[10px] font-bold tracking-wider border-b border-gray-100">
                                <tr>
                                    <th class="px-4 py-3">Tanggal</th>
                                    <th class="px-4 py-3">Siswa</th>
                                    <th class="px-4 py-3">Pelanggaran</th>
                                    <th class="px-4 py-3">Dicatat Oleh</th>
                                    <th class="px-4 py-3 text-center">Status</th>
                                    <th class="px-4 py-3 text-right">Poin</th>
                                    <th class="px-4 py-3 text-right">Bukti</th>
                                </tr>
                            </thead>
                            <tbody id="barisRiwayatPoin" class="divide-y divide-gray-100">
                                <?= render_baris_riwayat_poin($riwayat) ?>
                            </tbody>
                        </table>
                    </div>
                    <div id="halamanRiwayatPoin">
                        <?= paginasi_catat_poin($riwayat_halaman, $total_halaman_riwayat, $riwayat_params, 'riwayat_halaman', 'riwayat pelanggaran') ?>
                    </div>
                </section>

            </div>

        </main>

    </div>

    <!-- Script Tom Select -->

    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

    <script>

        var TomSiswa = null;
        var TomPelanggaran = null;

        document.addEventListener("DOMContentLoaded", function() {

            if(document.getElementById('pilih_siswa')) {

                TomSiswa = new TomSelect("#pilih_siswa", {
                    create: false,
                    sortField: {
                        field: "text",
                        direction: "asc"
                    }
                });

            }

            if(document.getElementById('pilih_pelanggaran')) {

                TomPelanggaran = new TomSelect("#pilih_pelanggaran", {
                    create: false,
                    sortField: {
                        field: "text",
                        direction: "asc"
                    }
                });

            }

        });

        document.addEventListener('click', function (ev) {
            if (!ev.target.closest || !ev.target.closest('[data-form-open="catat_poin"]')) return;
            window.setTimeout(function () {
                var modal = document.getElementById('formModal_catat_poin');
                if (TomSiswa) TomSiswa.refresh();
                if (TomPelanggaran) TomPelanggaran.refresh();
                var cari = modal && modal.querySelector('.ts-control input');
                if (cari) cari.focus();
            }, 0);
        });

    </script>

    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">

        <p class="text-sm font-semibold text-white">
            &copy; 2026 SMK NEGERI 7 BATAM
        </p>

        <p class="text-sm text-white mt-1">
            Dibimbing Debby Fransurya
        </p>

        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto">
            <a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a>
        </p>

    </footer>

    <?php form_modal_start('catat_poin', 'Catat Poin Siswa', 'Lapor pelanggaran baru.'); ?>
        <form method="POST" action="" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

            <div class="mb-4 rounded-xl border border-[#DDECF2] bg-[#F6FBFD] px-4 py-3">
                <p class="text-xs font-bold text-[#0B4F7C]">Tanggal pencatatan</p>
                <p class="mt-0.5 text-sm font-semibold text-[#15324A]"><?= e(date('d/m/Y H:i')) ?></p>
                <p class="mt-1 text-xs text-gray-600">Diisi otomatis oleh sistem saat disimpan.</p>
            </div>

            <div class="mb-4">
                <label for="pilih_siswa" class="block text-sm font-semibold text-[#15324A] mb-1.5">Pilih siswa</label>
                <select id="pilih_siswa" name="siswa_id" required class="w-full">
                    <option value="">-- Cari nama atau kelas --</option>
                    <?php while($s = mysqli_fetch_assoc($siswa)): ?>
                        <option value="<?= $s['id'] ?>"><?= e($s['nama_kelas']) ?> - <?= e($s['nama']) ?> (<?= e($s['nis']) ?>)</option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="mb-4">
                <label for="pilih_pelanggaran" class="block text-sm font-semibold text-[#15324A] mb-1.5">Jenis pelanggaran</label>
                <select id="pilih_pelanggaran" name="pelanggaran_id" required class="w-full">
                    <option value="">-- Pilih jenis pelanggaran --</option>
                    <?php
                    $kat_sekarang = '';
                    while($p = mysqli_fetch_assoc($pelanggaran)):
                        if ($kat_sekarang != $p['nama_kategori']) {
                            if ($kat_sekarang != '') {
                                echo '</optgroup>';
                            }
                            echo '<optgroup label="' . e($p['nama_kategori']) . '">';
                            $kat_sekarang = $p['nama_kategori'];
                        }
                        ?>
                        <option value="<?= $p['id'] ?>">+<?= e($p['poin']) ?> poin | <?= e($p['nama_pelanggaran']) ?></option>
                    <?php endwhile; echo '</optgroup>'; ?>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div>
                    <label for="jam_ke" class="block text-sm font-semibold text-[#15324A] mb-1.5">Jam ke-</label>
                    <input id="jam_ke" type="text" name="jam_ke" placeholder="Contoh: 1-2 / Istirahat" class="w-full min-h-[44px] rounded-xl border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-[#15324A] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B4F7C]">
                </div>
                <div>
                    <label for="mapel" class="block text-sm font-semibold text-[#15324A] mb-1.5">Mata pelajaran</label>
                    <input id="mapel" type="text" name="mapel" placeholder="Contoh: Matematika" class="w-full min-h-[44px] rounded-xl border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-[#15324A] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B4F7C]">
                </div>
            </div>

            <div class="mb-4">
                <label for="keterangan" class="block text-sm font-semibold text-[#15324A] mb-1.5">Keterangan (opsional)</label>
                <input id="keterangan" type="text" name="keterangan" placeholder="Contoh: Terlambat 15 menit" class="w-full min-h-[44px] rounded-xl border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-[#15324A] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B4F7C]">
            </div>

            <div class="mb-5">
                <label for="fotoBukti" class="block text-sm font-semibold text-[#15324A] mb-1.5">Foto bukti (opsional)</label>
                <input id="fotoBukti" type="file" name="foto_bukti" accept=".jpg,.jpeg,.png,.pdf" class="w-full min-h-[44px] rounded-xl border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-[#15324A] file:mr-3 file:min-h-[36px] file:rounded-md file:border-0 file:bg-[#E8F2F8] file:px-3 file:text-xs file:font-bold file:text-[#0B4F7C] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B4F7C]">
                <p class="mt-1 text-xs text-gray-600">JPG, PNG, atau PDF. Maksimal 3 MB.</p>
            </div>

            <div class="flex flex-col-reverse gap-2 sm:flex-row">
                <button type="button" data-form-close class="min-h-[44px] flex-1 rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-bold text-[#15324A] hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Batal</button>
                <button type="submit" name="simpan" class="min-h-[44px] flex-1 rounded-xl bg-[#1e3a5f] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#0B4F7C] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">Simpan pelanggaran</button>
            </div>

            <?php if ($user['role'] !== 'admin'): ?>
                <p class="mt-3 text-xs text-gray-600">Laporan di luar kelas binaan menunggu konfirmasi admin.</p>
            <?php else: ?>
                <p class="mt-3 text-xs text-gray-600">Laporan langsung menambah poin.</p>
            <?php endif; ?>
        </form>
    <?php form_modal_end(); ?>

<?php if (!empty($_SESSION['_flash'])): ?>

<script>

(function () {

    var items = <?php echo json_encode(array_values($_SESSION['_flash']), JSON_UNESCAPED_UNICODE); ?>;

    items.forEach(function (it) {

        if (window.showToast) {
            showToast(it.msg, it.type);
        }

    });

})();

</script>

<?php unset($_SESSION['_flash']); ?>

<?php endif; ?>

    <dialog id="fotoBuktiDialog" class="w-[92vw] max-w-[56rem] max-h-[92vh] rounded-xl border border-white/20 p-4 shadow-2xl text-white" aria-labelledby="fotoBuktiJudul">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p id="fotoBuktiJudul" class="text-sm font-bold text-white">Foto bukti pelanggaran</p>
                <p id="fotoBuktiKeterangan" class="mt-0.5 text-xs text-[#CDEAF5]" hidden></p>
            </div>
            <button type="button" id="fotoBuktiTutup" aria-label="Tutup gambar" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-white/30 text-white hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"></path></svg>
            </button>
        </div>
        <div class="mt-3 flex justify-center">
            <img id="fotoBuktiGambar" src="" alt="" class="max-h-[72vh] max-w-full rounded-lg object-contain">
        </div>
    </dialog>
    <script>
        (function () {
            const dialog = document.getElementById('fotoBuktiDialog');
            const gambar = document.getElementById('fotoBuktiGambar');
            const keterangan = document.getElementById('fotoBuktiKeterangan');
            const tutup = document.getElementById('fotoBuktiTutup');
            const utama = document.querySelector('main');
            if (!dialog || !gambar || !tutup) return;

            document.addEventListener('click', function (event) {
                const tombol = event.target.closest ? event.target.closest('.buka-foto') : null;
                if (!tombol) return;
                gambar.src = tombol.dataset.src || '';
                gambar.alt = tombol.dataset.judul || 'Foto bukti pelanggaran';
                const teks = tombol.dataset.keterangan || '';
                keterangan.textContent = teks;
                keterangan.hidden = !teks;
                if (utama) utama.style.overflow = 'hidden';
                if (typeof dialog.showModal === 'function') {
                    dialog.showModal();
                } else {
                    dialog.setAttribute('open', '');
                }
            });

            tutup.addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) dialog.close();
            });
            dialog.addEventListener('close', function () {
                gambar.src = '';
                if (utama) utama.style.overflow = '';
            });
        })();
    </script>
    <script>
    (function () {
        function pasangFilter(cfg) {
            var form = document.getElementById(cfg.form);
            var input = document.getElementById(cfg.input);
            var panel = document.getElementById(cfg.panel);
            var tombol = document.getElementById(cfg.tombol);
            var label = document.getElementById(cfg.label);
            var reset = document.getElementById(cfg.reset);
            var target = document.getElementById(cfg.target);
            var info = document.getElementById(cfg.info);
            var area = document.getElementById(cfg.area);
            var ekstra = (cfg.filters || []).map(function (id) {
                return document.getElementById(id);
            }).filter(Boolean);

            if (!form || !input || !target) return;

            var timer = null;
            var urutan = 0;

            function setPanel(buka) {
                if (!panel || !tombol) return;
                if (buka) panel.removeAttribute('hidden');
                else panel.setAttribute('hidden', '');
                tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
                if (label) label.textContent = buka ? 'Tutup Filter' : 'Filter';
            }

            if (tombol && panel) {
                tombol.addEventListener('click', function () {
                    var buka = panel.hasAttribute('hidden');
                    setPanel(buka);
                    if (buka && ekstra.length) ekstra[0].focus();
                });
                if (ektraAda()) setPanel(true);
            }

            function ektraAda() {
                return ekstra.some(function (el) { return el.value.trim() !== ''; });
            }

            function muatUlang() {
                var nomor = ++urutan;
                var nilai = input.value.trim();
                var params = new URLSearchParams();
                params.set('ajax', cfg.ajax);
                params.set(cfg.cari, nilai);
                ekstra.forEach(function (el) { params.set(el.name, el.value.trim()); });
                params.set(cfg.halaman, '1');

                fetch('catat_poin.php?' + params.toString(), { credentials: 'same-origin' })
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (data) {
                        if (!data || nomor !== urutan) return;
                        document.body.click();
                        target.innerHTML = data.baris;
                        if (info) info.textContent = data.info;
                        if (area) area.innerHTML = data.halaman;

                        var url = new URL(window.location.href);
                        url.searchParams.set(cfg.cari, nilai);
                        ekstra.forEach(function (el) { url.searchParams.set(el.name, el.value.trim()); });
                        url.searchParams.delete(cfg.halaman);
                        url.searchParams.delete('ajax');
                        history.replaceState(null, '', url);
                    })
                    .catch(function () {});
            }

            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(muatUlang, 180);
            });

            ekstra.forEach(function (el) {
                el.addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(muatUlang, 180);
                });
                el.addEventListener('change', muatUlang);
            });

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                clearTimeout(timer);
                muatUlang();
            });

            if (reset) {
                reset.addEventListener('click', function () {
                    input.value = '';
                    ekstra.forEach(function (el) { el.value = ''; });
                    muatUlang();
                });
            }
        }

        pasangFilter({
            form: 'filterRiwayatPoinForm',
            input: 'riwayatPoinCari',
            panel: 'panelFilterRiwayatPoin',
            tombol: 'tombolFilterRiwayatPoin',
            label: 'labelFilterRiwayatPoin',
            reset: 'resetRiwayatPoin',
            target: 'barisRiwayatPoin',
            info: 'infoRiwayatPoin',
            area: 'halamanRiwayatPoin',
            ajax: 'riwayat_poin',
            cari: 'riwayat_cari',
            halaman: 'riwayat_halaman',
            filters: ['filterKelasRiwayatPoin', 'filterPelanggaranRiwayat']
        });
    })();
    </script>

</body>
</html>