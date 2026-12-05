<?php
session_start();
require 'koneksi.php';
require_once 'semester.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function status_poin($poin) {
    if ($poin > 1200) return ['Sidang kasus', 'bg-red-50 text-red-800'];
    if ($poin > 1000) return ['SP III', 'bg-orange-50 text-orange-800'];
    if ($poin > 800)  return ['SP II', 'bg-yellow-50 text-yellow-800'];
    if ($poin > 0)    return ['SP I', 'bg-blue-50 text-blue-800'];
    return ['Aman', 'bg-green-50 text-green-800'];
}

// Cegah teks bebas terbaca sebagai rumus saat CSV dibuka di Excel.
function csv_aman($v) {
    $v = (string)$v;
    if ($v !== '' && strpos('=+-@', $v[0]) !== false) return "'" . $v;
    return $v;
}

function paginasi_arsip($halaman, $total_halaman, $params, $kunci_param)
{
    if ($total_halaman <= 1) return '';

    $mulai = max(1, $halaman - 2);
    $selesai = min($total_halaman, $mulai + 4);
    $mulai = max(1, $selesai - 4);

    $href = function ($n) use ($params, $kunci_param) {
        return e('arsip_semester.php?' . http_build_query(array_merge($params, [$kunci_param => $n])));
    };

    $html = '<nav class="flex flex-wrap items-center justify-center gap-1 mt-3" aria-label="Navigasi ' . e($kunci_param) . '">';

    if ($halaman > 1) {
        $html .= '<a href="' . $href($halaman - 1) . '" class="inline-flex min-h-[34px] items-center justify-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50">Sebelumnya</a>';
    }

    for ($n = $mulai; $n <= $selesai; $n++) {
        $aktif = ($n === $halaman);
        $kelas = $aktif
            ? 'inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg bg-[#1e3a5f] px-2 text-xs font-bold text-white'
            : 'inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg border border-gray-200 bg-white px-2 text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50';
        $html .= '<a href="' . $href($n) . '" class="' . $kelas . '"' . ($aktif ? ' aria-current="page"' : '') . '>' . $n . '</a>';
    }

    if ($halaman < $total_halaman) {
        $html .= '<a href="' . $href($halaman + 1) . '" class="inline-flex min-h-[34px] items-center justify-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50">Berikutnya</a>';
    }

    return $html . '</nav>';
}

function info_hasil_rekap($total, $offset, $ditampilkan)
{
    if ($total === 0) {
        return 'Tidak ada siswa ditemukan.';
    }
    return 'Menampilkan ' . ($offset + 1) . '–' . ($offset + $ditampilkan) . ' dari ' . $total . ' siswa';
}

