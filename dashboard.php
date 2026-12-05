<?php
session_start();
require 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id"));

// Variabel untuk mengunci sidebar agar Siswa tidak bisa melihat menu Admin
$is_staff = ($user['role'] !== 'siswa');
$boleh_pembinaan = in_array($user['role'], ['siswa', 'guru'], true);

// ---------------------------------------------------------
// LOGIKA KHUSUS SISWA
// ---------------------------------------------------------
$data_siswa = null;
$total_pel = 0;
$total_keb = 0;
$poin_akhir = 0;
$jml_pelanggaran = 0;
$jml_kebaikan = 0;
$riwayat = [];

if (!$is_staff) {
    // Ambil NISN dari akun user yang sedang login
    $user_nisn = $user['NISN']; 
    
    // Cari data siswa berdasarkan pencocokan NISN tersebut
    $q_siswa = mysqli_query($conn, "SELECT s.*, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON s.kelas_id = k.id WHERE s.nisn = '$user_nisn'");
    $data_siswa = mysqli_fetch_assoc($q_siswa);

    if ($data_siswa) {
        $sid = $data_siswa['id'];
        
        // Ambil total poin pelanggaran (Asumsi kamu punya tabel pencatatan_poin)
        // Note: Jika error karena tabel pencatatan_poin belum ada, ini akan mengembalikan 0
        $q_pel = @mysqli_query($conn, "SELECT SUM(p.poin) as t FROM pencatatan_poin pp JOIN pelanggaran p ON pp.pelanggaran_id = p.id WHERE pp.siswa_id = $sid AND pp.status_pelanggaran = 'diterima'");
        if($q_pel) $total_pel = mysqli_fetch_assoc($q_pel)['t'] ?? 0;

        // Ambil total poin kebaikan (PLH)
        $q_keb = @mysqli_query($conn, "SELECT SUM(kb.poin) as t FROM pencatatan_kebaikan pk JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id WHERE pk.siswa_id = $sid");
        if($q_keb) $total_keb = mysqli_fetch_assoc($q_keb)['t'] ?? 0;

        // Kalkulasi
        $poin_akhir = $total_pel - $total_keb;
        if ($poin_akhir < 0) $poin_akhir = 0; // Poin tak mungkin minus dari 0
        
        // Tentukan Status Peringatan sesuai Buku Tatib SMKN 7 Batam
        if ($poin_akhir > 1200) {
            $band = 'sidang';
            $status_label = 'Sidang kasus';
            $status_kelas = 'bg-red-50 text-red-800';
            $lanjut = 'Poin sudah melewati 1200. Kasus dibawa ke sidang bersama orang tua.';
        } elseif ($poin_akhir > 1000) {
            $band = 'sp3';
            $status_label = 'SP III';
            $status_kelas = 'bg-orange-50 text-orange-800';
            $lanjut = 'Sisa ' . (1201 - $poin_akhir) . ' poin sebelum kasus dibawa ke sidang.';
        } elseif ($poin_akhir > 800) {
            $band = 'sp2';
            $status_label = 'SP II';
            $status_kelas = 'bg-yellow-50 text-yellow-800';
            $lanjut = 'Sisa ' . (1001 - $poin_akhir) . ' poin sebelum naik ke SP III.';
        } elseif ($poin_akhir > 0) {
            $band = 'sp1';
            $status_label = 'SP I';
            $status_kelas = 'bg-blue-50 text-blue-800';
            $lanjut = 'Sisa ' . (801 - $poin_akhir) . ' poin sebelum naik ke SP II.';
        } else {
            $band = 'aman';
            $status_label = 'Aman';
            $status_kelas = 'bg-green-50 text-green-800';
            $lanjut = 'Belum ada poin pelanggaran yang tercatat.';
        }

        $tingkatan = [
            ['kunci' => 'aman',   'nama' => 'Aman',   'rentang' => '0'],
            ['kunci' => 'sp1',    'nama' => 'SP I',   'rentang' => '1-800'],
            ['kunci' => 'sp2',    'nama' => 'SP II',  'rentang' => '801-1000'],
            ['kunci' => 'sp3',    'nama' => 'SP III', 'rentang' => '1001-1200'],
            ['kunci' => 'sidang', 'nama' => 'Sidang', 'rentang' => 'di atas 1200'],
        ];

        // Jumlah catatan, bukan cuma total poin
        $q_jp = @mysqli_query($conn, "SELECT COUNT(*) AS t FROM pencatatan_poin WHERE siswa_id = $sid AND status_pelanggaran = 'diterima'");
        $jml_pelanggaran = $q_jp ? (int)mysqli_fetch_assoc($q_jp)['t'] : 0;
        $q_jk = @mysqli_query($conn, "SELECT COUNT(*) AS t FROM pencatatan_kebaikan WHERE siswa_id = $sid");
        $jml_kebaikan = $q_jk ? (int)mysqli_fetch_assoc($q_jk)['t'] : 0;

        // Riwayat pelanggaran + kompensasi digabung, terbaru dulu
        $q_riwayat = @mysqli_query($conn, "
            SELECT 'pelanggaran' AS jenis, pp.tanggal, pp.keterangan, p.nama_pelanggaran AS judul, p.poin
            FROM pencatatan_poin pp
            JOIN pelanggaran p ON pp.pelanggaran_id = p.id
            WHERE pp.siswa_id = $sid AND pp.status_pelanggaran = 'diterima'
            UNION ALL
            SELECT 'kebaikan', pk.tanggal, pk.keterangan, kb.nama_kegiatan, -kb.poin
            FROM pencatatan_kebaikan pk
            JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id
            WHERE pk.siswa_id = $sid
            ORDER BY tanggal DESC
            LIMIT 8
        ");
        $riwayat = $q_riwayat ? mysqli_fetch_all($q_riwayat, MYSQLI_ASSOC) : [];
    }
} else {
    // ---------------------------------------------------------
    // LOGIKA KHUSUS ADMIN & GURU
    // ---------------------------------------------------------
    $jml_siswa = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as t FROM siswa"))['t'] ?? 0;
    $jml_kelas = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as t FROM kelas"))['t'] ?? 0;
    $jml_user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as t FROM users"))['t'] ?? 0;

    // TAMBAHAN 1: Ambil 5 data pelanggaran terakhir
    $q_terbaru = @mysqli_query($conn, "
        SELECT s.nama as nama_siswa, p.nama_pelanggaran, p.poin 
        FROM pencatatan_poin pp 
        JOIN siswa s ON pp.siswa_id = s.id 
        JOIN pelanggaran p ON pp.pelanggaran_id = p.id 
        WHERE pp.status_pelanggaran = 'diterima'
        ORDER BY pp.id DESC LIMIT 5
    ");

    // TAMBAHAN 2: Ambil 5 siswa dengan poin tertinggi (Poin Pelanggaran - Poin Kebaikan)
    $q_tertinggi = @mysqli_query($conn, "
        SELECT s.nama, k.nama_kelas,
        (SELECT IFNULL(SUM(pel.poin), 0) FROM pencatatan_poin pp JOIN pelanggaran pel ON pp.pelanggaran_id = pel.id WHERE pp.siswa_id = s.id AND pp.status_pelanggaran = 'diterima') -
        (SELECT IFNULL(SUM(keb.poin), 0) FROM pencatatan_kebaikan pk JOIN kategori_kebaikan keb ON pk.kebaikan_id = keb.id WHERE pk.siswa_id = s.id) as poin_akhir
        FROM siswa s
        LEFT JOIN kelas k ON s.kelas_id = k.id
        HAVING poin_akhir > 0
        ORDER BY poin_akhir DESC
        LIMIT 5
    ");
}
// ==========================================
// KUERI REKAP POIN TERBANYAK (LEADERBOARD)
// ==========================================

// 1. Top 5 Siswa dengan poin terbanyak
$q_top_siswa = mysqli_query($conn, "
    SELECT s.nama, k.nama_kelas, SUM(p.poin) as total_poin 
    FROM pencatatan_poin p 
    JOIN siswa s ON p.siswa_id = s.id 
    JOIN kelas k ON s.kelas_id = k.id 
    WHERE p.status_pelanggaran = 'diterima'
    GROUP BY s.id 
    ORDER BY total_poin DESC LIMIT 5
");

// 2. Top 5 Kelas dengan akumulasi poin terbanyak
$q_top_kelas = mysqli_query($conn, "
    SELECT k.nama_kelas, j.nama_jurusan, SUM(p.poin) as total_poin 
    FROM pencatatan_poin p 
    JOIN siswa s ON p.siswa_id = s.id 
    JOIN kelas k ON s.kelas_id = k.id 
    LEFT JOIN jurusan j ON k.jurusan_id = j.id 
    WHERE p.status_pelanggaran = 'diterima'
    GROUP BY k.id 
    ORDER BY total_poin DESC LIMIT 5
");

// 3. Top 5 Jurusan dengan akumulasi poin terbanyak
$q_top_jurusan = mysqli_query($conn, "
    SELECT j.nama_jurusan, SUM(p.poin) as total_poin 
    FROM pencatatan_poin p 
    JOIN siswa s ON p.siswa_id = s.id 
    JOIN kelas k ON s.kelas_id = k.id 
    JOIN jurusan j ON k.jurusan_id = j.id 
    WHERE p.status_pelanggaran = 'diterima'
    GROUP BY j.id 
    ORDER BY total_poin DESC LIMIT 5
");
// ==========================================
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif; }
    </style>
</head>
<body class="bg-[#f7f9fc] min-h-screen flex flex-col">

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
            
            <div class="mb-8">
                <h2 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#102a43] mb-1">Halo, <?= e($user['nama']) ?></h2>
                <?php if (!$is_staff && $data_siswa): ?>
                    <p class="text-sm text-[#52606d]">Kelas <?= e($data_siswa['nama_kelas'] ?? 'belum diatur') ?> · NIS <?= e($data_siswa['nis']) ?></p>
                <?php else: ?>
                    <p class="text-sm text-[#52606d]">Sistem Informasi Tata Tertib SMK Negeri 7 Batam</p>
                <?php endif; ?>
            </div>

            <?php if (!$is_staff): ?>
                <!-- ============================================== -->
                <!-- TAMPILAN DASHBOARD KHUSUS SISWA                -->
                <!-- ============================================== -->
                
                <?php if (!$data_siswa): ?>
                    <!-- Akun belum ditautkan ke data siswa -->
                    <div class="max-w-2xl rounded-xl border border-amber-200 bg-amber-50 p-5">
                        <h3 class="font-semibold text-amber-900">Akun belum tertaut ke data siswa</h3>
                        <p class="mt-1 text-sm text-amber-900">NISN akun ini belum cocok dengan data siswa mana pun, jadi poin kedisiplinan belum bisa ditampilkan. Minta wali kelas atau admin untuk menautkan NISN kamu di halaman Data Siswa.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
                        <!-- Posisi kedisiplinan -->
                        <section class="rounded-xl border border-[#e5e7eb] bg-white p-6 lg:col-span-2 shadow-sm">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-[#102a43]">Status kedisiplinan</p>
                                    <p class="mt-1 text-xs text-[#52606d]">Akumulasi poin pelanggaran dikurangi kompensasi</p>
                                </div>
                            </div>
                            <p class="mt-4 flex items-baseline gap-2">
                                <span class="text-5xl font-extrabold tabular-nums tracking-tight text-[#102a43]"><?= $poin_akhir ?></span>
                                <span class="text-sm text-[#52606d]">poin</span>
                            </p>
                            <p class="mt-1 text-sm text-[#52606d]"><?= $total_pel ?> pelanggaran · <?= $total_keb ?> kompensasi</p>

                            <p class="mt-5 inline-flex items-center rounded-md px-2.5 py-1 <?= $status_kelas ?>">
                                <span class="text-xs font-semibold uppercase tracking-wide"><?= e($status_label) ?></span>
                            </p>
                            <p class="mt-2 text-sm text-[#3e4c59]"><?= e($lanjut) ?></p>

                            <dl class="mt-6 divide-y divide-[#f1f5f9] border-t border-[#f1f5f9]">
                                <?php foreach ($tingkatan as $t): ?>
                                    <?php $aktif = ($t['kunci'] === $band); ?>
                                    <div class="flex items-center justify-between gap-3 py-2 text-sm <?= $aktif ? 'font-semibold text-[#102a43]' : 'text-[#52606d]' ?>"<?= $aktif ? ' aria-current="true"' : '' ?>>
                                        <dt class="flex items-center gap-2">
                                            <?php if ($aktif): ?><span class="h-1.5 w-1.5 rounded-full bg-[#2563eb]"></span><?php endif; ?>
                                            <?= e($t['nama']) ?>
                                        </dt>
                                        <dd class="tabular-nums"><?= e($t['rentang']) ?></dd>
                                    </div>
                                <?php endforeach; ?>
                            </dl>
                        </section>

                        <!-- Catatan terbaru -->
                        <section class="overflow-hidden rounded-xl border border-[#e5e7eb] bg-white lg:col-span-3 shadow-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#f1f5f9] px-6 py-4">
                                <div>
                                    <h3 class="text-sm font-semibold text-[#102a43]">Catatan terbaru</h3>
                                    <p class="text-xs text-[#52606d]"><?= $jml_pelanggaran ?> pelanggaran · <?= $jml_kebaikan ?> kompensasi</p>
                                </div>
                                <?php if ($boleh_pembinaan): ?>
                                    <a href="pembinaan.php" class="text-sm font-medium text-[#2563eb] hover:underline">Lihat semua</a>
                                <?php endif; ?>
                            </div>

                            <?php if (!$riwayat): ?>
                                <div class="px-6 py-10">
                                    <p class="text-sm font-semibold text-[#102a43]">Belum ada catatan pelanggaran maupun kompensasi</p>
                                    <p class="mt-1 text-sm text-[#52606d]">Kalau ada catatan yang menurutmu keliru, hubungi wali kelas.</p>
                                </div>
                            <?php else: ?>
                                <ul class="divide-y divide-[#f1f5f9]">
                                    <?php foreach ($riwayat as $r): $langgar = ($r['jenis'] === 'pelanggaran'); ?>
                                        <li class="flex items-start justify-between gap-4 px-6 py-3">
                                            <div class="min-w-0">
                                                <p class="text-[11px] font-semibold uppercase tracking-wide <?= $langgar ? 'text-rose-700' : 'text-emerald-700' ?>">
                                                    <?= $langgar ? 'Pelanggaran' : 'Kompensasi' ?> · <?= date('d/m/Y', strtotime($r['tanggal'])) ?>
                                                </p>
                                                <p class="mt-0.5 text-sm text-[#102a43]"><?= e($r['judul']) ?></p>
                                                <?php if (trim((string)$r['keterangan']) !== ''): ?>
                                                    <p class="mt-0.5 text-xs text-[#52606d]"><?= e($r['keterangan']) ?></p>
                                                <?php endif; ?>
                                            </div>
                                            <span class="shrink-0 text-sm font-semibold tabular-nums <?= $langgar ? 'text-rose-700' : 'text-emerald-700' ?>"><?= $langgar ? '+' : '' ?><?= (int)$r['poin'] ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </section>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <!-- ============================================== -->
                <!-- TAMPILAN DASHBOARD KHUSUS ADMIN & GURU         -->
                <!-- ============================================== -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                    <div class="bg-white p-6 rounded-xl shadow-sm border border-[#e5e7eb] flex items-center gap-4">
                        <div class="w-11 h-11 rounded-lg bg-[#f0f9ff] text-[#2563eb] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                        </div>
                        <div>
                            <p class="text-sm text-[#52606d]">Total Siswa</p>
                            <p class="text-2xl font-bold tracking-tight text-[#102a43]"><?= $jml_siswa ?></p>
                        </div>
                    </div>

                    <div class="bg-white p-6 rounded-xl shadow-sm border border-[#e5e7eb] flex items-center gap-4">
                        <div class="w-11 h-11 rounded-lg bg-[#f0fdf4] text-[#16a34a] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                        </div>
                        <div>
                            <p class="text-sm text-[#52606d]">Total Kelas</p>
                            <p class="text-2xl font-bold tracking-tight text-[#102a43]"><?= $jml_kelas ?></p>
                        </div>
                    </div>

                    <div class="bg-white p-6 rounded-xl shadow-sm border border-[#e5e7eb] flex items-center gap-4">
                        <div class="w-11 h-11 rounded-lg bg-[#f5f3ff] text-[#7c3aed] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                        </div>
                        <div>
                            <p class="text-sm text-[#52606d]">Akun Pengguna</p>
                            <p class="text-2xl font-bold tracking-tight text-[#102a43]"><?= $jml_user ?></p>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-6 shadow-sm border border-[#e5e7eb]">
                    <h3 class="text-base font-semibold text-[#102a43]">Panduan Sistem</h3>
                    <p class="mt-1 text-sm text-[#52606d]">Gunakan menu navigasi untuk mengelola data tata tertib. Pada layar kecil, buka menu lewat tombol di kiri atas. Pastikan semua data siswa telah dilengkapi dan terhubung dengan akun sebelum melakukan pencatatan pelanggaran atau kebaikan.</p>
                </div>
                <!-- TAMBAHAN: Grid 2 Kolom untuk Data Tabel -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
    
                <!-- Kolom Kiri: Tabel Pelanggaran Terbaru -->
                <div class="bg-white rounded-xl shadow-sm border border-[#e5e7eb] overflow-hidden">
                    <div class="flex justify-between items-center px-6 py-4 border-b border-[#f1f5f9]">
                        <div>
                            <h3 class="text-base font-semibold text-[#102a43]">Pelanggaran Terbaru</h3>
                            <p class="text-xs text-[#52606d]">Catatan terbaru dari sistem</p>
                        </div>
                        <a href="monitoring.php" class="text-sm font-medium text-[#2563eb] hover:underline">Lihat semua</a>
                    </div>
                 <div class="overflow-x-auto">
                     <table class="w-full text-sm text-left">
                        <thead class="text-xs text-[#52606d] uppercase bg-[#f8fafc] border-b border-[#f1f5f9]">
                            <tr>
                                <th class="px-6 py-2.5">Nama Siswa</th>
                                <th class="px-6 py-2.5">Pelanggaran</th>
                                <th class="px-6 py-2.5 text-right">Poin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f1f5f9]">
                            <?php if ($q_terbaru && mysqli_num_rows($q_terbaru) > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($q_terbaru)): ?>
                                    <tr class="hover:bg-[#f8fafc]/70">
                                        <td class="px-6 py-3 font-medium text-[#102a43]"><?= e($row['nama_siswa']) ?></td>
                                        <td class="px-6 py-3 text-[#3e4c59] truncate max-w-[200px]"><?= e($row['nama_pelanggaran']) ?></td>
                                        <td class="px-6 py-3 text-right text-rose-700 font-semibold">+<?= e($row['poin']) ?></td>
                                    </tr>
                                <?php endwhile; ?>
                             <?php else: ?>
                        <tr>
                            <td colspan="3" class="px-6 py-8 text-center text-[#52606d]">Belum ada data pelanggaran</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Kolom Kanan: Siswa Peringkat Poin Tertinggi -->
    <div class="bg-white rounded-xl shadow-sm border border-[#e5e7eb] overflow-hidden">
        <div class="px-6 py-4 border-b border-[#f1f5f9]">
            <h3 class="text-base font-semibold text-[#102a43]">Siswa Poin Tertinggi (Rentan SP)</h3>
            <p class="text-xs text-[#52606d]">Berdasarkan total poin akumulasi</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="text-xs text-[#52606d] uppercase bg-[#f8fafc] border-b border-[#f1f5f9]">
                    <tr>
                        <th class="px-6 py-2.5">Nama Siswa</th>
                        <th class="px-6 py-2.5">Kelas</th>
                        <th class="px-6 py-2.5 text-right">Total Poin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    <?php if ($q_tertinggi && mysqli_num_rows($q_tertinggi) > 0): ?>
                        <?php while($row = mysqli_fetch_assoc($q_tertinggi)): ?>
                        <tr class="hover:bg-[#f8fafc]/70">
                            <td class="px-6 py-3 font-medium text-[#102a43]"><?= e($row['nama']) ?></td>
                            <td class="px-6 py-3 text-[#3e4c59]"><?= e($row['nama_kelas'] ?? '-') ?></td>
                            <td class="px-6 py-3 text-right text-[#1e3a8a] font-semibold"><?= e($row['poin_akhir']) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="px-6 py-8 text-center text-[#52606d]">Belum ada siswa dengan poin</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <!-- REKAPITULASI POIN (SISTEM TAB) -->
            <div class="bg-white rounded-xl shadow-sm border border-[#e5e7eb] mt-6 mb-10 col-span-1 lg:col-span-2 w-full overflow-hidden">
                 
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center px-6 py-4 gap-4 border-b border-[#f1f5f9]">
                    <div>
                        <h3 class="text-base font-semibold text-[#102a43]">Peta Kerawanan Kedisiplinan</h3>
                        <p class="text-sm text-[#52606d]">Rekap akumulasi poin terbanyak berdasarkan kelompok</p>
                    </div>
                     
                    <!-- Tombol Navigasi Tab -->
                    <div class="flex bg-[#f8fafc] p-1 rounded-lg w-full sm:w-auto">
                        <button onclick="switchTab('siswa')" id="tab-siswa" class="flex-1 sm:flex-none px-4 py-1.5 text-sm font-medium rounded-md bg-white text-[#102a43] shadow-sm transition-all">Siswa</button>
                        <button onclick="switchTab('kelas')" id="tab-kelas" class="flex-1 sm:flex-none px-4 py-1.5 text-sm font-medium rounded-md text-[#52606d] hover:text-[#102a43] transition-all">Kelas</button>
                        <button onclick="switchTab('jurusan')" id="tab-jurusan" class="flex-1 sm:flex-none px-4 py-1.5 text-sm font-medium rounded-md text-[#52606d] hover:text-[#102a43] transition-all">Jurusan</button>
                    </div>
                </div>

                <!-- 1. KONTEN TAB: SISWA -->
                <div id="content-siswa" class="overflow-x-auto block">
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs text-[#52606d] uppercase bg-[#f8fafc] border-b border-[#f1f5f9]">
                            <tr>
                                <th class="px-6 py-2.5 w-16">Rank</th>
                                <th class="px-6 py-2.5">Nama Siswa</th>
                                <th class="px-6 py-2.5">Kelas</th>
                                <th class="px-6 py-2.5 text-right">Total Poin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f1f5f9]">
                            <?php $no=1; while($ts = mysqli_fetch_assoc($q_top_siswa)): ?>
                            <tr class="hover:bg-[#f8fafc]/70">
                                <td class="px-6 py-3 text-[#9aa5b1]">#<?= $no++ ?></td>
                                <td class="px-6 py-3 font-medium text-[#102a43]"><?= htmlspecialchars($ts['nama']) ?></td>
                                <td class="px-6 py-3 text-[#3e4c59]"><?= htmlspecialchars($ts['nama_kelas']) ?></td>
                                <td class="px-6 py-3 text-right font-semibold text-rose-700"><?= htmlspecialchars($ts['total_poin'] ?? 0) ?></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if(mysqli_num_rows($q_top_siswa) == 0): ?>
                            <tr><td colspan="4" class="px-6 py-8 text-center text-[#52606d]">Belum ada data poin dicatat</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 2. KONTEN TAB: KELAS -->
                <div id="content-kelas" class="overflow-x-auto hidden">
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs text-[#52606d] uppercase bg-[#f8fafc] border-b border-[#f1f5f9]">
                            <tr>
                                <th class="px-6 py-2.5 w-16">Rank</th>
                                <th class="px-6 py-2.5">Kelas</th>
                                <th class="px-6 py-2.5">Jurusan</th>
                                <th class="px-6 py-2.5 text-right">Akumulasi Poin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f1f5f9]">
                            <?php $no=1; while($tk = mysqli_fetch_assoc($q_top_kelas)): ?>
                            <tr class="hover:bg-[#f8fafc]/70">
                                <td class="px-6 py-3 text-[#9aa5b1]">#<?= $no++ ?></td>
                                <td class="px-6 py-3 font-medium text-[#102a43]"><?= htmlspecialchars($tk['nama_kelas']) ?></td>
                                <td class="px-6 py-3 text-[#3e4c59]"><?= htmlspecialchars($tk['nama_jurusan'] ?? '-') ?></td>
                                <td class="px-6 py-3 text-right font-semibold text-amber-700"><?= htmlspecialchars($tk['total_poin'] ?? 0) ?></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if(mysqli_num_rows($q_top_kelas) == 0): ?>
                            <tr><td colspan="4" class="px-6 py-8 text-center text-[#52606d]">Belum ada data poin dicatat</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 3. KONTEN TAB: JURUSAN -->
                <div id="content-jurusan" class="overflow-x-auto hidden">
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs text-[#52606d] uppercase bg-[#f8fafc] border-b border-[#f1f5f9]">
                            <tr>
                                <th class="px-6 py-2.5 w-16">Rank</th>
                                <th class="px-6 py-2.5">Nama Jurusan</th>
                                <th class="px-6 py-2.5 text-right">Akumulasi Poin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f1f5f9]">
                            <?php $no=1; while($tj = mysqli_fetch_assoc($q_top_jurusan)): ?>
                            <tr class="hover:bg-[#f8fafc]/70">
                                <td class="px-6 py-3 text-[#9aa5b1]">#<?= $no++ ?></td>
                                <td class="px-6 py-3 font-medium text-[#102a43]"><?= htmlspecialchars($tj['nama_jurusan'] ?? '-') ?></td>
                                <td class="px-6 py-3 text-right font-semibold text-amber-700"><?= htmlspecialchars($tj['total_poin'] ?? 0) ?></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if(mysqli_num_rows($q_top_jurusan) == 0): ?>
                            <tr><td colspan="3" class="px-6 py-8 text-center text-[#52606d]">Belum ada data poin dicatat</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>

            <!-- SCRIPT UNTUK PINDAH TAB -->
            <script>
            function switchTab(tabName) {
                document.getElementById('content-siswa').classList.replace('block', 'hidden');
                document.getElementById('content-kelas').classList.replace('block', 'hidden');
                document.getElementById('content-jurusan').classList.replace('block', 'hidden');

                const tabs = ['siswa', 'kelas', 'jurusan'];
                tabs.forEach(t => {
                    const btn = document.getElementById('tab-' + t);
                    btn.classList.remove('bg-white', 'text-[#102a43]', 'shadow-sm');
                    btn.classList.add('text-[#52606d]', 'hover:text-[#102a43]');
                });

                document.getElementById('content-' + tabName).classList.replace('hidden', 'block');

                const activeBtn = document.getElementById('tab-' + tabName);
                activeBtn.classList.remove('text-[#52606d]', 'hover:text-[#102a43]');
                activeBtn.classList.add('bg-white', 'text-[#102a43]', 'shadow-sm');
            }
            </script>

</div>
            <?php endif; ?>

        </main>
    </div>

    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>
</body>
</html>