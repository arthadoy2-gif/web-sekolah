<?php
// Shell form melayang (modal) + skrip buka/tutup, dipakai bersama oleh
// data_siswa.php, kelola_pengguna.php, kelola_kelas.php, kelola_pelanggaran.php, catat_kebaikan.php.
//
// Pakai:
//   require_once 'modal_form.php';                       // di bagian atas halaman
//   form_modal_start('siswa', 'Tambah Siswa Baru', 'Lengkapi data siswa.');
//       <form method="POST" action=""> ... </form>
//   form_modal_end();
//
// Tombol pembuka: atribut data-form-open="siswa" (nilainya sama dengan kunci modal).
// Tombol penutup: atribut data-form-close. Klik area gelap / tombol Escape juga menutup.
// Fokus keyboard berputar di dalam modal dan kembali ke tombol pembuka saat ditutup.
// Buka lewat skrip: window.bukaForm('siswa'), window.tutupForm('siswa'), window.tutupForm().

function form_modal_start($kunci, $judul, $sub = '') {
    $id = 'formModal_' . $kunci;
    ?>
    <div id="<?= $id ?>" data-form-modal class="hidden fixed inset-0 z-[60] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="<?= $id ?>_judul">
        <div class="absolute inset-0 bg-[#0f2337]/50" data-form-close></div>
        <div class="relative bg-white w-full max-w-lg rounded-2xl shadow-xl max-h-[90vh] flex flex-col">
            <div class="flex items-start justify-between gap-4 px-6 py-4 border-b border-gray-100 shrink-0">
                <div>
                    <h3 id="<?= $id ?>_judul" class="text-lg font-bold text-[#1e3a5f]"><?= htmlspecialchars((string)$judul, ENT_QUOTES, 'UTF-8') ?></h3>
                    <?php if ($sub !== ''): ?>
                        <p class="text-sm text-gray-500 mt-0.5"><?= htmlspecialchars((string)$sub, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                </div>
                <button type="button" data-form-close aria-label="Tutup form" class="w-10 h-10 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-gray-800 text-xl leading-none shrink-0">&times;</button>
            </div>
            <div class="p-6 overflow-y-auto">
    <?php
}

function form_modal_end() {
    ?>
            </div>
        </div>
    </div>
    <?php
    static $skripSudahDitulis = false;
    if ($skripSudahDitulis) {
        return;
    }
    $skripSudahDitulis = true;
    ?>
    <script>
    (function () {
        var pemicuTerakhir = null;

        function fokusable(modal) {
            var daftar = modal.querySelectorAll('a[href], button:not([disabled]), input:not([type=hidden]):not([disabled]):not(.ts-hidden-accessible), select:not([disabled]):not(.ts-hidden-accessible), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
            return Array.prototype.filter.call(daftar, function (el) {
                return el.offsetWidth > 0 || el.offsetHeight > 0 || el.getClientRects().length > 0;
            });
        }
        function tutup(modal) {
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            if (pemicuTerakhir && document.contains(pemicuTerakhir)) {
                pemicuTerakhir.focus({ preventScroll: true });
            }
            pemicuTerakhir = null;
        }
        function buka(kunci) {
            var modal = document.getElementById('formModal_' + kunci);
            if (!modal) return;
            pemicuTerakhir = document.activeElement;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            var bidang = modal.querySelector('input:not([type=hidden]):not([disabled]):not(.ts-hidden-accessible), select:not([disabled]):not(.ts-hidden-accessible), textarea');
            if (bidang) bidang.focus({ preventScroll: true });
        }
        window.bukaForm = buka;
        window.tutupForm = function (kunci) {
            if (kunci) { tutup(document.getElementById('formModal_' + kunci)); return; }
            tutup(document.querySelector('[data-form-modal]:not(.hidden)'));
        };
        document.addEventListener('click', function (ev) {
            var t = ev.target;
            var pemicu = t.closest ? t.closest('[data-form-open]') : null;
            if (pemicu) {
                ev.preventDefault();
                window.bukaForm(pemicu.getAttribute('data-form-open'));
                return;
            }
            var penutup = t.closest ? t.closest('[data-form-close]') : null;
            if (penutup) {
                ev.preventDefault();
                tutup(penutup.closest('[data-form-modal]'));
            }
        });
        document.addEventListener('keydown', function (ev) {
            var terbuka = document.querySelector('[data-form-modal]:not(.hidden)');
            if (!terbuka) return;
            if (ev.key === 'Escape') {
                tutup(terbuka);
                return;
            }
            if (ev.key !== 'Tab') return;
            var daftar = fokusable(terbuka);
            if (!daftar.length) {
                ev.preventDefault();
                return;
            }
            var pertama = daftar[0];
            var terakhir = daftar[daftar.length - 1];
            if (ev.shiftKey && document.activeElement === pertama) {
                ev.preventDefault();
                terakhir.focus();
            } else if (!ev.shiftKey && document.activeElement === terakhir) {
                ev.preventDefault();
                pertama.focus();
            } else if (!terbuka.contains(document.activeElement)) {
                ev.preventDefault();
                pertama.focus();
            }
        });
    })();
    </script>
    <?php
}