function render_baris_rekap($rekap, $siswa_id, $params)
{
    if (empty($rekap)) {
        return '<tr><td colspan="3" class="px-4 py-10 text-center text-gray-400">Tidak ada siswa yang cocok dengan pencarian.</td></tr>';
    }

    ob_start();
    foreach ($rekap as $r):
        $poin = (int)$r['poin_pelanggaran'] - (int)$r['poin_kebaikan'];
        if ($poin < 0) $poin = 0;
        [$label_status, $kelas_status] = status_poin($poin);
        $dipilih = ($siswa_id === (int)$r['id']);
        $href = e('arsip_semester.php?' . http_build_query(array_merge($params, ['siswa_id' => (int)$r['id']])));
    ?>
        <tr class="<?= $dipilih ? 'bg-[#F0F7FF]' : '' ?>">
            <td class="px-3 py-2 sm:px-4">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <p class="text-sm font-bold text-gray-800"><?= e($r['nama']) ?></p>
                    <span class="inline-flex rounded px-1.5 py-0.5 text-[10px] font-bold <?= $kelas_status ?>"><?= e($label_status) ?></span>
                </div>
                <p class="mt-0.5 text-[11px] text-gray-600">
                    NIS <?= e($r['nis']) ?> &middot; <?= e($r['nama_kelas'] ?? 'Tanpa kelas') ?>
                    &middot; <?= (int)$r['jml_pelanggaran'] ?> pelanggaran, <?= (int)$r['jml_kebaikan'] ?> kompensasi
                </p>
            </td>
            <td class="px-2 py-2 text-center whitespace-nowrap sm:px-4">
                <p class="text-lg font-black tabular-nums text-[#1e3a5f]"><?= $poin ?></p>
                <p class="text-[10px] text-gray-600">+<?= (int)$r['poin_pelanggaran'] ?> / &minus;<?= (int)$r['poin_kebaikan'] ?></p>
            </td>
            <td class="px-2 py-2 text-right whitespace-nowrap sm:px-4">
                <a href="<?= $href ?>"
                   aria-label="<?= e(($dipilih ? 'Tampil' : 'Lihat') . ' rincian ' . $r['nama']) ?>"
                   class="inline-flex min-h-[36px] items-center rounded-lg border border-gray-200 bg-white px-2.5 text-[11px] font-semibold text-[#1e3a8a] shadow-sm transition hover:bg-gray-50">
                    <?= $dipilih ? 'Tampil' : 'Lihat' ?>
                </a>
            </td>
        </tr>
    <?php endforeach;

    return ob_get_clean();
}

$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id"));

if (!$user || $user['status'] !== 'aktif' || $user['role'] === 'siswa') {
    $pesanAkses = "Akses ditolak. Arsip semester khusus untuk Guru dan Administrator.";
    include 'akses_ditolak.php';
    exit;
}
$is_staff = true;

$daftar = daftar_semester_lengkap($conn);
$aktif = semester_aktif();

// Semester terpilih berlaku untuk seluruh halaman dan tersimpan di sesi.
$pilih = semester_pilihan($conn);
$kunci = $pilih['kunci'];

$siswa_id = isset($_GET['siswa_id']) ? (int)$_GET['siswa_id'] : 0;
$nama_filter = '';
if ($siswa_id > 0) {
    $q_nama = mysqli_query($conn, "SELECT nama FROM siswa WHERE id = $siswa_id");
    $cari_nama = mysqli_fetch_assoc($q_nama);
    if ($cari_nama) {
        $nama_filter = $cari_nama['nama'];
    } else {
        $siswa_id = 0;
    }
}

$per_halaman = 10;
$halaman = isset($_GET['halaman']) ? max(1, (int)$_GET['halaman']) : 1;
$hal_catatan = isset($_GET['catatan']) ? max(1, (int)$_GET['catatan']) : 1;

$cari = isset($_GET['cari']) ? trim((string)$_GET['cari']) : '';
$cari_like = mysqli_real_escape_string($conn, $cari);
$filter_kelas = isset($_GET['kelas']) ? trim((string)$_GET['kelas']) : '';
$filter_status_input = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

$status_norm = preg_replace('/[^a-z0-9]/', '', strtolower($filter_status_input));
$status_map = [
    'aman' => 'aman',
    'sp1' => 'sp1', 'spi' => 'sp1',
    'sp2' => 'sp2', 'spii' => 'sp2',
    'sp3' => 'sp3', 'spiii' => 'sp3',
    'sidang' => 'sidang', 'sidangkasus' => 'sidang'
];
$filter_status = $status_map[$status_norm] ?? '';

$semua_kelas = [];
$q_kelas = mysqli_query($conn, "SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas ASC");
while ($kk = mysqli_fetch_assoc($q_kelas)) {
    $semua_kelas[] = $kk;
}

