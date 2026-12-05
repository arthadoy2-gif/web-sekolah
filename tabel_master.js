document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('filterForm');
    var input = document.getElementById('liveCari');
    var tbody = document.getElementById('masterBody');
    var info = document.getElementById('hasilCount');
    var area = document.getElementById('halamanArea');
    var tombol = document.getElementById('tombolFilter');
    var panel = document.getElementById('panelFilter');
    var reset = document.getElementById('cariReset');

    if (!form || !input || !tbody) return;

    var timer = null;
    var urutan = 0;
    var filterFields = Array.prototype.slice.call(form.querySelectorAll('[data-filter]'));

    function setPanel(buka) {
        if (!panel || !tombol) return;
        if (buka) {
            panel.removeAttribute('hidden');
        } else {
            panel.setAttribute('hidden', '');
        }
        tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
        var label = document.getElementById('labelFilter');
        if (label) label.textContent = buka ? 'Tutup Filter' : 'Filter';
    }

    if (tombol && panel) {
        tombol.addEventListener('click', function () {
            var buka = panel.hasAttribute('hidden');
            setPanel(buka);
            if (buka && filterFields.length) filterFields[0].focus();
        });

        if (filterFields.some(function (el) { return el.value.trim() !== ''; })) {
            setPanel(true);
        }
    }

    function kumpulkan() {
        var nilai = { cari: input.value.trim() };
        filterFields.forEach(function (el) {
            nilai[el.name] = el.value.trim();
        });
        return nilai;
    }

    function muatUlang() {
        var nomor = ++urutan;
        var nilai = kumpulkan();
        var params = new URLSearchParams();

        Object.keys(nilai).forEach(function (k) { params.set(k, nilai[k]); });
        params.set('halaman', '1');
        params.set('ajax', '1');

        fetch(location.pathname + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (data) {
                if (!data || nomor !== urutan) return;
                tbody.innerHTML = data.baris;
                if (info) info.textContent = data.info;
                if (area) area.innerHTML = data.halaman;

                var url = new URL(window.location.href);
                Object.keys(nilai).forEach(function (k) { url.searchParams.set(k, nilai[k]); });
                url.searchParams.delete('halaman');
                url.searchParams.delete('ajax');
                history.replaceState(null, '', url);
            })
            .catch(function () {});
    }

    function jadwalkan() {
        clearTimeout(timer);
        timer = setTimeout(muatUlang, 180);
    }

    input.addEventListener('input', jadwalkan);

    filterFields.forEach(function (el) {
        el.addEventListener('input', jadwalkan);
        el.addEventListener('change', muatUlang);
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(timer);
        muatUlang();
    });

    if (reset) {
        reset.addEventListener('click', function () {
            input.value = '';
            filterFields.forEach(function (el) { el.value = ''; });
            clearTimeout(timer);
            muatUlang();
        });
    }
});
