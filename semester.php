<?php
// Pembagian semester mengikuti kalender sekolah:
// Ganjil = Juli sampai Desember, Genap = Januari sampai Juni.

function semester_info($tanggal) {
    $ts = strtotime($tanggal);
    $tahun = (int)date('Y', $ts);
    $bulan = (int)date('n', $ts);

    if ($bulan >= 7) {
        return [
            'kunci'   => $tahun . '-1',
            'label'   => 'Ganjil ' . $tahun . '/' . ($tahun + 1),
            'mulai'   => $tahun . '-07-01',
            'selesai' => $tahun . '-12-31',
        ];
    }

    return [
        'kunci'   => ($tahun - 1) . '-2',
        'label'   => 'Genap ' . ($tahun - 1) . '/' . $tahun,
        'mulai'   => $tahun . '-01-01',
        'selesai' => $tahun . '-06-30',
    ];
}

function semester_aktif() {
    return semester_info(date('Y-m-d'));
}

// Semester yang punya catatan, terbaru dulu.
function daftar_semester($conn) {
    $hasil = [];
    $q = mysqli_query($conn, "
        SELECT DATE_FORMAT(tanggal, '%Y-%m') AS bulan, COUNT(*) AS jumlah
        FROM (
            SELECT tanggal FROM pencatatan_poin WHERE status_pelanggaran = 'diterima'
            UNION ALL
            SELECT tanggal FROM pencatatan_kebaikan
        ) AS semua
        GROUP BY bulan
    ");
    if (!$q) return $hasil;

    while ($r = mysqli_fetch_assoc($q)) {
        $info = semester_info($r['bulan'] . '-01');
        $kunci = $info['kunci'];
        if (!isset($hasil[$kunci])) {
            $hasil[$kunci] = $info + ['jumlah' => 0];
        }
        $hasil[$kunci]['jumlah'] += (int)$r['jumlah'];
    }

    krsort($hasil);
    return $hasil;
}

// Semester yang sedang dipakai seluruh halaman. Pilihan dari URL mengalahkan sesi.
function semester_pilihan($conn)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $daftar = daftar_semester_lengkap($conn);
    $aktif = semester_aktif();
    $kunci_aktif = $aktif['kunci'];
    $kunci = '';

    if (isset($_GET['semester']) && is_string($_GET['semester']) && isset($daftar[$_GET['semester']])) {
        $kunci = $_GET['semester'];
    } elseif (isset($_SESSION['semester']) && isset($daftar[$_SESSION['semester']])) {
        $tersimpan = $_SESSION['semester'];
        $penanda = isset($_SESSION['semester_aktif_saat_pilih'])
            ? $_SESSION['semester_aktif_saat_pilih']
            : $kunci_aktif;

        // Ikuti semester baru hanya bila pilihan lama memang semester aktif sebelumnya.
        // Pilihan lampau yang sengaja dipilih tetap dipertahankan.
        if ($penanda !== $kunci_aktif && $tersimpan === $penanda) {
            $kunci = $kunci_aktif;
        } else {
            $kunci = $tersimpan;
        }
    } else {
        $kunci = $kunci_aktif;
    }

    $_SESSION['semester'] = $kunci;
    $_SESSION['semester_aktif_saat_pilih'] = $kunci_aktif;

    return $daftar[$kunci];
}

// Daftar semester yang bisa dipilih, termasuk semester berjalan walau belum ada catatan.
function daftar_semester_lengkap($conn)
{
    $daftar = daftar_semester($conn);
    $aktif = semester_aktif();
    if (!isset($daftar[$aktif['kunci']])) {
        $daftar[$aktif['kunci']] = $aktif + ['jumlah' => 0];
    }
    krsort($daftar);
    return $daftar;
}

// Siswa yang tampil pada semester terpilih.
// Semester berjalan memakai seluruh siswa; semester lampau memakai siswa yang punya catatan.
function semester_siswa_ids($conn, $semester)
{
    $aktif = semester_aktif();
    if ($semester['kunci'] === $aktif['kunci']) {
        return null;
    }

    $mulai = $semester['mulai'];
    $selesai = $semester['selesai'];
    $q = mysqli_query($conn, "
        SELECT DISTINCT siswa_id FROM (
            SELECT siswa_id, tanggal FROM pencatatan_poin WHERE status_pelanggaran = 'diterima'
            UNION ALL
            SELECT siswa_id, tanggal FROM pencatatan_kebaikan
        ) AS catatan
        WHERE siswa_id > 0 AND tanggal BETWEEN '$mulai' AND '$selesai'
    ");

    $ids = [];
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $ids[] = (int)$r['siswa_id'];
        }
    }
    return $ids;
}

// Siap dipakai di klausa WHERE, misalnya "s.id IN (1,2,3)".
function semester_siswa_kondisi($conn, $semester, $kolom)
{
    $ids = semester_siswa_ids($conn, $semester);
    if ($ids === null) {
        return '';
    }
    if (!$ids) {
        return '0';
    }
    return $kolom . ' IN (' . implode(',', $ids) . ')';
}

// Tolak perubahan data saat halaman sedang menampilkan semester lampau.
function semester_tolak_ubah($conn, $halaman, $kata = 'Data')
{
    $semester = semester_pilihan($conn);
    if ($semester['kunci'] === semester_aktif()['kunci']) {
        return;
    }

    $ada_ubah = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST')
        || !empty($_POST)
        || isset($_GET['hapus']);
    if (!$ada_ubah) {
        return;
    }

    flash('error', 'Semester ' . $semester['label'] . ' sudah lewat. ' . $kata . ' tidak bisa diubah.');
    header('Location: ' . $halaman);
    exit;
}

function format_rentang_semester($info) {
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
              'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $mulai = strtotime($info['mulai']);
    $selesai = strtotime($info['selesai']);

    return date('j', $mulai) . ' ' . $bulan[(int)date('n', $mulai)] . ' s.d. '
         . date('j', $selesai) . ' ' . $bulan[(int)date('n', $selesai)] . ' ' . date('Y', $selesai);
}