$where_siswa = [];
if ($siswa_id > 0) {
    // Saat rincian dibuka, rekap hanya menampilkan siswa yang dipilih.
    $where_siswa[] = "s.id = $siswa_id";
} else {
    if ($cari !== '') {
        $where_siswa[] = "(s.nama LIKE '%$cari_like%' OR s.nis LIKE '%$cari_like%')";
    }
    if ($filter_kelas !== '') {
        $kelas_like = mysqli_real_escape_string($conn, $filter_kelas);
        $where_siswa[] = "k.nama_kelas LIKE '%$kelas_like%'";
    }
}
$where_siswa_sql = $where_siswa ? 'WHERE ' . implode(' AND ', $where_siswa) : '';

$having_status = '';
if ($filter_status !== '' && $siswa_id === 0) {
    $batas_status = [
        'aman' => 'poin_akhir = 0',
        'sp1' => 'poin_akhir > 0 AND poin_akhir <= 800',
        'sp2' => 'poin_akhir > 800 AND poin_akhir <= 1000',
        'sp3' => 'poin_akhir > 1000 AND poin_akhir <= 1200',
        'sidang' => 'poin_akhir > 1200',
    ];
    $having_status = 'HAVING ' . $batas_status[$filter_status];
}

$base_params = [
    'semester' => $kunci,
    'cari' => $cari,
    'kelas' => $filter_kelas,
    'status' => $filter_status_input,
];

// Unduh CSV seluruh catatan semester ini sebagai salinan.
if ($pilih && isset($_GET['unduh']) && $_GET['unduh'] === 'csv') {
    $mulai = $pilih['mulai'];
    $selesai = $pilih['selesai'];
    $q_unduh = mysqli_query($conn, "
        SELECT c.* FROM (
            SELECT pp.tanggal, pp.siswa_id, 'pelanggaran' AS jenis, p.nama_pelanggaran AS judul, p.poin, pp.keterangan, s.nama, s.nis, k.nama_kelas, u.nama AS dicatat_oleh
            FROM pencatatan_poin pp
            JOIN pelanggaran p ON pp.pelanggaran_id = p.id
            LEFT JOIN siswa s ON pp.siswa_id = s.id
            LEFT JOIN kelas k ON s.kelas_id = k.id
            LEFT JOIN users u ON pp.dicatat_oleh = u.id
            WHERE pp.tanggal BETWEEN '$mulai' AND '$selesai' AND pp.status_pelanggaran = 'diterima'
            UNION ALL
            SELECT pk.tanggal, pk.siswa_id, 'kebaikan', kb.nama_kegiatan, kb.poin, pk.keterangan, s.nama, s.nis, k.nama_kelas, u.nama
            FROM pencatatan_kebaikan pk
            JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id
            LEFT JOIN siswa s ON pk.siswa_id = s.id
            LEFT JOIN kelas k ON s.kelas_id = k.id
            LEFT JOIN users u ON pk.dicatat_oleh = u.id
            WHERE pk.tanggal BETWEEN '$mulai' AND '$selesai'
        ) c
        ORDER BY c.tanggal ASC, c.nama ASC
    ");

    $nama_file = 'arsip-' . strtolower(str_replace([' ', '/'], '-', $pilih['label'])) . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nama_file . '"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Tanggal', 'NIS', 'Nama', 'Kelas', 'Jenis', 'Aturan/Kegiatan', 'Poin', 'Keterangan', 'Dicatat oleh'], ',', '"', '');
    while ($r = mysqli_fetch_assoc($q_unduh)) {
        fputcsv($out, [
            $r['tanggal'],
            $r['nis'] === null ? '-' : csv_aman($r['nis']),
            $r['nama'] === null ? 'Siswa terhapus' : csv_aman($r['nama']),
            $r['nama_kelas'] === null ? '-' : csv_aman($r['nama_kelas']),
            $r['jenis'] === 'pelanggaran' ? 'Pelanggaran' : 'Kompensasi',
            csv_aman($r['judul']),
            (int)$r['poin'],
            csv_aman($r['keterangan']),
            csv_aman($r['dicatat_oleh']),
        ], ',', '"', '');
    }
    fclose($out);
    exit;
}

