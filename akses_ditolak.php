<?php
// Tampilan baku untuk halaman yang menolak akses peran.
// Dipanggil dari guard masing-masing halaman, misalnya:
//     $pesanAkses = "Akses ditolak. Halaman ini khusus Administrator.";
//     include 'akses_ditolak.php';
//     exit;
// Variabel opsional: $judulAkses (judul kartu), $pesanAkses (alasan penolakan).
if (!isset($user) || !$user) {
    header("Location: index.php");
    exit;
}
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
if (!isset($is_staff)) {
    $is_staff = ($user['role'] !== 'siswa');
}
$judul_tampilan = $judulAkses ?? 'Akses Ditolak';
$pesan_tampilan = $pesanAkses ?? 'Anda tidak memiliki akses untuk membuka halaman ini.';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul_tampilan) ?> - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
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
            <div class="max-w-xl mx-auto">
                <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-8 text-center">
                    <div class="w-14 h-14 mx-auto bg-red-50 rounded-full flex items-center justify-center mb-4">
                        <svg class="w-7 h-7 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                    </div>
                    <h2 class="text-xl font-bold text-[#1e3a5f] mb-2"><?= e($judul_tampilan) ?></h2>
                    <p class="text-sm text-gray-500 mb-6"><?= e($pesan_tampilan) ?></p>
                    <a href="dashboard.php" class="inline-flex items-center gap-2 bg-[#083B61] hover:bg-[#0a4d7d] text-white px-5 py-2.5 rounded-xl text-sm font-semibold transition">
                        Kembali ke Ringkasan
                    </a>
                </div>
            </div>
        </main>
    </div>
    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>
</body>
</html>
