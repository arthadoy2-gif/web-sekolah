<?php
session_start();
require 'koneksi.php';
require_once 'semester.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id"));

// Hanya guru dan admin yang boleh melihat halaman monitoring
if (!$user || $user['status'] !== 'aktif' || $user['role'] === 'siswa') {
    $pesanAkses = "Akses ditolak. Halaman monitoring khusus untuk Guru dan Administrator.";
    include 'akses_ditolak.php';
    exit;
}
$is_staff = true;

// Filter: pencarian nama/NIS, kelas, status, dan pagination
$per_halaman = 10;

$search = isset($_GET['cari']) ? trim((string)$_GET['cari']) : '';
$search_like = mysqli_real_escape_string($conn, $search);

$kelas_filter = isset($_GET['kelas']) ? trim((string)$_GET['kelas']) : '';
$status_input = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

$status_map = [
    'aman' => 'aman', 'AMAN' => 'aman',
    'sp1' => 'sp1', 'SP I' => 'sp1', 'SPI' => 'sp1', 'spi' => 'sp1',
    'sp2' => 'sp2', 'SP II' => 'sp2', 'SPII' => 'sp2', 'spii' => 'sp2',
    'sp3' => 'sp3', 'SP III' => 'sp3', 'SPIII' => 'sp3', 'spiii' => 'sp3',
    'tinjauan' => 'tinjauan', 'Tinjauan Kasus' => 'tinjauan',
    'tinjauan kasus' => 'tinjauan', 'TINJAUAN KASUS / DIKEMBALIKAN' => 'tinjauan'
];
$status_filter = $status_map[$status_input] ?? '';

$halaman = isset($_GET['halaman']) ? max(1, (int)$_GET['halaman']) : 1;

$semester = semester_pilihan($conn);
$kondisi_semester = semester_siswa_kondisi($conn, $semester, 'id');

$where = [];
if ($kondisi_semester !== '') {
    $where[] = $kondisi_semester;
}

if ($search !== '') {
    $where[] = "(nama LIKE '%$search_like%' OR nis LIKE '%$search_like%')";
}

if ($kelas_filter !== '') {
    $kelas_like = mysqli_real_escape_string($conn, $kelas_filter);
    $where[] = "nama_kelas LIKE '%$kelas_like%'";
}