$rekap = [];
$catatan = [];
$total_siswa = 0;
$total_catatan = 0;
$tanpa_siswa = 0;
$total_halaman = 1;
$total_halaman_catatan = 1;
$offset = 0;

if ($pilih) {
    $mulai = $pilih['mulai'];
    $selesai = $pilih['selesai'];

    // Jumlah siswa yang punya catatan pada semester ini, sudah mengikuti pencarian/filter.
    $q_hitung = mysqli_query($conn, "
        SELECT COUNT(*) AS total FROM (
            SELECT s.id,
                GREATEST(
                    COALESCE(SUM(CASE WHEN x.tipe = 'p' THEN x.poin END), 0) -
                    COALESCE(SUM(CASE WHEN x.tipe = 'k' THEN x.poin END), 0), 0
                ) AS poin_akhir
            FROM siswa s
            LEFT JOIN kelas k ON s.kelas_id = k.id
            JOIN (
                SELECT pp.siswa_id, 'p' AS tipe, p.poin
                FROM pencatatan_poin pp
                JOIN pelanggaran p ON pp.pelanggaran_id = p.id
                WHERE pp.tanggal BETWEEN '$mulai' AND '$selesai' AND pp.status_pelanggaran = 'diterima'
                UNION ALL
                SELECT pk.siswa_id, 'k' AS tipe, kb.poin
                FROM pencatatan_kebaikan pk
                JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id
                WHERE pk.tanggal BETWEEN '$mulai' AND '$selesai'
            ) x ON x.siswa_id = s.id
            $where_siswa_sql
            GROUP BY s.id
            $having_status
        ) d
    ");
    $total_siswa = (int)mysqli_fetch_assoc($q_hitung)['total'];
    $total_halaman = max(1, (int)ceil($total_siswa / $per_halaman));
    $halaman = min($halaman, $total_halaman);
    $offset = ($halaman - 1) * $per_halaman;

    // Rekap poin tiap siswa, dibatasi 10 siswa per halaman.
    $q_rekap = mysqli_query($conn, "
        SELECT s.id, s.nis, s.nama, k.nama_kelas,
            COALESCE(SUM(CASE WHEN x.tipe = 'p' THEN x.poin END), 0) AS poin_pelanggaran,
            COALESCE(SUM(CASE WHEN x.tipe = 'k' THEN x.poin END), 0) AS poin_kebaikan,
            COALESCE(SUM(CASE WHEN x.tipe = 'p' THEN 1 ELSE 0 END), 0) AS jml_pelanggaran,
            COALESCE(SUM(CASE WHEN x.tipe = 'k' THEN 1 ELSE 0 END), 0) AS jml_kebaikan,
            GREATEST(
                COALESCE(SUM(CASE WHEN x.tipe = 'p' THEN x.poin END), 0) -
                COALESCE(SUM(CASE WHEN x.tipe = 'k' THEN x.poin END), 0), 0
            ) AS poin_akhir
        FROM siswa s
        LEFT JOIN kelas k ON s.kelas_id = k.id
        JOIN (
            SELECT pp.siswa_id, 'p' AS tipe, p.poin
            FROM pencatatan_poin pp
            JOIN pelanggaran p ON pp.pelanggaran_id = p.id
            WHERE pp.tanggal BETWEEN '$mulai' AND '$selesai' AND pp.status_pelanggaran = 'diterima'
            UNION ALL
            SELECT pk.siswa_id, 'k' AS tipe, kb.poin
            FROM pencatatan_kebaikan pk
            JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id
            WHERE pk.tanggal BETWEEN '$mulai' AND '$selesai'
        ) x ON x.siswa_id = s.id
        $where_siswa_sql
        GROUP BY s.id
        $having_status
        ORDER BY poin_akhir DESC, s.nama ASC
        LIMIT $offset, $per_halaman
    ");
    while ($r = mysqli_fetch_assoc($q_rekap)) {
        $rekap[] = $r;
    }

    // Catatan milik siswa yang sudah dihapus tetap tersimpan, tapi tidak masuk rekap.
    $q_tercatat = mysqli_query($conn, "
        SELECT COUNT(*) AS jml FROM (
            SELECT pp.siswa_id FROM pencatatan_poin pp JOIN siswa s ON s.id = pp.siswa_id
            WHERE pp.tanggal BETWEEN '$mulai' AND '$selesai' AND pp.status_pelanggaran = 'diterima'
            UNION ALL
            SELECT pk.siswa_id FROM pencatatan_kebaikan pk JOIN siswa s ON s.id = pk.siswa_id
            WHERE pk.tanggal BETWEEN '$mulai' AND '$selesai'
        ) y
    ");
    $tercatat = (int)mysqli_fetch_assoc($q_tercatat)['jml'];
    $tanpa_siswa = max(0, (int)$pilih['jumlah'] - $tercatat);

    // Rincian catatan semester terpilih, opsional difilter satu siswa.
    $filter_siswa = $siswa_id > 0 ? "WHERE c.siswa_id = $siswa_id" : "";
    $q_hitung_catatan = mysqli_query($conn, "
        SELECT COUNT(*) AS total FROM (
            SELECT pp.tanggal, pp.siswa_id FROM pencatatan_poin pp
            WHERE pp.tanggal BETWEEN '$mulai' AND '$selesai' AND pp.status_pelanggaran = 'diterima'
            UNION ALL
            SELECT pk.tanggal, pk.siswa_id FROM pencatatan_kebaikan pk
            WHERE pk.tanggal BETWEEN '$mulai' AND '$selesai'
        ) c
        $filter_siswa
    ");
    $total_catatan = (int)mysqli_fetch_assoc($q_hitung_catatan)['total'];
    $total_halaman_catatan = max(1, (int)ceil($total_catatan / $per_halaman));
    $hal_catatan = min($hal_catatan, $total_halaman_catatan);
    $offset_catatan = ($hal_catatan - 1) * $per_halaman;

    $q_catatan = mysqli_query($conn, "
        SELECT c.* FROM (
            SELECT pp.tanggal, pp.siswa_id, 'pelanggaran' AS jenis, p.nama_pelanggaran AS judul, p.poin, pp.keterangan, s.nama, s.nis, k.nama_kelas
            FROM pencatatan_poin pp
            JOIN pelanggaran p ON pp.pelanggaran_id = p.id
            LEFT JOIN siswa s ON pp.siswa_id = s.id
            LEFT JOIN kelas k ON s.kelas_id = k.id
            WHERE pp.tanggal BETWEEN '$mulai' AND '$selesai' AND pp.status_pelanggaran = 'diterima'
            UNION ALL
            SELECT pk.tanggal, pk.siswa_id, 'kebaikan', kb.nama_kegiatan, kb.poin, pk.keterangan, s.nama, s.nis, k.nama_kelas
            FROM pencatatan_kebaikan pk
            JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id
            LEFT JOIN siswa s ON pk.siswa_id = s.id
            LEFT JOIN kelas k ON s.kelas_id = k.id
            WHERE pk.tanggal BETWEEN '$mulai' AND '$selesai'
        ) c
        $filter_siswa
        ORDER BY c.tanggal DESC, c.nama ASC
        LIMIT $offset_catatan, $per_halaman
    ");
    while ($q_catatan && ($r = mysqli_fetch_assoc($q_catatan))) {
        $catatan[] = $r;
    }
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_rekap($rekap, $siswa_id, $base_params),
        'info' => info_hasil_rekap($total_siswa, $offset, count($rekap)) . ' · Halaman ' . $halaman . ' dari ' . $total_halaman,
        'halaman' => paginasi_arsip($halaman, $total_halaman, $base_params, 'halaman')
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Arsip Semester - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="autocomplete.js" defer></script>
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

            <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">Arsip Semester</h2>
                    <p class="text-sm text-gray-600">Pilih semester untuk mengubah konteks seluruh halaman. Daftar siswa di Data Siswa dan Monitoring ikut menyesuaikan.</p>
                </div>
                <?php if ($pilih): ?>
                    <a href="arsip_semester.php?semester=<?= urlencode($pilih['kunci']) ?>&amp;unduh=csv" class="inline-flex min-h-[44px] shrink-0 items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-4 text-sm font-semibold text-[#1e3a5f] shadow-sm transition hover:bg-gray-50">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v11m0 0l-4-4m4 4l4-4"/></svg>
                        Unduh CSV semester ini
                    </a>
                <?php endif; ?>
            </div>

            <?php if (!$daftar): ?>
                <div class="max-w-2xl rounded-2xl border border-gray-200 bg-white px-6 py-10">
                    <p class="text-sm font-semibold text-gray-800">Belum ada catatan yang bisa diarsipkan.</p>
                    <p class="mt-1 text-sm text-gray-600">Semester muncul di sini otomatis begitu ada pelanggaran atau kompensasi yang dicatat.</p>
                    <a href="catat_poin.php" class="mt-4 inline-flex min-h-[44px] items-center text-sm font-semibold text-[#0073E6] hover:underline">Catat pelanggaran</a>
                </div>
            <?php else: ?>

                <!-- Pilih semester -->
                <nav aria-label="Pilih semester" class="mb-6 flex flex-wrap gap-2">
                    <?php foreach ($daftar as $k => $s): $terpilih = ($k === $kunci); ?>
                        <a href="arsip_semester.php?semester=<?= urlencode($k) ?>"
                           <?= $terpilih ? 'aria-current="true"' : '' ?>
                           class="inline-flex min-h-[44px] items-center gap-2 rounded-xl border px-4 text-sm font-semibold transition <?= $terpilih ? 'border-[#1e3a5f] bg-[#1e3a5f] text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-gray-300' ?>">
                            <?= e($s['label']) ?>
                            <span class="text-xs font-medium <?= $terpilih ? 'text-blue-100' : 'text-gray-500' ?>"><?= (int)$s['jumlah'] ?><span class="sr-only"> catatan</span></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <!-- Rekap semester -->
                <section class="rounded-2xl border border-gray-200 bg-white">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-gray-100 px-4 py-3">
                        <div>
                            <h3 class="text-sm font-semibold text-[#1e3a5f]">Rekap <?= e($pilih['label']) ?></h3>
                            <p class="mt-0.5 text-xs text-gray-600">
                                <?= e(format_rentang_semester($pilih)) ?> &middot;
                                <span id="hasilCount" role="status"><?= e(info_hasil_rekap($total_siswa, $offset, count($rekap))) ?> &middot; Halaman <?= $halaman ?> dari <?= $total_halaman ?></span>
                            </p>
                        </div>
                        <?php if ($pilih['kunci'] === $aktif['kunci']): ?>
                            <span class="rounded-lg bg-[#F0F7FF] px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-[#0057B8]">Semester berjalan</span>
                        <?php endif; ?>
                    </div>

                    <!-- Pencarian langsung + panel filter -->
                    <form method="GET" action="" id="filterForm" class="flex flex-col gap-2 border-b border-gray-100 px-4 py-3" role="search">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative flex-1 min-w-[200px]">
                                <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                <input type="text" id="liveCari" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama atau NIS..." autocomplete="off" aria-label="Cari siswa" class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                            </div>
                            <button type="button" id="tombolFilter" aria-expanded="false" aria-controls="panelFilter" class="inline-flex items-center gap-2 min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-[#1e3a5f] hover:bg-gray-50">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                                <span id="labelFilter">Filter</span>
                            </button>
                            <button type="button" id="cariReset" class="min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-red-500 hover:bg-red-50">Reset</button>
                        </div>

                        <div id="panelFilter" hidden>
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="relative min-w-[180px] flex-1">
                                    <input type="text" id="filterKelas" name="kelas" data-autocomplete="daftarKelas" data-semua="Semua Kelas" value="<?= e($filter_kelas) ?>" placeholder="Kelas (ketik/cari)" autocomplete="off" aria-label="Filter kelas" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarKelas" hidden>
                                        <?php foreach ($semua_kelas as $kk): ?>
                                            <option value="<?= e($kk['nama_kelas']) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="relative min-w-[180px] flex-1">
                                    <input type="text" id="filterStatus" name="status" data-autocomplete="daftarStatusRekap" data-semua="Semua Status" value="<?= e($filter_status_input) ?>" placeholder="Status (ketik/cari)" autocomplete="off" aria-label="Filter status" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarStatusRekap" hidden>
                                        <option value="Aman"></option>
                                        <option value="SP I"></option>
                                        <option value="SP II"></option>
                                        <option value="SP III"></option>
                                        <option value="Sidang kasus"></option>
                                    </datalist>
                                </div>
                            </div>
                        </div>
                    </form>

                    <div class="overflow-x-auto">
                        <table id="tabelRekap" class="w-full text-sm text-left">
                            <thead class="border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th scope="col" class="px-3 py-2 sm:px-4">Siswa</th>
                                    <th scope="col" class="px-2 py-2 text-center sm:px-4">Poin akhir</th>
                                    <th scope="col" class="px-2 py-2 text-right sm:px-4">Rincian</th>
                                </tr>
                            </thead>
                            <tbody id="barisRekap" class="divide-y divide-gray-100">
                                <?= render_baris_rekap($rekap, $siswa_id, $base_params) ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($tanpa_siswa > 0): ?>
                        <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-600">
                            <?= (int)$tanpa_siswa ?> catatan milik siswa yang sudah dihapus tetap tersimpan dan tampil di rincian.
                        </p>
                    <?php endif; ?>
                </section>
                <div id="halamanArea"><?= paginasi_arsip($halaman, $total_halaman, $base_params, 'halaman') ?></div>

                <?php if ($siswa_id > 0): ?>
                <div id="rincianWrap">
                <!-- Rincian catatan -->
                <section class="mt-6 overflow-hidden rounded-2xl border border-gray-200 bg-white">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
                        <div>
                            <h3 class="text-sm font-semibold text-[#1e3a5f]">Rincian <?= e($nama_filter) ?></h3>
                            <p class="mt-0.5 text-xs text-gray-600">
                                Halaman <?= $hal_catatan ?> dari <?= $total_halaman_catatan ?>
                                &middot; <?= count($catatan) ?> dari <?= (int)$total_catatan ?> catatan
                            </p>
                        </div>
                        <a href="<?= e('arsip_semester.php?' . http_build_query(array_merge($base_params, ['halaman' => $halaman]))) ?>" class="inline-flex min-h-[36px] items-center text-xs font-semibold text-[#0073E6] hover:underline">Tutup rincian</a>
                    </div>

                    <?php if (!$catatan): ?>
                        <div class="px-6 py-10">
                            <p class="text-sm font-semibold text-gray-800">Tidak ada catatan untuk siswa ini.</p>
                            <p class="mt-1 text-sm text-gray-600">Tutup rincian untuk kembali ke daftar siswa.</p>
                        </div>
                    <?php else: ?>
                        <ul class="divide-y divide-gray-100">
                            <?php foreach ($catatan as $c): $langgar = ($c['jenis'] === 'pelanggaran'); ?>
                                <li class="flex items-start justify-between gap-3 px-4 py-2">
                                    <div class="min-w-0">
                                        <p class="text-[10px] font-bold uppercase tracking-wide <?= $langgar ? 'text-red-700' : 'text-green-700' ?>">
                                            <?= $langgar ? 'Pelanggaran' : 'Kompensasi' ?> &middot; <?= date('d/m/Y', strtotime($c['tanggal'])) ?> &middot; <?= e($c['nama'] ?? 'Siswa terhapus') ?>
                                        </p>
                                        <p class="text-sm text-gray-800"><?= e($c['judul']) ?><?php if (trim((string)$c['keterangan']) !== ''): ?> <span class="text-xs text-gray-600">&middot; <?= e($c['keterangan']) ?></span><?php endif; ?></p>
                                    </div>
                                    <span class="shrink-0 text-sm font-bold tabular-nums <?= $langgar ? 'text-red-700' : 'text-green-700' ?>"><?= $langgar ? '+' : '&minus;' ?><?= (int)$c['poin'] ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
                <?= paginasi_arsip($hal_catatan, $total_halaman_catatan, ['semester' => $kunci, 'siswa_id' => $siswa_id], 'catatan') ?>
                </div>
                <?php endif; ?>

            <?php endif; ?>

        </main>
    </div>
    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>

    <script>
    (function () {
        var form = document.getElementById('filterForm');
        var input = document.getElementById('liveCari');
        var kelas = document.getElementById('filterKelas');
        var status = document.getElementById('filterStatus');
        var reset = document.getElementById('cariReset');
        var tbody = document.getElementById('barisRekap');
        var info = document.getElementById('hasilCount');
        var area = document.getElementById('halamanArea');
        var tombolFilter = document.getElementById('tombolFilter');
        var panel = document.getElementById('panelFilter');

        if (!form || !input || !tbody) return;

        var timer = null;
        var urutan = 0;

        function setPanel(buka) {
            if (!panel || !tombolFilter) return;
            if (buka) {
                panel.removeAttribute('hidden');
            } else {
                panel.setAttribute('hidden', '');
            }
            tombolFilter.setAttribute('aria-expanded', buka ? 'true' : 'false');
            var label = document.getElementById('labelFilter');
            if (label) label.textContent = buka ? 'Tutup Filter' : 'Filter';
        }

        if (tombolFilter && panel) {
            tombolFilter.addEventListener('click', function () {
                var buka = panel.hasAttribute('hidden');
                setPanel(buka);
                if (buka && kelas) kelas.focus();
            });

            if ((kelas && kelas.value) || (status && status.value)) {
                setPanel(true);
            }
        }

        function muatUlang() {
            var nomor = ++urutan;
            var value = input.value.trim();
            var kelasValue = kelas ? kelas.value.trim() : '';
            var statusValue = status ? status.value.trim() : '';

            var urlSekarang = new URL(window.location.href);
            var params = new URLSearchParams();
            var semesterUrl = urlSekarang.searchParams.get('semester');
            if (semesterUrl) params.set('semester', semesterUrl);
            params.set('cari', value);
            params.set('kelas', kelasValue);
            params.set('status', statusValue);
            params.set('halaman', '1');
            params.set('ajax', '1');

            fetch('arsip_semester.php?' + params.toString(), { credentials: 'same-origin' })
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (data) {
                    if (!data || nomor !== urutan) return;

                    document.body.click();
                    tbody.innerHTML = data.baris;
                    if (info) info.textContent = data.info;
                    if (area) area.innerHTML = data.halaman;

                    var rincian = document.getElementById('rincianWrap');
                    if (rincian) rincian.remove();

                    var url = new URL(window.location.href);
                    url.searchParams.set('cari', value);
                    url.searchParams.set('kelas', kelasValue);
                    url.searchParams.set('status', statusValue);
                    ['halaman', 'ajax', 'siswa_id', 'catatan'].forEach(function (k) {
                        url.searchParams.delete(k);
                    });
                    history.replaceState(null, '', url);
                })
                .catch(function () {});
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(muatUlang, 180);
        });

        [kelas, status].forEach(function (el) {
            if (!el) return;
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
                if (kelas) kelas.value = '';
                if (status) status.value = '';
                muatUlang();
            });
        }
    })();
    </script>
</body>
</html>
