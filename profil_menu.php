<?php
// Menu profil di header: avatar, nama, peran, plus dropdown Profil & Keluar.
// Dipakai semua halaman ber-header supaya tampilannya seragam.
// Butuh: $user (berisi nama & role).
$profil_nama = $user['nama'] ?? 'Pengguna';
$profil_peran = $user['role'] ?? '';
$profil_nisn = $user['NISN'] ?? ($user['nisn'] ?? '-');
$profil_email = $user['email'] ?? '-';
?>
<style>
    /* Menu profil: tersembunyi lewat visibility supaya isinya tidak bisa di-Tab saat tertutup. */
    .profil-isi {
        position: absolute;
        top: 110%;
        right: 0;
        z-index: 9999;
        min-width: 200px;
        overflow: hidden;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #fff;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, .1), 0 4px 6px -2px rgba(0, 0, 0, .05);
        visibility: hidden;
        opacity: 0;
        transform: translateY(-10px);
        transition: opacity .25s cubic-bezier(.4, 0, .2, 1), transform .25s cubic-bezier(.4, 0, .2, 1), visibility 0s linear .25s;
    }
    .profil-isi.terbuka {
        visibility: visible;
        opacity: 1;
        transform: translateY(0);
        transition-delay: 0s;
    }
    @media (prefers-reduced-motion: reduce) {
        .profil-isi { transition: none; }
    }
</style>
<div class="relative" data-menu-profil>
    <button type="button" data-pemicu-profil aria-haspopup="true" aria-expanded="false" aria-controls="menuProfil"
            aria-label="Buka menu profil <?= e($profil_nama) ?>"
            class="flex items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-left transition-colors hover:bg-black/5 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#083B61] focus-visible:ring-offset-2">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-gray-100 text-lg font-bold text-gray-700" aria-hidden="true"><?= strtoupper(substr($profil_nama, 0, 1)) ?></span>
        <span class="mr-1 hidden text-left sm:block">
            <span class="block text-sm font-bold leading-tight text-[#1e3a5f]"><?= e($profil_nama) ?></span>
            <span class="block text-xs capitalize leading-tight text-gray-600"><?= e($profil_peran) ?></span>
        </span>
        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
    </button>

    <div id="menuProfil" data-isi-profil class="profil-isi">
        <a href="profil_saya.php" class="flex items-center gap-2.5 px-4 py-3 text-sm text-[#1e293b] transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#083B61]">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></svg>
            Profil
        </a>
        <div class="h-px bg-gray-100"></div>
        <a href="logout.php" class="flex items-center gap-2.5 px-4 py-3 text-sm font-semibold text-red-600 transition-colors hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#083B61]">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><path stroke-linecap="round" stroke-linejoin="round" d="m16 17 5-5-5-5" /><path stroke-linecap="round" stroke-linejoin="round" d="M21 12H9" /></svg>
            Keluar
        </a>
    </div>
</div>
<script>
    (function () {
        var pemicu = document.querySelector('[data-pemicu-profil]');
        var isi = document.querySelector('[data-isi-profil]');
        if (!pemicu || !isi) return;

        function terbuka() {
            return isi.classList.contains('terbuka');
        }

        function setBuka(buka, fokusBalik) {
            isi.classList.toggle('terbuka', buka);
            pemicu.setAttribute('aria-expanded', buka ? 'true' : 'false');
            if (!buka && fokusBalik) pemicu.focus();
        }

        pemicu.addEventListener('click', function (e) {
            e.stopPropagation();
            setBuka(!terbuka(), false);
        });

        pemicu.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setBuka(true, false);
                var pertama = isi.querySelector('a');
                if (pertama) pertama.focus();
            }
        });

        document.addEventListener('click', function (e) {
            if (terbuka() && !isi.contains(e.target) && !pemicu.contains(e.target)) setBuka(false, false);
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && terbuka()) setBuka(false, true);
        });

        document.addEventListener('focusin', function (e) {
            if (terbuka() && !isi.contains(e.target) && !pemicu.contains(e.target)) setBuka(false, false);
        });
    })();
</script>

