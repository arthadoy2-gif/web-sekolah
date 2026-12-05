<?php
// Ambil nama file yang sedang dibuka (misal: dashboard.php)
$page = basename($_SERVER['PHP_SELF']);
require_once __DIR__ . '/semester.php';

// Cek role user untuk kontrol visibilitas menu
$is_siswa = false;
$boleh_pembinaan = false;
if (isset($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $u_res = mysqli_query($conn, "SELECT role FROM users WHERE id = $uid");
    if ($u_res && $u = mysqli_fetch_assoc($u_res)) {
        $is_siswa = ($u['role'] === 'siswa');
        $boleh_pembinaan = $is_siswa;
        if ($u['role'] === 'guru') {
            $q_wali = mysqli_query($conn, "SELECT 1 FROM kelas WHERE wali_kelas_id = $uid LIMIT 1");
            $boleh_pembinaan = $q_wali && mysqli_num_rows($q_wali) > 0;
        }
    }
}

// Fungsi untuk menentukan warna menu aktif
function menuClass($target, $current, $type = 'blue') {
    $base = "flex items-center gap-3 px-4 py-3 rounded-xl transition font-medium text-sm ";
    if ($target === $current) {
        if ($type === 'green') return $base . "bg-[#ECFDF5] text-[#059669] font-semibold";
        return $base . "bg-[#F0F7FF] text-[#0073E6] font-semibold";
    }
    return $base . "text-gray-500 hover:bg-gray-50 hover:text-gray-800";
}
?>
<aside id="portalSidebar" class="w-[250px] bg-white border-r border-gray-200 flex flex-col justify-between overflow-y-auto hidden md:flex shrink-0">
    <nav class="p-4 space-y-1">
        <a href="dashboard.php" class="<?= menuClass('dashboard.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>
            Ringkasan
        </a>

        <a href="buku_tatib.php" class="<?= menuClass('buku_tatib.php', $page) ?>">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
            </svg>
            Daftar Tatib
        </a>

        <!-- SISWA DAN WALI KELAS -->
        <?php if ($boleh_pembinaan): ?>
        <a href="pembinaan.php" class="<?= menuClass('pembinaan.php', $page) ?>">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
            </svg>
            <?= $is_siswa ? 'Pembinaan (SP)' : 'Pantau Pembinaan' ?>
        </a>
        <?php endif; ?>
        
        <!-- HANYA MUNCUL UNTUK STAFF (ADMIN / GURU) -->
        <?php if (isset($is_staff) && $is_staff): ?>
        <a href="catat_poin.php" class="<?= menuClass('catat_poin.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
            Catat Pelanggaran
        </a>

        <a href="catat_kebaikan.php" class="<?= menuClass('catat_kebaikan.php', $page, 'green') ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            Kompensasi Poin
        </a>

        <a href="data_siswa.php" class="<?= menuClass('data_siswa.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
            Data Siswa
        </a>

        <a href="monitoring.php" class="<?= menuClass('monitoring.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
            Monitoring
        </a>

        <a href="laporan.php" class="<?= menuClass('laporan.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
            Laporan
        </a>

        <a href="arsip_semester.php" class="<?= menuClass('arsip_semester.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v1a2 2 0 01-2 2M5 8v11a2 2 0 002 2h10a2 2 0 002-2V8M10 12h4" /></svg>
            Arsip Semester
        </a>
        
        <div class="py-2"><hr class="border-gray-100"></div>
        
        <?php if (isset($user['role']) && $user['role'] === 'admin'): ?>
        <a href="kelola_pelanggaran.php" class="<?= menuClass('kelola_pelanggaran.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
            Kelola Pelanggaran
        </a>

        <a href="kelola_pengguna.php" class="<?= menuClass('kelola_pengguna.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
            Kelola Pengguna
        </a>

        <a href="kelola_kelas.php" class="<?= menuClass('kelola_kelas.php', $page) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
            Kelola Kelas
        </a>
        <?php endif; ?>
        <?php endif; ?>
    </nav>

    <div class="p-6 pt-0 mt-auto">
        <div class="bg-gray-50 p-4 rounded-xl border border-gray-200">
            <?php
            $semester_sidebar = isset($semester) ? $semester : semester_pilihan($conn);
            ?>
            <p class="text-[10px] font-bold text-gray-500 tracking-wider mb-1">SEMESTER DITAMPILKAN</p>
            <p class="text-sm font-semibold text-gray-800"><?= htmlspecialchars($semester_sidebar['label'], ENT_QUOTES, 'UTF-8') ?></p>
            <p class="text-[11px] text-gray-500 mt-0.5"><?= htmlspecialchars(format_rentang_semester($semester_sidebar), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    </div>
</aside>
<div id="sidebarScrim" hidden></div>
<style>
#sidebarBtn:focus-visible { outline: 3px solid #0B4F7C; outline-offset: 2px; }
@media (max-width: 767px) {
  #portalSidebar { position: fixed; top: 0; left: 0; bottom: 0; z-index: 40; display: flex !important; transform: translateX(-105%); transition: transform .25s ease; box-shadow: 0 0 40px rgba(0,0,0,.18); }
  body.sidebar-open #portalSidebar { transform: none; }
  #sidebarScrim { position: fixed; inset: 0; z-index: 30; background: rgba(15,35,55,.45); }
  #sidebarScrim[hidden] { display: none; }
}
@media (prefers-reduced-motion: reduce) { #portalSidebar { transition: none; } }
</style>
<script>
(function () {
  var b = document.getElementById('sidebarBtn');
  var s = document.getElementById('portalSidebar');
  var c = document.getElementById('sidebarScrim');
  if (!b || !s || !c) return;
  function set(open) {
    document.body.classList.toggle('sidebar-open', open);
    b.setAttribute('aria-expanded', open ? 'true' : 'false');
    b.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
    c.hidden = !open;
    if (open) { var f = s.querySelector('a'); if (f) f.focus(); }
  }
  b.addEventListener('click', function () { set(!document.body.classList.contains('sidebar-open')); });
  c.addEventListener('click', function () { set(false); b.focus(); });
  s.addEventListener('click', function (e) { if (e.target.closest('a')) set(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && document.body.classList.contains('sidebar-open')) { set(false); b.focus(); }
  });
})();
</script>
<div id="toastStack" aria-live="polite" aria-atomic="false"></div>
<style>
#toastStack { position: fixed; top: 16px; right: 16px; z-index: 9999; display: flex; flex-direction: column; gap: 10px; width: min(380px, calc(100vw - 32px)); }
.toast { display: flex; align-items: center; gap: 12px; background: #083B61; border-radius: 12px; padding: 12px 12px 12px 14px; box-shadow: 0 16px 40px rgba(8,59,97,.35); color: #fff; animation: toastRise .22s ease; }
.toast-ic { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; background: rgba(255,255,255,.14); }
.toast-ic svg { width: 19px; height: 19px; }
.toast--success .toast-ic { background: #22A772; }
.toast--error .toast-ic { background: #FF8A34; color: #15324A; }
.toast-tx { flex: 1; min-width: 0; }
.toast-tx strong { display: block; font-size: 14px; font-weight: 800; }
.toast-tx span { display: block; font-size: 13px; color: #CDEAF5; line-height: 1.5; }
.toast button { border: 1px solid rgba(255,255,255,.25); background: none; color: #fff; cursor: pointer; font-size: 12px; font-weight: 700; padding: 8px 10px; border-radius: 8px; min-height: 36px; flex-shrink: 0; }
.toast button:focus-visible { outline: 3px solid #FF8A34; outline-offset: 2px; }
.toast.hide { opacity: 0; transition: opacity .2s ease; }
@keyframes toastRise { from { transform: translateY(-12px); opacity: 0; } to { transform: none; opacity: 1; } }
@media (prefers-reduced-motion: reduce) { .toast { animation: none; } }
</style>
<script>
(function () {
  var ICONS = {
    success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>',
    error: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 8v5M12 16.5v.5"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>',
    info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5V8"/></svg>'
  };
  var TITLES = { success: 'Berhasil', error: 'Gagal', info: 'Info' };
  window.showToast = function (msg, type) {
    if (type !== 'success' && type !== 'error') type = 'info';
    var stack = document.getElementById('toastStack');
    if (!stack) return;
    var el = document.createElement('div');
    el.className = 'toast toast--' + type;
    el.setAttribute('role', 'status');
    var ic = document.createElement('span');
    ic.className = 'toast-ic';
    ic.innerHTML = ICONS[type];
    var tx = document.createElement('span');
    tx.className = 'toast-tx';
    var title = document.createElement('strong');
    title.textContent = TITLES[type];
    var txt = document.createElement('span');
    txt.textContent = msg;
    tx.appendChild(title);
    tx.appendChild(txt);
    var x = document.createElement('button');
    x.type = 'button';
    x.setAttribute('aria-label', 'Tutup notifikasi');
    x.textContent = 'Tutup';
    var gone = false;
    function dismiss() {
      if (gone) return;
      gone = true;
      el.classList.add('hide');
      setTimeout(function () { el.remove(); }, 220);
    }
    x.addEventListener('click', dismiss);
    el.appendChild(ic);
    el.appendChild(tx);
    el.appendChild(x);
    stack.appendChild(el);
    setTimeout(dismiss, 5000);
  };
})();
</script>