// Batas status mengikuti klasifikasi yang dipakai di tabel
$poin_akhir_sql = "GREATEST(poin_pelanggaran - poin_kebaikan, 0)";
if ($status_filter === 'aman') {
    $where[] = "$poin_akhir_sql = 0";
} elseif ($status_filter === 'sp1') {
    $where[] = "$poin_akhir_sql BETWEEN 1 AND 800";
} elseif ($status_filter === 'sp2') {
    $where[] = "$poin_akhir_sql BETWEEN 801 AND 1000";
} elseif ($status_filter === 'sp3') {
    $where[] = "$poin_akhir_sql BETWEEN 1001 AND 1200";
} elseif ($status_filter === 'tinjauan') {
    $where[] = "$poin_akhir_sql > 1200";
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$base_query = "
    FROM (
        SELECT
            s.id,
            s.kelas_id,
            s.nis,
            s.nama,
            k.nama_kelas,
            COALESCE((SELECT SUM(p.poin) FROM pencatatan_poin pp JOIN pelanggaran p ON pp.pelanggaran_id = p.id WHERE pp.siswa_id = s.id AND pp.status_pelanggaran = 'diterima'), 0) AS poin_pelanggaran,
            COALESCE((SELECT SUM(kb.poin) FROM pencatatan_kebaikan pk JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id WHERE pk.siswa_id = s.id), 0) AS poin_kebaikan
        FROM siswa s
        LEFT JOIN kelas k ON s.kelas_id = k.id
    ) AS data_poin
    $where_sql
";

$hitungan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total $base_query"));
$total_data = (int)$hitungan['total'];
$total_halaman = max(1, (int)ceil($total_data / $per_halaman));
$halaman = min($halaman, $total_halaman);
$offset = ($halaman - 1) * $per_halaman;

$result = mysqli_query($conn, "
    SELECT *
    $base_query
    ORDER BY (poin_pelanggaran - poin_kebaikan) DESC, nama ASC
    LIMIT $offset, $per_halaman
");

$rows = [];
while ($row = mysqli_fetch_assoc($result)) {
    $rows[] = $row;
}

$kelas_result = mysqli_query($conn, "SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas ASC");
$semua_kelas = [];
while ($k = mysqli_fetch_assoc($kelas_result)) {
    $semua_kelas[] = $k;
}

$filter_aktif = ($search !== '' || $kelas_filter !== '' || $status_input !== '' || $semester['kunci'] !== semester_aktif()['kunci']);
$base_params = ['cari' => $search, 'kelas' => $kelas_filter, 'status' => $status_input, 'semester' => $semester['kunci']];

function status_poin($poin)
{
    if ($poin > 1200) {
        return [
            'bg-red-50/50',
            "<span class='px-2.5 py-1 text-xs font-bold bg-red-100 text-red-700 rounded border border-red-200'>TINJAUAN KASUS / DIKEMBALIKAN</span>",
            'Segera laksanakan sidang Majelis Guru & Kepala Sekolah.'
        ];
    }
    if ($poin >= 1001) {
        return [
            'bg-orange-50/30',
            "<span class='px-2.5 py-1 text-xs font-bold bg-orange-100 text-orange-700 rounded border border-orange-200'>SP III (Peringatan Keras)</span>",
            'Pemanggilan Orang Tua, ditangani Kesiswaan.'
        ];
    }
    if ($poin >= 801) {
        return [
            'bg-yellow-50/30',
            "<span class='px-2.5 py-1 text-xs font-bold bg-yellow-100 text-yellow-700 rounded border border-yellow-200'>SP II (Peringatan Sedang)</span>",
            'Ditangani oleh Wali Kelas, BK & Ketua Jurusan.'
        ];
    }
    if ($poin > 0) {
        return [
            'hover:bg-gray-50/50',
            "<span class='px-2.5 py-1 text-xs font-bold bg-blue-100 text-blue-700 rounded border border-blue-200'>SP I (Peringatan Ringan)</span>",
            'Ditangani oleh Wali Kelas & BK.'
        ];
    }
    return [
        'hover:bg-gray-50/50',
        "<span class='px-2.5 py-1 text-xs font-bold bg-green-100 text-green-700 rounded border border-green-200'>AMAN</span>",
        'Berkelakuan baik sejauh ini.'
    ];
}

function info_hasil($total, $offset, $ditampilkan)
{
    if ($total === 0) {
        return 'Tidak ada siswa ditemukan.';
    }
    return 'Menampilkan ' . ($offset + 1) . '–' . ($offset + $ditampilkan) . ' dari ' . $total . ' siswa';
}

function render_baris_monitoring($rows, $offset, $filter_aktif)
{
    if (empty($rows)) {
        return '<tr><td colspan="5" class="px-6 py-10 text-center text-gray-400">Tidak ada data siswa yang cocok.</td></tr>';
    }

    $html = '';

    foreach ($rows as $i => $row) {
        $poin_akhir = (int)$row['poin_pelanggaran'] - (int)$row['poin_kebaikan'];
        if ($poin_akhir < 0) {
            $poin_akhir = 0;
        }

        [$bg_row, $badge, $saran] = status_poin($poin_akhir);
        $nomor = $offset + $i + 1;
        $medali = (!$filter_aktif && $poin_akhir > 0 && $nomor <= 3);

        $html .= '<tr class="' . $bg_row . ' transition" data-siswa>';

        $html .= '<td class="px-6 py-4 whitespace-nowrap">';
        if ($medali) {
            $html .= '<div class="w-8 h-8 rounded-full bg-red-100 text-red-600 flex items-center justify-center font-bold border border-red-200">#' . $nomor . '</div>';
        } elseif ($poin_akhir > 0) {
            $html .= '<div class="w-8 h-8 rounded-full bg-gray-100 text-gray-500 flex items-center justify-center font-bold text-xs">#' . $nomor . '</div>';
        } else {
            $html .= '<span class="text-gray-300">-</span>';
        }
        $html .= '</td>';

        $html .= '<td class="px-6 py-4">';
        $html .= '<p class="font-bold text-gray-800">' . e($row['nama']) . '</p>';
        $html .= '<p class="text-[10px] font-semibold text-gray-500 uppercase mt-0.5">NIS: ' . e($row['nis']) . ' &bull; ' . e($row['nama_kelas'] ?? 'Tanpa Kelas') . '</p>';
        $html .= '</td>';

        $html .= '<td class="px-6 py-4 text-center whitespace-nowrap">';
        $html .= '<div class="flex items-center justify-center gap-1.5 text-xs">';
        $html .= '<span class="text-red-500 font-bold" title="Total Pelanggaran">+' . (int)$row['poin_pelanggaran'] . '</span>';
        $html .= '<span class="text-gray-300">/</span>';
        $html .= '<span class="text-green-500 font-bold" title="Kompensasi Kebaikan">-' . (int)$row['poin_kebaikan'] . '</span>';
        $html .= '<span class="text-gray-300">=</span>';
        $html .= '<span class="text-lg font-black ' . ($poin_akhir > 0 ? 'text-[#1e3a5f]' : 'text-gray-300') . ' ml-1">' . $poin_akhir . '</span>';
        $html .= '</div></td>';

        $html .= '<td class="px-6 py-4"><div class="mb-1.5">' . $badge . '</div><p class="text-[10px] text-gray-500">' . $saran . '</p></td>';

        $html .= '<td class="px-6 py-4 text-right whitespace-nowrap">';
        $html .= '<a href="laporan.php?siswa_id=' . (int)$row['id'] . '" class="inline-flex items-center gap-1.5 bg-white border border-gray-200 hover:bg-gray-50 text-[#1e3a8a] px-3 py-1.5 rounded-lg text-xs font-semibold transition shadow-sm">Detail</a>';
        $html .= '</td>';

        $html .= '</tr>';
    }

    return $html;
}

function render_halaman($halaman, $total_halaman, $params)
{
    if ($total_halaman <= 1) {
        return '';
    }

    $mulai = max(1, $halaman - 2);
    $selesai = min($total_halaman, $mulai + 4);
    $mulai = max(1, $selesai - 4);

    $href = function ($n) use ($params) {
        return e('?' . http_build_query(array_merge($params, ['halaman' => $n])));
    };

    $html = '<nav class="flex flex-col items-center gap-2 mt-4" aria-label="Navigasi halaman">';
    $html .= '<p class="text-center text-xs text-gray-500">Halaman ' . $halaman . ' dari ' . $total_halaman . '</p>';
    $html .= '<div class="flex flex-wrap items-center justify-center gap-1">';

    if ($halaman > 1) {
        $html .= '<a href="' . $href($halaman - 1) . '" class="inline-flex min-h-[36px] items-center justify-center px-3 rounded-lg border border-gray-200 bg-white text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50">Sebelumnya</a>';
    }

    for ($n = $mulai; $n <= $selesai; $n++) {
        $aktif = ($n === $halaman);
        $kelas = $aktif
            ? 'inline-flex min-h-[36px] min-w-[36px] items-center justify-center px-2 rounded-lg text-xs font-bold bg-[#1e3a5f] text-white'
            : 'inline-flex min-h-[36px] min-w-[36px] items-center justify-center px-2 rounded-lg text-xs font-semibold text-[#1e3a5f] border border-gray-200 bg-white hover:bg-gray-50';
        $html .= '<a href="' . $href($n) . '" class="' . $kelas . '"' . ($aktif ? ' aria-current="page"' : '') . '>' . $n . '</a>';
    }

    if ($halaman < $total_halaman) {
        $html .= '<a href="' . $href($halaman + 1) . '" class="inline-flex min-h-[36px] items-center justify-center px-3 rounded-lg border border-gray-200 bg-white text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50">Berikutnya</a>';
    }

    $html .= '</div></nav>';

    return $html;
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_monitoring($rows, $offset, $filter_aktif),
        'info' => info_hasil($total_data, $offset, count($rows)),
        'halaman' => render_halaman($halaman, $total_halaman, $base_params)
    ]);
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Monitoring Poin - Buku Tatib</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <script src="autocomplete.js" defer></script>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>

</head>

<body class="bg-[#f8fafc] min-h-screen flex flex-col">

    <!-- Header Top Bar -->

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

    <!-- Layout Wrapper -->

    <div class="flex flex-1 overflow-hidden">

        <!-- Sidebar Terintegrasi -->

        <?php include 'sidebar.php'; ?>

        <!-- Main Content Area -->

        <main class="flex-1 p-6 md:p-10 overflow-y-auto">

            <div class="mb-8">

                <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">
                    Monitoring Kedisiplinan
                </h2>

                <p class="text-sm text-gray-500">
                    Pantau akumulasi poin siswa. Data ditampilkan 10 siswa per halaman.
                    Semester: <span class="font-semibold text-[#1e3a5f]"><?= e($semester['label']) ?></span>
                </p>

            </div>

            <!-- Tabel Monitoring -->

            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">

                <div class="px-6 py-4 border-b border-gray-200">

                    <form method="GET" action="" id="filterForm" class="flex flex-col gap-2" role="search">

                        <div class="flex flex-wrap items-center gap-2">

                            <div class="relative min-w-[200px] flex-1">

                                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true"></i>

                                <input
                                    type="text"
                                    id="liveCari"
                                    name="cari"
                                    value="<?= e($search) ?>"
                                    placeholder="Cari nama atau NIS..."
                                    autocomplete="off"
                                    aria-label="Cari nama atau NIS siswa"
                                    class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]"
                                >

                            </div>

                            <button type="button" id="tombolFilter" aria-expanded="false" aria-controls="panelFilter" class="inline-flex items-center gap-2 min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-[#1e3a5f] hover:bg-gray-50">

                                <i class="bi bi-funnel" aria-hidden="true"></i>

                                <span id="labelFilter">Filter</span>

                            </button>

                            <button type="button" id="cariReset" class="min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-red-500 hover:bg-red-50">
                                Reset
                            </button>

                        </div>

                        <div id="panelFilter" hidden>

                            <div class="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-white p-3">

                                <div class="relative min-w-[180px] flex-1">

                                    <input type="text" id="filterKelas" name="kelas" data-autocomplete="daftarKelas" data-semua="Semua Kelas" value="<?= e($kelas_filter) ?>" placeholder="Kelas (ketik/cari)" autocomplete="off" aria-label="Filter kelas" class="w-full min-h-[44px] px-3 rounded-lg border border-gray-300 bg-gray-50 text-sm text-[#1e3a5f] focus:outline-none focus:ring-2 focus:ring-[#0073E6]">

                                    <datalist id="daftarKelas" hidden>
                                        <?php foreach ($semua_kelas as $k): ?>
                                            <option value="<?= e($k['nama_kelas']) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>

                                </div>

                                <div class="relative min-w-[180px] flex-1">

                                    <input type="text" id="filterStatus" name="status" data-autocomplete="daftarStatus" data-semua="Semua Status" value="<?= e($status_input) ?>" placeholder="Status (ketik/cari)" autocomplete="off" aria-label="Filter status" class="w-full min-h-[44px] px-3 rounded-lg border border-gray-300 bg-gray-50 text-sm text-[#1e3a5f] focus:outline-none focus:ring-2 focus:ring-[#0073E6]">

                                    <datalist id="daftarStatus" hidden>
                                        <option value="AMAN"></option>
                                        <option value="SP I"></option>
                                        <option value="SP II"></option>
                                        <option value="SP III"></option>
                                        <option value="Tinjauan Kasus"></option>
                                    </datalist>

                                </div>

                            </div>

                        </div>

                    </form>

                </div>

                <div class="overflow-x-auto">

                    <table class="w-full text-sm text-left">

                        <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] font-bold tracking-wider border-b border-gray-200">

                            <tr>

                                <th class="px-6 py-4">Peringkat</th>

                                <th class="px-6 py-4">Siswa</th>

                                <th class="px-6 py-4 text-center">Rekap Poin</th>

                                <th class="px-6 py-4">Status / Tindakan</th>

                                <th class="px-6 py-4 text-right">Aksi</th>

                            </tr>

                        </thead>

                        <tbody class="divide-y divide-gray-100" id="monitoringBody">

                            <?= render_baris_monitoring($rows, $offset, $filter_aktif) ?>

                        </tbody>

                    </table>

                </div>

                <div class="px-6 py-4">
                    <p id="hasilCount" class="text-xs text-gray-500 mb-2" role="status">
                        <?= e(info_hasil($total_data, $offset, count($rows))) ?>
                    </p>

                    <div id="halamanArea">
                        <?= render_halaman($halaman, $total_halaman, $base_params) ?>
                    </div>
                </div>

            </div>

        </main>

    </div>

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

    <script>

    (function () {

        var form = document.getElementById('filterForm');

        var input = document.getElementById('liveCari');

        var kelas = document.getElementById('filterKelas');

        var status = document.getElementById('filterStatus');

        var reset = document.getElementById('cariReset');

        var tbody = document.getElementById('monitoringBody');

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

            var params = new URLSearchParams();

            params.set('cari', value);

            params.set('kelas', kelasValue);

            params.set('status', statusValue);

            params.set('halaman', '1');

            params.set('ajax', '1');

            fetch('monitoring.php?' + params.toString(), { credentials: 'same-origin' })

                .then(function (res) { return res.ok ? res.json() : null; })

                .then(function (data) {

                    if (!data || nomor !== urutan) return;

                    tbody.innerHTML = data.baris;

                    info.textContent = data.info;

                    area.innerHTML = data.halaman;

                    var url = new URL(window.location.href);

                    url.searchParams.set('cari', value);

                    url.searchParams.set('kelas', kelasValue);

                    url.searchParams.set('status', statusValue);

                    url.searchParams.delete('halaman');

                    url.searchParams.delete('ajax');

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
