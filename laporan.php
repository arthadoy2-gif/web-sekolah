<?php
session_start();
require 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function format_tgl($tgl) { return date('d/m/Y', strtotime($tgl)); }

$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id"));

// Hanya staff (Guru/Admin) yang boleh buka cetak laporan
if (!$user || $user['status'] !== 'aktif' || $user['role'] === 'siswa') {
    $pesanAkses = "Akses ditolak. Halaman khusus Guru dan Administrator.";
    include 'akses_ditolak.php';
    exit;
}

$is_staff = true;

// Ambil data untuk dropdown pencarian
$list_siswa = mysqli_query(
    $conn,
    "SELECT s.id, s.nama, s.nis, k.nama_kelas 
     FROM siswa s 
     LEFT JOIN kelas k ON s.kelas_id = k.id 
     ORDER BY k.nama_kelas ASC, s.nama ASC"
);

// Jika ada siswa yang dipilih
$siswa_id = isset($_GET['siswa_id']) ? (int)$_GET['siswa_id'] : 0;

$data_siswa = null;
$riwayat = [];
$total_pel = 0;
$total_keb = 0;

if ($siswa_id > 0) {

    // 1. Ambil Profil Siswa

    $q_siswa = mysqli_query(
        $conn,
        "SELECT s.*, k.nama_kelas 
         FROM siswa s 
         LEFT JOIN kelas k ON s.kelas_id = k.id 
         WHERE s.id = $siswa_id"
    );

    $data_siswa = mysqli_fetch_assoc($q_siswa);

    if ($data_siswa) {

        // 2. Ambil Riwayat Pelanggaran
        // Ambil nama guru berdasarkan dicatat_oleh

        $q_pelanggaran = mysqli_query(
            $conn,
            "
            SELECT 
                pp.tanggal,
                p.nama_pelanggaran as kegiatan,
                p.poin,
                pp.keterangan,
                u.nama as guru,
                'pelanggaran' as tipe 
            FROM pencatatan_poin pp 
            JOIN pelanggaran p ON pp.pelanggaran_id = p.id 
            LEFT JOIN users u ON pp.dicatat_oleh = u.id 
            WHERE pp.siswa_id = $siswa_id AND pp.status_pelanggaran = 'diterima'
            "
        );

        while($r = mysqli_fetch_assoc($q_pelanggaran)) {

            if (empty($r['guru'])) {
                $r['guru'] = 'Guru tidak diketahui';
            }

            $riwayat[] = $r;

            $total_pel += $r['poin'];
        }


        // 3. Ambil Riwayat Kebaikan/PLH

        $q_kebaikan = @mysqli_query(
            $conn,
            "
            SELECT 
                pk.tanggal,
                kb.nama_kegiatan as kegiatan,
                kb.poin,
                pk.keterangan,
                u.nama as guru,
                'kebaikan' as tipe 
            FROM pencatatan_kebaikan pk 
            JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id 
            LEFT JOIN users u ON pk.dicatat_oleh = u.id 
            WHERE pk.siswa_id = $siswa_id
            "
        );

        if($q_kebaikan) {

            while($r = mysqli_fetch_assoc($q_kebaikan)) {

                if (empty($r['guru'])) {
                    $r['guru'] = 'Guru tidak diketahui';
                }

                $riwayat[] = $r;

                $total_keb += $r['poin'];
            }

        }


        // 4. Urutkan riwayat berdasarkan tanggal terbaru

        usort($riwayat, function($a, $b) {

            return strtotime($b['tanggal']) - strtotime($a['tanggal']);

        });


        // 5. Kalkulasi Akhir

        $poin_akhir = $total_pel - $total_keb;

        if ($poin_akhir < 0) {
            $poin_akhir = 0;
        }


        if ($poin_akhir > 1200) {

            $status = 'TINJAUAN KASUS / DIKEMBALIKAN KE ORANG TUA';

        } elseif ($poin_akhir > 1000) {

            $status = 'PERINGATAN SP III (Keras)';

        } elseif ($poin_akhir > 800) {

            $status = 'PERINGATAN SP II (Sedang)';

        } elseif ($poin_akhir > 0) {

            $status = 'PERINGATAN SP I (Ringan)';

        } else {

            $status = 'AMAN (Berkelakuan Baik)';

        }

    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Kedisiplinan - Buku Tatib</title>

    <!-- CSS Tom Select -->

    <link 
        href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" 
        rel="stylesheet"
    >

    <style>

        .ts-control {
            border-radius: 0.75rem;
            padding: 0.625rem 0.75rem;
            border-color: #e5e7eb;
            font-size: 0.875rem;
            background-color: #f9fafb;
            border-width: 1px;
        }

        .ts-control.focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
        }

    </style>

    <script src="https://cdn.tailwindcss.com"></script>

    <link 
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" 
        rel="stylesheet"
    >

    <style>

        body {
            font-family: 'Inter', sans-serif;
        }

        /* CSS KHUSUS UNTUK MODE CETAK (PRINT) */

        @media print {

            @page {
                margin: 1.5cm;
                size: A4;
            }

            body {
                background: white !important;
                font-size: 12pt;
                color: black;
            }

            .no-print {
                display: none !important;
            }

            .print-only {
                display: block !important;
            }

            .print-border {
                border: 1px solid #000 !important;
            }

            .print-table th,
            .print-table td {
                border: 1px solid #000 !important;
                padding: 6px 8px !important;
                color: black !important;
            }

            .print-table th {
                background-color: #f3f4f6 !important;
                -webkit-print-color-adjust: exact;
            }

            main {
                padding: 0 !important;
                margin: 0 !important;
                overflow: visible !important;
            }

            .shadow-sm,
            .rounded-2xl,
            .border-gray-200 {
                box-shadow: none !important;
                border-radius: 0 !important;
                border-color: #000 !important;
            }

        }

    </style>

</head>

<body class="bg-[#f8fafc] min-h-screen flex flex-col">

    <header class="no-print flex min-h-[85px] items-center justify-between px-6 py-4 bg-white border-b border-gray-200 z-10 shrink-0">

        <button 
            id="sidebarBtn" 
            class="md:hidden flex items-center justify-center w-11 h-11 rounded-xl border border-gray-200 text-[#1e3a5f] shrink-0" 
            aria-expanded="false" 
            aria-controls="portalSidebar" 
            aria-label="Buka menu navigasi"
        >

            <svg 
                xmlns="http://www.w3.org/2000/svg" 
                class="h-6 w-6" 
                fill="none" 
                viewBox="0 0 24 24" 
                stroke="currentColor" 
                stroke-width="2"
            >

                <path 
                    stroke-linecap="round" 
                    stroke-linejoin="round" 
                    d="M4 7h16M4 12h16M4 17h16" 
                />

            </svg>

        </button>

        <div class="flex items-center gap-3 md:w-[220px]">

            <img 
                src="assets/logo_skaju.jpeg" 
                alt="Logo SMK Negeri 7 Batam" 
                class="w-10 h-10 object-contain"
            >

            <h1 class="font-bold text-[#1e3a5f] text-lg tracking-tight">
                Buku Tatib
            </h1>

        </div>

        <?php include 'profil_menu.php'; ?>

    </header>


    <div class="flex flex-1 overflow-hidden">

        <div class="no-print">

            <?php include 'sidebar.php'; ?>

        </div>


        <main class="flex-1 p-6 md:p-10 overflow-y-auto bg-white sm:bg-transparent">

            <!-- Area Form Pencarian -->

            <div class="no-print mb-8 bg-white p-6 rounded-2xl shadow-sm border border-gray-200 flex flex-col md:flex-row justify-between items-start md:items-end gap-4">

                <div class="w-full md:w-1/2">

                    <h2 class="text-lg font-bold text-[#1e3a5f] mb-3">
                        Pilih Siswa untuk Laporan
                    </h2>

                    <form method="GET" action="" class="flex gap-3">

                        <div class="flex-1">

                            <select 
                                id="pilih_siswa" 
                                name="siswa_id" 
                                required 
                                class="w-full"
                            >

                                <option value="">
                                    -- Cari Nama / Kelas --
                                </option>

                                <?php while($s = mysqli_fetch_assoc($list_siswa)): ?>

                                    <option 
                                        value="<?= $s['id'] ?>" 
                                        <?= $siswa_id == $s['id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($s['nama_kelas']) ?> - <?= e($s['nama']) ?> (<?= e($s['nis']) ?>)
                                    </option>

                                <?php endwhile; ?>

                            </select>

                        </div>

                        <button 
                            type="submit" 
                            class="bg-[#1e3a8a] text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm hover:bg-blue-900 transition h-[42px] self-start"
                        >
                            Tampilkan
                        </button>

                    </form>

                </div>
                
                <?php if($data_siswa): ?>

                <button 
                    onclick="window.print()" 
                    class="flex items-center gap-2 bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm transition h-[42px]"
                >

                    <svg 
                        class="w-4 h-4" 
                        fill="none" 
                        stroke="currentColor" 
                        viewBox="0 0 24 24"
                    >

                        <path 
                            stroke-linecap="round" 
                            stroke-linejoin="round" 
                            stroke-width="2" 
                            d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4m8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"
                        ></path>

                    </svg>

                    Cetak Laporan

                </button>

                <?php endif; ?>

            </div>


            <!-- AREA DOKUMEN CETAK -->

            <?php if ($data_siswa): ?>

            <div class="bg-white p-0 sm:p-8 rounded-none sm:rounded-2xl sm:shadow-sm sm:border border-gray-200 w-full max-w-4xl mx-auto">

                <div class="flex items-center justify-between border-b-[3px] border-black pb-4 mb-1 border-double">

                    <div class="w-24 shrink-0">

                        <img 
                            src="assets/logo_skaju.jpeg" 
                            alt="Logo SMKN 7 Batam" 
                            class="w-full h-auto object-contain print-only" 
                            style="display: block; max-height: 100px;" 
                            onerror="this.style.display='none'"
                        >

                    </div>

                    <div class="flex-1 text-center px-4">

                        <h2 class="text-lg font-bold uppercase tracking-wider leading-tight">
                            Pemerintah Provinsi Kepulauan Riau
                        </h2>

                        <h2 class="text-lg font-bold uppercase tracking-wider leading-tight">
                            Dinas Pendidikan
                        </h2>

                        <h1 class="text-2xl sm:text-3xl font-black mt-1 tracking-wide">
                            SMK NEGERI 7 BATAM
                        </h1>

                        <p class="text-xs sm:text-sm mt-1">
                            Perum Sekawan Pemko, Kelurahan Belian, Kecamatan Batam Kota - Kota Batam
                        </p>

                        <p class="text-xs sm:text-sm">
                            Telp. (0778) 4805790 | Web: smknegeri7batam.sch.id | Email: smknegeri7batam@gmail.com
                        </p>

                    </div>

                    <div class="w-24 shrink-0"></div>

                </div>

                <div class="border-b border-black mb-6"></div>


                <div class="text-center mb-6">

                    <h3 class="text-lg font-bold underline uppercase">
                        Laporan Rekapitulasi Kedisiplinan Siswa
                    </h3>

                </div>


                <div class="mb-6 flex justify-between text-sm">

                    <table class="text-left">

                        <tr>

                            <td class="font-bold pr-4 py-1">
                                Nama Siswa
                            </td>

                            <td>
                                : <?= e($data_siswa['nama']) ?>
                            </td>

                        </tr>

                        <tr>

                            <td class="font-bold pr-4 py-1">
                                NIS / NISN
                            </td>

                            <td>
                                : <?= e($data_siswa['nis']) ?>
                            </td>

                        </tr>

                        <tr>

                            <td class="font-bold pr-4 py-1">
                                Kelas
                            </td>

                            <td>
                                : <?= e($data_siswa['nama_kelas'] ?? '-') ?>
                            </td>

                        </tr>

                    </table>


                    <table class="text-left">

                        <tr>

                            <td class="font-bold pr-4 py-1">
                                Tanggal Cetak
                            </td>

                            <td>
                                : <?= format_tgl(date('Y-m-d')) ?>
                            </td>

                        </tr>

                        <tr>

                            <td class="font-bold pr-4 py-1">
                                Status Disiplin
                            </td>

                            <td class="font-bold">
                                : <?= $status ?>
                            </td>

                        </tr>

                    </table>

                </div>


                <table class="w-full text-sm text-left print-table mb-8 border-collapse border border-gray-300">

                    <thead class="bg-gray-100">

                        <tr>

                            <th class="border border-gray-300 px-3 py-2 w-24">
                                Tanggal
                            </th>

                            <th class="border border-gray-300 px-3 py-2">
                                Keterangan Kegiatan / Pelanggaran
                            </th>

                            <th class="border border-gray-300 px-3 py-2 text-center w-24">
                                Poin
                            </th>

                            <th class="border border-gray-300 px-3 py-2 w-32">
                                Pencatat
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if(empty($riwayat)): ?>

                            <tr>

                                <td 
                                    colspan="4" 
                                    class="text-center py-6 border border-gray-300 italic"
                                >
                                    Belum ada riwayat kedisiplinan (Siswa bersih).
                                </td>

                            </tr>

                        <?php endif; ?>


                        <?php foreach($riwayat as $r): ?>

                            <tr>

                                <td class="border border-gray-300 px-3 py-2 whitespace-nowrap">

                                    <?= format_tgl($r['tanggal']) ?>

                                </td>

                                <td class="border border-gray-300 px-3 py-2">

                                    <span class="font-semibold">
                                        <?= e($r['kegiatan']) ?>
                                    </span>

                                    <?php if($r['keterangan']): ?>

                                        <br>

                                        <span class="text-xs text-gray-500 italic">
                                            "<?= e($r['keterangan']) ?>"
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td class="border border-gray-300 px-3 py-2 text-center font-bold">

                                    <?php if($r['tipe'] === 'pelanggaran'): ?>

                                        +<?= $r['poin'] ?>

                                    <?php else: ?>

                                        -<?= $r['poin'] ?>

                                    <?php endif; ?>

                                </td>

                                <td class="border border-gray-300 px-3 py-2 text-xs">

                                    <?= e($r['guru']) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                    <tfoot class="bg-gray-50 font-bold">

                        <tr>

                            <td colspan="2" class="border border-gray-300 px-3 py-2 text-right">
                                Total Akumulasi Pelanggaran:
                            </td>

                            <td class="border border-gray-300 px-3 py-2 text-center">
                                +<?= $total_pel ?>
                            </td>

                            <td class="border border-gray-300 px-3 py-2"></td>

                        </tr>

                        <tr>

                            <td colspan="2" class="border border-gray-300 px-3 py-2 text-right">
                                Total Kompensasi Kebaikan:
                            </td>

                            <td class="border border-gray-300 px-3 py-2 text-center">
                                -<?= $total_keb ?>
                            </td>

                            <td class="border border-gray-300 px-3 py-2"></td>

                        </tr>

                        <tr>

                            <td colspan="2" class="border border-gray-300 px-3 py-2 text-right uppercase text-base">
                                TOTAL POIN AKHIR:
                            </td>

                            <td class="border border-gray-300 px-3 py-2 text-center text-lg">
                                <?= $poin_akhir ?>
                            </td>

                            <td class="border border-gray-300 px-3 py-2"></td>

                        </tr>

                    </tfoot>

                </table>


                <div class="mt-12 flex justify-between text-sm">

                    <div class="text-center w-1/3">

                        <p>
                            Mengetahui,
                        </p>

                        <p class="mb-20">
                            Orang Tua / Wali Murid,
                        </p>

                        <p class="font-bold border-b border-black inline-block px-4">
                            (.............................................)
                        </p>

                    </div>


                    <div class="text-center w-1/3">

                        <p>
                            &nbsp;
                        </p>

                        <p class="mb-20">
                            Wali Kelas / Guru BK,
                        </p>

                        <p class="font-bold border-b border-black inline-block px-4">
                            (.............................................)
                        </p>

                    </div>

                </div>

            </div>

            <?php elseif(isset($_GET['siswa_id'])): ?>

                <div class="bg-red-50 text-red-600 p-4 rounded-xl shadow-sm text-center font-bold">
                    Data siswa tidak ditemukan!
                </div>

            <?php endif; ?>

        </main>

    </div>


    <!-- Script Tom Select -->

    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

    <script>

        document.addEventListener("DOMContentLoaded", function() {

            if(document.getElementById('pilih_siswa')) {

                new TomSelect("#pilih_siswa", {
                    create: false,
                    sortField: {
                        field: "text",
                        direction: "asc"
                    }
                });

            }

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

</body>
</html>