<?php
// Menu aksi mengambang (titik tiga) untuk tabel Data Siswa & Kelola Pengguna.
// Cara pakai: bungkus tombol aksi baris dengan <div class="aksi-holder">, lalu taruh
// tombol pemicu .aksi-trigger di sel yang sama.
?>
<div id="aksiMenu" class="hidden" role="group" aria-label="Pilihan aksi"></div>
<style>
    #aksiMenu {
        position: fixed;
        z-index: 70;
        min-width: 200px;
        max-width: calc(100vw - 16px);
        max-height: calc(100vh - 16px);
        overflow-y: auto;
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        box-shadow: 0 20px 45px rgba(8, 59, 97, .18);
        padding: 8px;
    }
    .aksi-holder { display: none; flex-direction: column; gap: 6px; }
    #aksiMenu > .aksi-holder { display: flex; }
    #aksiMenu .aksi-holder > *,
    #aksiMenu .aksi-holder form > button {
        width: 100%;
        padding: 9px 10px;
        font-size: 12px;
        text-align: center;
        border-radius: 8px;
    }
    #aksiMenu .aksi-holder form { display: block; width: 100%; }
</style>
<script>
(function () {
    var menu = document.getElementById('aksiMenu');
    var holder = null;
    var induk = null;
    var pemicu = null;

    function posisikan(tombol) {
        var r = tombol.getBoundingClientRect();
        var lebar = menu.offsetWidth;
        var tinggi = menu.offsetHeight;
        var kiri = r.right - lebar;
        if (kiri < 8) kiri = 8;
        if (kiri + lebar > window.innerWidth - 8) kiri = window.innerWidth - lebar - 8;
        var atas = r.bottom + 6;
        if (atas + tinggi > window.innerHeight - 8) atas = r.top - tinggi - 6;
        if (atas + tinggi > window.innerHeight - 8) atas = window.innerHeight - tinggi - 8;
        if (atas < 8) atas = 8;
        menu.style.left = kiri + 'px';
        menu.style.top = atas + 'px';
    }

    function tutup(kembalikanFokus) {
        if (!pemicu) return;
        pemicu.setAttribute('aria-expanded', 'false');
        menu.classList.add('hidden');
        if (holder && induk) induk.appendChild(holder);
        var t = pemicu;
        holder = null;
        induk = null;
        pemicu = null;
        if (kembalikanFokus && t) t.focus();
    }

    function buka(tombol) {
        if (pemicu === tombol) { tutup(true); return; }
        tutup(false);
        var isi = tombol.parentElement.querySelector('.aksi-holder');
        if (!isi) return;
        holder = isi;
        induk = isi.parentElement;
        pemicu = tombol;
        menu.appendChild(isi);
        menu.classList.remove('hidden');
        posisikan(tombol);
        tombol.setAttribute('aria-expanded', 'true');
        var pertama = menu.querySelector('button, a');
        if (pertama) pertama.focus({ preventScroll: true });
    }

    document.addEventListener('click', function (e) {
        // data_siswa memakai document.body.click() untuk menutup dropdown autocomplete.
        // Klik sintetis itu tidak boleh menutup menu aksi yang baru dibuka.
        if (!e.isTrusted && e.target === document.body) return;

        var tombol = e.target.closest ? e.target.closest('.aksi-trigger') : null;
        if (tombol) {
            e.preventDefault();
            buka(tombol);
            return;
        }
        if (!pemicu) return;
        if (menu.contains(e.target)) {
            // Biarkan aksi (submit form / buka popup) jalan dulu, baru tutup menunya
            setTimeout(function () { tutup(false); }, 0);
            return;
        }
        tutup(false);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && pemicu) tutup(true);
    });

    window.addEventListener('resize', function () { tutup(false); });
    window.addEventListener('scroll', function () { tutup(false); }, true);
})();
</script>
