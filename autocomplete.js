(function () {
    function pasang(input) {
        var id = input.getAttribute('data-autocomplete');
        var sumber = id ? document.getElementById(id) : null;
        if (!sumber) return;

        var nilai = Array.prototype.map.call(sumber.querySelectorAll('option'), function (o) {
            return (o.getAttribute('value') || o.value || o.textContent).trim();
        }).filter(Boolean);

        var bungkus = input.parentElement;
        if (!bungkus) return;
        if (getComputedStyle(bungkus).position === 'static') {
            bungkus.style.position = 'relative';
        }

        var panel = document.createElement('div');
        panel.className = 'autocomplete-list hidden absolute z-30 mt-1 w-full max-h-60 overflow-y-auto rounded-xl border border-gray-200 bg-white p-1 shadow-lg';
        panel.setAttribute('role', 'listbox');
        bungkus.appendChild(panel);

        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');

        var aktif = -1;

        function tutup() {
            panel.classList.add('hidden');
            panel.innerHTML = '';
            aktif = -1;
            input.setAttribute('aria-expanded', 'false');
        }

        function pilih(nilaiBaru) {
            sedangPilih = true;
            input.value = nilaiBaru;
            tutup();
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.focus();
            setTimeout(function () { sedangPilih = false; }, 0);
        }

        function sorot(item) {
            Array.prototype.forEach.call(panel.querySelectorAll('button[data-nilai]'), function (b, i) {
                if (i === aktif) {
                    b.classList.add('bg-[#eff6ff]', 'text-[#1e3a5f]');
                } else {
                    b.classList.remove('bg-[#eff6ff]', 'text-[#1e3a5f]');
                }
            });
            if (item && item.scrollIntoView) item.scrollIntoView({ block: 'nearest' });
        }

        function buka() {
            var q = input.value.trim().toLowerCase();
            var cocok = nilai.filter(function (n) {
                return n.toLowerCase().indexOf(q) !== -1;
            });

            var daftar = [{ label: input.getAttribute('data-semua') || 'Semua', value: '' }];
            cocok.forEach(function (n) {
                daftar.push({ label: n, value: n });
            });

            panel.innerHTML = '';

            daftar.forEach(function (item) {
                var tombol = document.createElement('button');
                tombol.type = 'button';
                tombol.setAttribute('role', 'option');
                tombol.setAttribute('data-nilai', item.value);
                tombol.className = 'flex min-h-[40px] w-full items-center rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-[#eff6ff] hover:text-[#1e3a5f] focus:bg-[#eff6ff] focus:outline-none';
                tombol.textContent = item.label;

                if (item.value !== '' && item.value === input.value.trim()) {
                    tombol.classList.add('bg-[#eff6ff]', 'text-[#1e3a5f]', 'font-semibold');
                }

                tombol.addEventListener('click', function () {
                    pilih(item.value);
                });

                panel.appendChild(tombol);
            });

            panel.classList.remove('hidden');
            input.setAttribute('aria-expanded', 'true');
            aktif = -1;
        }

        input.addEventListener('focus', function () {
            if (sedangPilih) return;
            buka();
        });

        input.addEventListener('input', function () {
            buka();
        });

        input.addEventListener('keydown', function (e) {
            if (panel.classList.contains('hidden')) return;

            var items = panel.querySelectorAll('button[data-nilai]');

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                aktif = Math.min(aktif + 1, items.length - 1);
                sorot(items[aktif]);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                aktif = Math.max(aktif - 1, 0);
                sorot(items[aktif]);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                var pilihan = items[aktif >= 0 ? aktif : 0];
                if (pilihan) pilihan.click();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                tutup();
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        document.addEventListener('click', function (e) {
            if (!e.isTrusted && e.target === document.body) return;

            if (!bungkus.contains(e.target)) {
                var teks = input.value;
                tutup();

                if (input.value === teks) {
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        });
    }

    document.querySelectorAll('[data-autocomplete]').forEach(pasang);
})();
