<?php
// Helper bersama untuk tabel master: pagination, info hasil, dan filter SQL.
function master_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function master_param($kunci_filter = [])
{
    $cari = trim((string)($_GET['cari'] ?? ''));
    $halaman = max(1, (int)($_GET['halaman'] ?? 1));
    $filter = [];
    foreach ($kunci_filter as $k) {
        $filter[$k] = trim((string)($_GET[$k] ?? ''));
    }
    return [$cari, $filter, $halaman];
}

function master_kondisi($conn, $cari, $kolom_cari, $filter = [], $peta = [])
{
    $bagian = [];

    if ($cari !== '') {
        $esc = mysqli_real_escape_string($conn, $cari);
        $atau = [];
        foreach ($kolom_cari as $kolom) {
            $atau[] = "$kolom LIKE '%$esc%'";
        }
        $bagian[] = '(' . implode(' OR ', $atau) . ')';
    }

    foreach ($filter as $k => $v) {
        if ($v === '' || !isset($peta[$k])) {
            continue;
        }
        $esc = mysqli_real_escape_string($conn, $v);
        $bagian[] = $peta[$k] . " = '$esc'";
    }

    return $bagian ? 'WHERE ' . implode(' AND ', $bagian) : '';
}

function master_info($kata, $total, $offset, $ditampilkan)
{
    if ($total === 0) {
        return 'Tidak ada ' . $kata . ' ditemukan.';
    }
    return 'Menampilkan ' . ($offset + 1) . '–' . ($offset + $ditampilkan) . ' dari ' . $total . ' ' . $kata;
}

function master_halaman($halaman, $total_halaman, $params, $nama_halaman = 'halaman')
{
    if ($total_halaman <= 1) {
        return '';
    }

    $mulai = max(1, $halaman - 2);
    $selesai = min($total_halaman, $mulai + 4);
    $mulai = max(1, $selesai - 4);

    $href = function ($n) use ($params, $nama_halaman) {
        return master_e('?' . http_build_query(array_merge($params, [$nama_halaman => $n])));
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
