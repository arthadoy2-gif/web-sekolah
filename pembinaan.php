<?php
session_start();
require 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function tanggal_pembinaan_valid($nilai)
{
    $tanggal = DateTime::createFromFormat('Y-m-d', (string)$nilai);
    return $tanggal && $tanggal->format('Y-m-d') === (string)$nilai;
}

function tanggal_pembinaan_pendek($nilai)
{
    return $nilai ? date('d/m/Y', strtotime($nilai)) : '-';
}

function label_siswa_bina($baris)
{
    $label = $baris['nama'];
    if (!empty($baris['nama_kelas'])) {
        $label .= ' · ' . $baris['nama_kelas'];
    }
    if (!empty($baris['nis'])) {
        $label .= ' · NIS ' . $baris['nis'];
    }
    return $label;
}

function url_halaman_bina($halaman, $id_siswa)
{
    $params = [];
    if ($id_siswa > 0) {
        $params['siswa_id'] = $id_siswa;
    }
    $params['halaman'] = max(1, (int)$halaman);
    return 'pembinaan.php?' . http_build_query($params);
}

function badge_status_pembinaan($status)
{
    $peta = [
        'menunggu'           => ['Belum ditetapkan', 'bg-[#EEF3F7] text-[#546E80] border-[#D5E5EE]'],
        'berjalan'           => ['Menunggu progres', 'bg-[#FFF4E5] text-[#9A4A00] border-[#F4D9B8]'],
        'menunggu_konfirmasi'=> ['Menunggu konfirmasi', 'bg-[#E8F2F8] text-[#0B4F7C] border-[#BFD8E6]'],
        'selesai'            => ['Selesai', 'bg-[#E7F6EF] text-[#176B4B] border-[#BFE3D1]'],
        'diterima'           => ['Diterima', 'bg-[#E7F6EF] text-[#176B4B] border-[#BFE3D1]'],
        'ditolak'            => ['Ditolak', 'bg-[#FDECEF] text-[#A32035] border-[#F3C5CD]'],
        'batal'              => ['Dibatalkan', 'bg-[#EEF3F7] text-[#546E80] border-[#D5E5EE]'],
    ];
    $info = $peta[$status] ?? [$status, 'bg-[#EEF3F7] text-[#546E80] border-[#D5E5EE]'];
    return '<span class="inline-flex items-center rounded-md border px-2.5 py-1 text-xs font-bold ' . $info[1] . '">' . e($info[0]) . '</span>';
}

function catat_log_pembinaan($conn, $id, $status, $keterangan, $oleh)
{
    $id = (int)$id;
    $oleh = (int)$oleh;
    $status = mysqli_real_escape_string($conn, $status);
    $keterangan = mysqli_real_escape_string($conn, $keterangan);
    mysqli_query($conn, "
        INSERT INTO pembinaan_log (pencatatan_poin_id, status, keterangan, dicatat_oleh)
        VALUES ($id, '$status', '$keterangan', $oleh)
    ");
}

function jumlah_hari_progres($conn, $id)
{
    $id = (int)$id;
    $q = mysqli_query($conn, "SELECT COUNT(DISTINCT tanggal) AS j FROM pembinaan_progres WHERE pencatatan_poin_id = $id");
    return $q ? (int)mysqli_fetch_assoc($q)['j'] : 0;
}

function pembinaan_untuk_pengguna($conn, $user, $id)
{
    $id = (int)$id;
    $q = mysqli_query($conn, "
        SELECT pp.*, s.nama AS nama_siswa, k.nama_kelas, k.wali_kelas_id,
               kb.nama_kegiatan, kb.poin, pel.nama_pelanggaran
        FROM pencatatan_poin pp
        JOIN siswa s ON pp.siswa_id = s.id
        LEFT JOIN kelas k ON s.kelas_id = k.id
        LEFT JOIN kategori_kebaikan kb ON pp.kebaikan_id = kb.id
        LEFT JOIN pelanggaran pel ON pp.pelanggaran_id = pel.id
        WHERE pp.id = $id LIMIT 1
    ");
    $baris = $q ? mysqli_fetch_assoc($q) : null;
    if (!$baris) return null;
    if ($user['role'] === 'guru' && (int)$baris['wali_kelas_id'] !== (int)$user['id']) return null;
    return $baris;
}

$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, nama, role, status, NISN FROM users WHERE id = $user_id"));

$adalah_wali = false;
if ($user && $user['role'] === 'guru') {
    $q_wali = mysqli_query($conn, "SELECT 1 FROM kelas WHERE wali_kelas_id = $user_id LIMIT 1");
    $adalah_wali = $q_wali && mysqli_num_rows($q_wali) > 0;
}

if (!$user || $user['status'] !== 'aktif' || !in_array($user['role'], ['siswa', 'guru'], true) || ($user['role'] === 'guru' && !$adalah_wali)) {
    $pesanAkses = 'Akses ditolak. Halaman ini hanya untuk siswa dan wali kelas.';
    include 'akses_ditolak.php';
    exit;
}

$pantau_staf = ($user['role'] === 'guru');
$is_staff = $pantau_staf;
$data_siswa = null;
$daftar_siswa = [];

if ($pantau_staf) {
    $id_pilih = isset($_GET['siswa_id']) ? (int)$_GET['siswa_id'] : 0;
    if ($id_pilih > 0) {
        $q_siswa = mysqli_query($conn, "
            SELECT s.id, s.nis, s.nama, s.nisn, k.nama_kelas
            FROM siswa s JOIN kelas k ON s.kelas_id = k.id
            WHERE s.id = $id_pilih AND k.wali_kelas_id = $user_id LIMIT 1
        ");
        $data_siswa = $q_siswa ? mysqli_fetch_assoc($q_siswa) : null;
    }

    $q_daftar = mysqli_query($conn, "
        SELECT s.id, s.nis, s.nisn, s.nama, k.nama_kelas
        FROM siswa s JOIN kelas k ON s.kelas_id = k.id
        WHERE k.wali_kelas_id = $user_id
        ORDER BY k.nama_kelas, s.nama
    ");
    if ($q_daftar) {
        while ($baris = mysqli_fetch_assoc($q_daftar)) {
            $daftar_siswa[] = [
                'id' => (int)$baris['id'],
                'label' => label_siswa_bina($baris),
                'nama' => $baris['nama'],
                'nis' => $baris['nis'] ?? '',
                'nisn' => $baris['nisn'] ?? '',
                'kelas' => $baris['nama_kelas'] ?? '',
            ];
        }
    }
} else {
    $nisn_user = mysqli_real_escape_string($conn, $user['NISN']);
    $q_siswa = mysqli_query($conn, "
        SELECT s.id, s.nis, s.nama, s.nisn, k.nama_kelas
        FROM siswa s LEFT JOIN kelas k ON s.kelas_id = k.id
        WHERE s.nisn = '$nisn_user' LIMIT 1
    ");
    $data_siswa = $q_siswa ? mysqli_fetch_assoc($q_siswa) : null;
}
$id_siswa = $data_siswa ? (int)$data_siswa['id'] : 0;
$where_tugas = $pantau_staf ? 'k.wali_kelas_id = ' . $user_id : 'pp.siswa_id = ' . $id_siswa;
if ($pantau_staf && $id_siswa > 0) {
    $where_tugas .= ' AND pp.siswa_id = ' . $id_siswa;
}
$q_hitung_tugas = mysqli_query($conn, "
    SELECT COUNT(*) AS j
    FROM pencatatan_poin pp
    JOIN siswa s ON pp.siswa_id = s.id
    LEFT JOIN kelas k ON s.kelas_id = k.id
    WHERE pp.status_pembinaan IN ('berjalan','menunggu_konfirmasi','ditolak') AND $where_tugas
");
$total_tugas = $q_hitung_tugas ? (int)mysqli_fetch_assoc($q_hitung_tugas)['j'] : 0;
$per_halaman_tugas = 1;
$total_halaman_tugas = max(1, (int)ceil($total_tugas / $per_halaman_tugas));
$halaman_tugas = isset($_GET['halaman']) && is_scalar($_GET['halaman']) ? (int)$_GET['halaman'] : 1;
$halaman_tugas = max(1, min($halaman_tugas, $total_halaman_tugas));
$offset_tugas = ($halaman_tugas - 1) * $per_halaman_tugas;
$back = '?halaman=' . $halaman_tugas;
if ($pantau_staf && $id_siswa > 0) {
    $back = '?siswa_id=' . $id_siswa . '&halaman=' . $halaman_tugas;
}
$label_pilih = $data_siswa ? label_siswa_bina($data_siswa) : '';
$daftar_siswa_json = json_encode($daftar_siswa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($daftar_siswa_json === false) {
    $daftar_siswa_json = '[]';
}

if (empty($_SESSION['bina_csrf'])) {
    $_SESSION['bina_csrf'] = bin2hex(random_bytes(16));
}
$bina_csrf = $_SESSION['bina_csrf'];

$gagal = function ($pesan) use ($back) {
    flash('error', $pesan);
    header('Location: pembinaan.php' . $back);
    exit;
};
$valid_csrf = function () use ($bina_csrf, $gagal) {
    if (!hash_equals($bina_csrf, (string)($_POST['csrf'] ?? ''))) {
        $gagal('Sesi formulir tidak valid. Silakan muat ulang halaman.');
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_progres'])) {
    $valid_csrf();
    if (!$pantau_staf && $id_siswa <= 0) {
        $gagal('Data siswa tidak ditemukan.');
    }

    $id = (int)($_POST['pencatatan_poin_id'] ?? 0);
    $baris = pembinaan_untuk_pengguna($conn, $user, $id);
    if (!$baris || (!$pantau_staf && (int)$baris['siswa_id'] !== $id_siswa)) {
        $gagal('Pembinaan tidak ditemukan.');
    }
    if (!in_array($baris['status_pembinaan'], ['berjalan', 'ditolak'], true)) {
        $gagal('Progres hanya bisa dikirim saat pembinaan berjalan atau setelah ditolak.');
    }

    $tanggal = (string)($_POST['tanggal_progres'] ?? '');
    $keterangan = mysqli_real_escape_string($conn, trim((string)($_POST['keterangan_progres'] ?? '')));
    if (!tanggal_pembinaan_valid($tanggal)) {
        $gagal('Tanggal progres tidak valid.');
    }
    if ($tanggal < $baris['tanggal_mulai'] || $tanggal > $baris['tanggal_selesai']) {
        $gagal('Tanggal progres harus berada di rentang ' . tanggal_pembinaan_pendek($baris['tanggal_mulai']) . ' sampai ' . tanggal_pembinaan_pendek($baris['tanggal_selesai']) . '.');
    }
    if ($tanggal > date('Y-m-d')) {
        $gagal('Tanggal progres tidak boleh di masa depan.');
    }
    if ($keterangan === '') {
        $gagal('Keterangan progres wajib diisi.');
    }

    $cek_ganda = mysqli_query($conn, "
        SELECT COUNT(*) AS j FROM pembinaan_progres
        WHERE pencatatan_poin_id = $id AND tanggal = '$tanggal'
    ");
    if ((int)mysqli_fetch_assoc($cek_ganda)['j'] > 0) {
        $gagal('Progres untuk tanggal ini sudah dikirim.');
    }

    if (empty($_FILES['foto_progres']['name'])) {
        $gagal('Foto kegiatan wajib diunggah.');
    }
    $ext = strtolower(pathinfo($_FILES['foto_progres']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
        $gagal('Format foto progres harus JPG, PNG, atau PDF.');
    }
    if ($_FILES['foto_progres']['size'] > 3 * 1024 * 1024) {
        $gagal('Ukuran foto progres maksimal 3 MB.');
    }
    if (!is_dir('assets/uploads/pembinaan')) {
        mkdir('assets/uploads/pembinaan', 0777, true);
    }
    $nama_file = 'progres_' . $id . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($_FILES['foto_progres']['tmp_name'], 'assets/uploads/pembinaan/' . $nama_file)) {
        $gagal('Foto progres gagal disimpan.');
    }

    $status_sebelum = $baris['status_pembinaan'];
    mysqli_query($conn, "
        INSERT INTO pembinaan_progres (pencatatan_poin_id, tanggal, keterangan, foto, dicatat_oleh)
        VALUES ($id, '$tanggal', '$keterangan', '$nama_file', $user_id)
    ");

    if ($status_sebelum === 'ditolak') {
        mysqli_query($conn, "
            UPDATE pencatatan_poin
            SET status_pembinaan = 'berjalan', alasan_tolak = NULL, diajukan_at = NULL
            WHERE id = $id AND status_pembinaan = 'ditolak'
        ");
        catat_log_pembinaan($conn, $id, 'berjalan', 'Progres dikirim ulang setelah penolakan.', $user_id);
    }
    catat_log_pembinaan($conn, $id, 'progres', 'Progres tanggal ' . $tanggal . ' dikirim.', $user_id);
    flash('success', 'Progres berhasil dikirim.');
    header('Location: pembinaan.php' . $back);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_pembinaan'])) {
    $valid_csrf();
    $id = (int)($_POST['pencatatan_poin_id'] ?? 0);
    $baris = pembinaan_untuk_pengguna($conn, $user, $id);
    if (!$baris || (!$pantau_staf && (int)$baris['siswa_id'] !== $id_siswa)) {
        $gagal('Pembinaan tidak ditemukan.');
    }
    if (!in_array($baris['status_pembinaan'], ['berjalan', 'ditolak'], true)) {
        $gagal('Pembinaan ini tidak bisa diajukan.');
    }
    $jumlah = jumlah_hari_progres($conn, $id);
    $butuh = (int)$baris['lama_hari'];
    if ($jumlah < $butuh) {
        $gagal('Progres baru ' . $jumlah . ' dari ' . $butuh . ' hari yang dibutuhkan.');
    }

    mysqli_query($conn, "
        UPDATE pencatatan_poin
        SET status_pembinaan = 'menunggu_konfirmasi', diajukan_at = NOW(), alasan_tolak = NULL
        WHERE id = $id AND status_pembinaan IN ('berjalan','ditolak')
    ");
    catat_log_pembinaan($conn, $id, 'menunggu_konfirmasi', 'Progres diajukan untuk konfirmasi wali kelas.', $user_id);
    flash('success', 'Pembinaan diajukan. Menunggu konfirmasi wali kelas.');
    header('Location: pembinaan.php' . $back);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['setujui_pembinaan'])) {
    $valid_csrf();
    if (!$pantau_staf) {
        $gagal('Hanya wali kelas yang dapat menyetujui pembinaan.');
    }
    $id = (int)($_POST['pencatatan_poin_id'] ?? 0);
    $baris = pembinaan_untuk_pengguna($conn, $user, $id);
    if (!$baris || $baris['status_pembinaan'] !== 'menunggu_konfirmasi') {
        $gagal('Pembinaan tidak ditemukan atau sudah diproses.');
    }
    if ((int)$baris['lama_hari'] > 0 && jumlah_hari_progres($conn, $id) < (int)$baris['lama_hari']) {
        $gagal('Progres siswa belum lengkap.');
    }

    $tanggal_selesai = $baris['tanggal_selesai'] ?: date('Y-m-d');
    $update = mysqli_query($conn, "
        UPDATE pencatatan_poin
        SET status_pembinaan = 'diterima',
            tanggal_pembinaan = '$tanggal_selesai',
            dikonfirmasi_oleh = $user_id,
            dikonfirmasi_at = NOW(),
            alasan_tolak = NULL
        WHERE id = $id AND status_pembinaan = 'menunggu_konfirmasi'
    ");
    if (!$update || mysqli_affected_rows($conn) < 1) {
        $gagal('Status pembinaan sudah berubah. Silakan muat ulang.');
    }

    $kebaikan_id = (int)$baris['kebaikan_id'];
    $siswa_id = (int)$baris['siswa_id'];
    $nama_kegiatan = $baris['nama_kegiatan'] ?: '-';
    $keterangan = 'Kompensasi Pembinaan: ' . $nama_kegiatan . ' (' . (int)$baris['lama_hari'] . ' hari)';
    mysqli_query($conn, "
        INSERT INTO pencatatan_kebaikan (siswa_id, kebaikan_id, tanggal, keterangan, dicatat_oleh)
        VALUES ($siswa_id, $kebaikan_id, '$tanggal_selesai', '$keterangan', $user_id)
    ");
    catat_log_pembinaan($conn, $id, 'diterima', 'Pembinaan disetujui. Poin kompensasi dicatat.', $user_id);
    flash('success', 'Pembinaan disetujui. Poin kompensasi sudah masuk ke akun siswa.');
    header('Location: pembinaan.php' . $back);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tolak_pembinaan'])) {
    $valid_csrf();
    if (!$pantau_staf) {
        $gagal('Hanya wali kelas yang dapat menolak pembinaan.');
    }
    $id = (int)($_POST['pencatatan_poin_id'] ?? 0);
    $baris = pembinaan_untuk_pengguna($conn, $user, $id);
    if (!$baris || $baris['status_pembinaan'] !== 'menunggu_konfirmasi') {
        $gagal('Pembinaan tidak ditemukan atau sudah diproses.');
    }
    $alasan = mysqli_real_escape_string($conn, trim((string)($_POST['alasan_tolak'] ?? '')));
    if ($alasan === '') {
        $gagal('Alasan penolakan wajib diisi.');
    }
    mysqli_query($conn, "
        UPDATE pencatatan_poin
        SET status_pembinaan = 'ditolak', alasan_tolak = '$alasan', diajukan_at = NULL
        WHERE id = $id AND status_pembinaan = 'menunggu_konfirmasi'
    ");
    catat_log_pembinaan($conn, $id, 'ditolak', $alasan, $user_id);
    flash('info', 'Pembinaan ditolak. Alasan sudah dikirim ke siswa.');
    header('Location: pembinaan.php' . $back);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['batal_pembinaan'])) {
    $valid_csrf();
    if (!$pantau_staf) {
        $gagal('Hanya wali kelas yang dapat membatalkan pembinaan.');
    }
    $id = (int)($_POST['pencatatan_poin_id'] ?? 0);
    $baris = pembinaan_untuk_pengguna($conn, $user, $id);
    if (!$baris || !in_array($baris['status_pembinaan'], ['menunggu', 'berjalan', 'menunggu_konfirmasi', 'ditolak'], true)) {
        $gagal('Pembinaan tidak ditemukan atau sudah diproses.');
    }
    $alasan = mysqli_real_escape_string($conn, trim((string)($_POST['alasan_batal'] ?? '')));
    if ($alasan === '') {
        $gagal('Alasan pembatalan wajib diisi.');
    }
    mysqli_query($conn, "
        UPDATE pencatatan_poin
        SET status_pembinaan = 'batal', alasan_tolak = '$alasan', diajukan_at = NULL
        WHERE id = $id AND status_pembinaan IN ('menunggu','berjalan','menunggu_konfirmasi','ditolak')
    ");
    if (mysqli_affected_rows($conn) < 1) {
        $gagal('Status pembinaan sudah berubah. Silakan muat ulang.');
    }
    catat_log_pembinaan($conn, $id, 'batal', 'Pembinaan dibatalkan. ' . $alasan, $user_id);
    flash('info', 'Pembinaan dibatalkan. Riwayat dan alasan tetap tersimpan.');
    header('Location: pembinaan.php' . $back);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_pembinaan_mandiri'])) {
    $valid_csrf();
    if (!$pantau_staf) {
        $gagal('Hanya wali kelas yang dapat memberikan pembinaan.');
    }

    $siswa_id_bina = (int)($_POST['siswa_id_pembinaan'] ?? 0);
    $q_siswa_valid = mysqli_query($conn, "
        SELECT s.id, s.nama FROM siswa s
        JOIN kelas k ON s.kelas_id = k.id
        WHERE s.id = $siswa_id_bina AND k.wali_kelas_id = $user_id LIMIT 1
    ");
    if (!$q_siswa_valid || mysqli_num_rows($q_siswa_valid) < 1) {
        $gagal('Siswa binaan tidak ditemukan.');
    }

    $kebaikan_id = (int)($_POST['kebaikan_id_pembinaan'] ?? 0);
    $q_kebaikan_valid = mysqli_query($conn, "SELECT id FROM kategori_kebaikan WHERE id = $kebaikan_id LIMIT 1");
    if ($kebaikan_id <= 0 || !$q_kebaikan_valid || mysqli_num_rows($q_kebaikan_valid) < 1) {
        $gagal('Pilih kegiatan pembinaan terlebih dahulu.');
    }

    $lama_hari = (int)($_POST['lama_hari'] ?? 0);
    $tanggal_mulai = (string)($_POST['tanggal_mulai'] ?? '');
    $tanggal_selesai = (string)($_POST['tanggal_selesai'] ?? '');
    $catatan = mysqli_real_escape_string($conn, trim((string)($_POST['catatan_wali_kelas'] ?? '')));
    $hari_ini = date('Y-m-d');

    if ($lama_hari < 1 || $lama_hari > 30) {
        $gagal('Lama pembinaan harus antara 1 sampai 30 hari.');
    }
    if (!tanggal_pembinaan_valid($tanggal_mulai) || !tanggal_pembinaan_valid($tanggal_selesai)) {
        $gagal('Tanggal mulai dan tanggal selesai tidak valid.');
    }
    if ($tanggal_mulai < $hari_ini || $tanggal_selesai < $tanggal_mulai) {
        $gagal('Tanggal mulai tidak boleh lampau dan tanggal selesai tidak boleh sebelum tanggal mulai.');
    }
    $batas_selesai = date('Y-m-d', strtotime($tanggal_mulai . ' +' . $lama_hari . ' days'));
    if ($tanggal_selesai < $batas_selesai) {
        $gagal('Untuk lama ' . $lama_hari . ' hari, tanggal selesai minimal ' . $batas_selesai . '.');
    }
    if ($catatan === '') {
        $gagal('Instruksi pembinaan wajib diisi.');
    }

    $nama_file = '';
    if (!empty($_FILES['dokumentasi']['name'])) {
        $ext = strtolower(pathinfo($_FILES['dokumentasi']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
            $gagal('Format foto wali kelas harus JPG, PNG, atau PDF.');
        }
        if ($_FILES['dokumentasi']['size'] > 3 * 1024 * 1024) {
            $gagal('Ukuran foto wali kelas maksimal 3 MB.');
        }
        if (!is_dir('assets/uploads/pembinaan')) {
            mkdir('assets/uploads/pembinaan', 0777, true);
        }
        $nama_file = 'doc_' . $siswa_id_bina . '_' . time() . '.' . $ext;
        if (!move_uploaded_file($_FILES['dokumentasi']['tmp_name'], 'assets/uploads/pembinaan/' . $nama_file)) {
            $gagal('Foto wali kelas gagal disimpan.');
        }
    }

    $doc_kolom = $nama_file !== '' ? ', dokumentasi' : '';
    $doc_nilai = $nama_file !== '' ? ", '$nama_file'" : '';
    $q_bina = mysqli_query($conn, "
        INSERT INTO pencatatan_poin
            (siswa_id, pelanggaran_id, kebaikan_id, lama_hari, tanggal_mulai, tanggal_selesai,
             dicatat_oleh, tanggal, poin, keterangan, status_pelanggaran, status_pembinaan,
             catatan_wali_kelas$doc_kolom)
        VALUES
            ($siswa_id_bina, NULL, $kebaikan_id, $lama_hari, '$tanggal_mulai', '$tanggal_selesai',
             $user_id, '$hari_ini', 0, 'Pembinaan wali kelas', 'ditolak', 'berjalan',
             '$catatan'$doc_nilai)
    ");
    if (!$q_bina) {
        $gagal('Gagal membuka pembinaan. Silakan coba lagi.');
    }

    $id_baru = mysqli_insert_id($conn);
    $keterangan_log = 'Pembinaan wali kelas dibuka: ' . $lama_hari . ' hari (' . $tanggal_mulai . ' s.d. ' . $tanggal_selesai . ').';
    catat_log_pembinaan($conn, $id_baru, 'berjalan', $keterangan_log, $user_id);
    flash('success', 'Pembinaan dibuka. Siswa sekarang bisa mengisi progres.');
    header('Location: pembinaan.php' . $back);
    exit;
}

$q_pelanggaran = @mysqli_query($conn, "
    SELECT SUM(p.poin) AS total_langgar
    FROM pencatatan_poin pp
    JOIN pelanggaran p ON pp.pelanggaran_id = p.id
    WHERE pp.siswa_id = $id_siswa
");
$total_pelanggaran = ($q_pelanggaran) ? (mysqli_fetch_assoc($q_pelanggaran)['total_langgar'] ?? 0) : 0;

$daftar_kebaikan = [];
$q_daftar_kebaikan = mysqli_query($conn, "
    SELECT id, nama_kegiatan, poin FROM kategori_kebaikan ORDER BY poin DESC, nama_kegiatan ASC
");
while ($dk = mysqli_fetch_assoc($q_daftar_kebaikan)) {
    $daftar_kebaikan[] = $dk;
}

$q_kebaikan = @mysqli_query($conn, "
    SELECT SUM(kb.poin) AS total_baik
    FROM pencatatan_kebaikan pk
    JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id
    WHERE pk.siswa_id = $id_siswa
");
$total_kebaikan = ($q_kebaikan) ? (mysqli_fetch_assoc($q_kebaikan)['total_baik'] ?? 0) : 0;

$poin_akhir = max(0, $total_pelanggaran - $total_kebaikan);

$status_sp = 'SP I';
$pelaksana = 'Wali Kelas dan BK';
$warna_bg = 'bg-green-50'; $warna_teks = 'text-green-700'; $warna_bar = 'bg-green-500';
$persentase = ($poin_akhir / 1301) * 100;

if ($poin_akhir >= 1301) {
    $status_sp = 'Tinjauan Kasus / Dikembalikan kepada Orangtua';
    $pelaksana = 'Sidang Majelis Guru dan Kepala Sekolah';
    $warna_bg = 'bg-red-100'; $warna_teks = 'text-red-800'; $warna_bar = 'bg-red-700';
} elseif ($poin_akhir >= 1001) {
    $status_sp = 'SP III';
    $pelaksana = 'Wali kelas, BK, Ketua Jurusan dan Kesiswaan';
    $warna_bg = 'bg-red-50'; $warna_teks = 'text-red-600'; $warna_bar = 'bg-red-500';
} elseif ($poin_akhir >= 801) {
    $status_sp = 'SP II';
    $pelaksana = 'Wali kelas, BK dan Ketua Jurusan';
    $warna_bg = 'bg-orange-50'; $warna_teks = 'text-orange-600'; $warna_bar = 'bg-orange-500';
} elseif ($poin_akhir > 0) {
    $status_sp = 'SP I';
    $warna_bg = 'bg-yellow-50'; $warna_teks = 'text-yellow-700'; $warna_bar = 'bg-yellow-500';
} else {
    $status_sp = 'Aman (Berkelakuan Baik)';
    $pelaksana = '-';
}
if ($persentase > 100) $persentase = 100;

$nilai_huruf = 'A (Baik Sekali)';
$warna_nilai = 'text-green-600 bg-green-50 border-green-200';
$peringatan_rapor = '';

if ($poin_akhir > 700) {
    $nilai_huruf = 'E (Kurang Sekali)';
    $warna_nilai = 'text-red-700 bg-red-50 border-red-300';
    $peringatan_rapor = 'Siswa dengan predikat ini dapat direkomendasikan TIDAK NAIK KELAS / tidak boleh ikut ujian semester.';
} elseif ($poin_akhir >= 501) {
    $nilai_huruf = 'D (Kurang)';
    $warna_nilai = 'text-orange-600 bg-orange-50 border-orange-200';
} elseif ($poin_akhir >= 101) {
    $nilai_huruf = 'C (Cukup)';
    $warna_nilai = 'text-amber-700 bg-amber-50 border-amber-200';
} elseif ($poin_akhir >= 1) {
    $nilai_huruf = 'B (Baik)';
    $warna_nilai = 'text-blue-600 bg-blue-50 border-blue-200';
}

$tugas_list = [];
$q_tugas = mysqli_query($conn, "
    SELECT pp.*, s.nama AS nama_siswa, k.nama_kelas, kb.nama_kegiatan, kb.poin,
           pel.nama_pelanggaran,
           (SELECT COUNT(DISTINCT pr.tanggal) FROM pembinaan_progres pr WHERE pr.pencatatan_poin_id = pp.id) AS jumlah_hari
    FROM pencatatan_poin pp
    JOIN siswa s ON pp.siswa_id = s.id
    LEFT JOIN kelas k ON s.kelas_id = k.id
    LEFT JOIN kategori_kebaikan kb ON pp.kebaikan_id = kb.id
    LEFT JOIN pelanggaran pel ON pp.pelanggaran_id = pel.id
    WHERE pp.status_pembinaan IN ('berjalan','menunggu_konfirmasi','ditolak') AND $where_tugas
    ORDER BY FIELD(pp.status_pembinaan, 'menunggu_konfirmasi', 'ditolak', 'berjalan'), pp.tanggal_selesai ASC
    LIMIT $per_halaman_tugas OFFSET $offset_tugas
");
while ($q_tugas && ($baris = mysqli_fetch_assoc($q_tugas))) {
    $tugas_list[] = $baris;
}

$progres_group = [];
if ($tugas_list) {
    $ids = implode(',', array_map('intval', array_column($tugas_list, 'id')));
    $q_progres = mysqli_query($conn, "
        SELECT pr.*, u.nama AS nama_pencatat
        FROM pembinaan_progres pr
        LEFT JOIN users u ON pr.dicatat_oleh = u.id
        WHERE pr.pencatatan_poin_id IN ($ids)
        ORDER BY pr.tanggal ASC, pr.id ASC
    ");
    while ($q_progres && ($pr = mysqli_fetch_assoc($q_progres))) {
        $progres_group[$pr['pencatatan_poin_id']][] = $pr;
    }
}

$log_group = [];
if ($tugas_list) {
    $ids = implode(',', array_map('intval', array_column($tugas_list, 'id')));
    $q_log = mysqli_query($conn, "
        SELECT id, pencatatan_poin_id, status, keterangan, created_at
        FROM pembinaan_log
        WHERE pencatatan_poin_id IN ($ids)
        ORDER BY created_at ASC, id ASC
    ");
    while ($q_log && ($lg = mysqli_fetch_assoc($q_log))) {
        $log_group[$lg['pencatatan_poin_id']][] = $lg;
    }
}

$where_riwayat = $pantau_staf ? 'k.wali_kelas_id = ' . $user_id : 'pp.siswa_id = ' . $id_siswa;
if ($pantau_staf && $id_siswa > 0) {
    $where_riwayat .= ' AND pp.siswa_id = ' . $id_siswa;
}
$q_riwayat = mysqli_query($conn, "
    SELECT pp.*, s.nama AS nama_siswa, k.nama_kelas, kb.nama_kegiatan, kb.poin,
           u.nama AS nama_peninjau,
           (SELECT COUNT(DISTINCT pr.tanggal) FROM pembinaan_progres pr WHERE pr.pencatatan_poin_id = pp.id) AS jumlah_hari
    FROM pencatatan_poin pp
    JOIN siswa s ON pp.siswa_id = s.id
    LEFT JOIN kelas k ON s.kelas_id = k.id
    LEFT JOIN kategori_kebaikan kb ON pp.kebaikan_id = kb.id
    LEFT JOIN users u ON pp.dikonfirmasi_oleh = u.id
    WHERE pp.status_pembinaan IN ('selesai','diterima','ditolak','batal') AND $where_riwayat
    ORDER BY COALESCE(pp.dikonfirmasi_at, pp.tanggal_pembinaan, pp.tanggal_selesai, pp.tanggal) DESC
    LIMIT 5
");
$riwayat_rows = [];
while ($q_riwayat && ($rb = mysqli_fetch_assoc($q_riwayat))) {
    $riwayat_rows[] = $rb;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembinaan - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <style>
        body { font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif; }
        #fotoPembinaanDialog::backdrop { background: rgba(9, 24, 36, 0.64); }
        #fotoPembinaanDialog {
            background: rgba(255, 255, 255, 0.10);
            -webkit-backdrop-filter: blur(16px);
            backdrop-filter: blur(16px);
            color: #fff;
        }
        #beriPembinaanDialog::backdrop { background: rgba(9, 24, 36, 0.64); }
        #beriPembinaanDialog { background: #fff; color: #15324A; }
        #beriPembinaanDialog .ts-control,
        #beriPembinaanDialog .ts-dropdown { max-width: 100%; }
        #beriPembinaanDialog .ts-control {
            min-height: 44px;
            padding: 10px 12px;
            align-items: center;
            border: 1px solid #D5E5EE;
            border-radius: 8px;
            background: #fff;
            color: #15324A;
            font-size: 14px;
            line-height: 20px;
        }
        #beriPembinaanDialog .ts-control:focus-within { outline: 2px solid #0B4F7C; outline-offset: 2px; }
        #beriPembinaanDialog .ts-control .item,
        #beriPembinaanDialog .ts-control input { color: #15324A; font-size: 14px; }
        #beriPembinaanDialog .ts-control.sedang-mengetik .item[data-value=""] { display: none; }
        #beriPembinaanDialog select { max-width: 100%; }
        #beriPembinaanDialog select.ts-hidden-accessible {
            width: 1px !important;
            height: 1px !important;
            min-height: 0 !important;
            padding: 0 !important;
            margin: -1px !important;
            border: 0 !important;
        }
        .ts-dropdown { max-width: min(92vw, 38rem); }
        .ts-dropdown .option { white-space: normal; overflow-wrap: anywhere; padding: 10px 12px; color: #15324A; font-size: 14px; }
        .ts-dropdown .option.active { background: #E8F2F8; color: #0B4F7C; }
    </style>
</head>
<body class="bg-[#f7f9fc] min-h-screen flex flex-col">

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

    <div class="flex flex-1 overflow-hidden">
        <?php include 'sidebar.php'; ?>

        <main class="flex-1 p-6 md:p-10 overflow-y-auto">
            <div class="mb-8">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                    <div>
                        <h2 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#102a43] mb-1">Papan Pembinaan</h2>
                        <p class="text-sm text-[#52606d]">Evaluasi poin kedisiplinan dan tindak lanjut pembinaan dari wali kelas.</p>
                    </div>
                    <div class="hidden md:block text-right shrink-0">
                        <p class="text-xs uppercase tracking-wide text-[#52606d]"><?= $pantau_staf ? 'Wali Kelas' : 'Siswa' ?></p>
                        <p class="mt-0.5 font-semibold text-[#102a43]"><?= e($pantau_staf ? $user['nama'] : ($data_siswa['nama'] ?? $user['nama'])) ?></p>
                        <?php if (!$pantau_staf && $data_siswa && !empty($data_siswa['nama_kelas'])): ?>
                            <p class="text-xs text-[#52606d] mt-0.5"><?= e($data_siswa['nama_kelas']) ?> · NIS <?= e($data_siswa['nis']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($pantau_staf): ?>
                <div class="mt-5 rounded-xl border border-[#DDECF2] bg-white p-4 shadow-sm">
                    <label for="cariSiswaBina" class="block text-xs font-semibold uppercase tracking-wide text-[#546E80] mb-1.5">Cari siswa</label>
                    <div class="relative" id="bungkusCariSiswa">
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#546E80]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                            <input id="cariSiswaBina" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="daftarSiswaBina" aria-label="Cari siswa yang dipantau" data-pilih="<?= (int)$id_siswa ?>" value="<?= e($label_pilih) ?>" placeholder="Ketik nama atau NIS siswa..." autocomplete="off" spellcheck="false" class="w-full min-h-[44px] rounded-lg border border-[#DDECF2] bg-[#F6FBFD] py-2.5 pl-10 pr-11 text-sm text-[#15324A] placeholder:text-[#546E80] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                            <button type="button" id="hapusSiswaBina" aria-label="Hapus pilihan siswa" class="absolute right-1 top-1/2 inline-flex min-h-[44px] w-9 -translate-y-1/2 items-center justify-center rounded-lg text-xl leading-none text-[#546E80] hover:bg-[#E8F2F8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C] <?= $label_pilih === '' ? 'hidden' : '' ?>">&times;</button>
                        </div>
                        <div id="daftarSiswaBina" role="listbox" aria-label="Saran siswa" class="hidden absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-[#DDECF2] bg-white p-1 shadow-lg"></div>
                    </div>
                    <script type="application/json" id="dataSiswaBina"><?= $daftar_siswa_json ?></script>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($pantau_staf && !$data_siswa && $id_siswa > 0): ?>
            <div class="bg-white border border-[#e5e7eb] rounded-xl p-10 text-center mb-8 shadow-sm">
                <p class="font-semibold text-[#102a43]">Siswa tidak ditemukan di kelas Anda</p>
            </div>
            <?php endif; ?>

            <section class="mb-8" aria-labelledby="judulPembinaan">
                <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
                    <div class="min-w-0">
                        <h3 id="judulPembinaan" class="text-lg md:text-xl font-bold text-[#15324A]">
                            <?= $pantau_staf ? 'Progres Pembinaan Siswa' : 'Pembinaan dari Wali Kelas' ?>
                        </h3>
                        <p class="text-sm text-[#546E80] mt-1">
                            <?= $pantau_staf ? 'Periksa progres.' : 'Isi progres harian.' ?>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <?php if ($pantau_staf): ?>
                            <button type="button" id="tombolBeriPembinaan" class="inline-flex min-h-[44px] items-center rounded-lg bg-[#0B4F7C] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#093D61] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">Beri pembinaan</button>
                        <?php endif; ?>
                        <?php if ($tugas_list): ?>
                            <p class="text-xs font-bold text-[#0B4F7C] bg-[#E8F2F8] border border-[#BFD8E6] rounded-md px-3 py-2">
                                <?= $total_tugas ?> aktif · <?= $halaman_tugas ?>/<?= $total_halaman_tugas ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!$tugas_list): ?>
                    <div class="bg-white border border-[#DDECF2] rounded-xl px-6 py-10 text-center">
                        <p class="font-semibold text-[#15324A]">Belum ada pembinaan aktif</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-5">
                        <?php foreach ($tugas_list as $tugas): ?>
                            <?php
                                $id_tugas = (int)$tugas['id'];
                                $jumlah = (int)$tugas['jumlah_hari'];
                                $butuh = (int)$tugas['lama_hari'];
                                $persen_tugas = $butuh > 0 ? min(100, (int)round($jumlah / $butuh * 100)) : 0;
                                $boleh_progres = in_array($tugas['status_pembinaan'], ['berjalan', 'ditolak'], true);
                                $boleh_ajukan = $boleh_progres && $jumlah >= $butuh;
                            ?>
                            <article class="bg-white border border-[#DDECF2] rounded-xl overflow-hidden">
                                <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-4 sm:px-6 border-b border-[#EEF3F7]">
                                    <div class="min-w-0">
                                        <?php if ($pantau_staf): ?>
                                            <p class="text-xs font-semibold text-[#546E80]"><?= e($tugas['nama_siswa']) ?> · <?= e($tugas['nama_kelas'] ?? '-') ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($tugas['nama_kegiatan'])): ?>
                                            <h4 class="text-base md:text-lg font-bold text-[#15324A] mt-0.5"><?= e($tugas['nama_kegiatan']) ?></h4>
                                        <?php endif; ?>
                                        <p class="text-xs text-[#546E80] mt-2">
                                            <?= tanggal_pembinaan_pendek($tugas['tanggal_mulai']) ?> s.d. <?= tanggal_pembinaan_pendek($tugas['tanggal_selesai']) ?>
                                            · -<?= (int)$tugas['poin'] ?> poin
                                        </p>
                                    </div>
                                    <div class="shrink-0"><?= badge_status_pembinaan($tugas['status_pembinaan']) ?></div>
                                </div>

                                <div class="p-5 sm:p-6 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_19rem] gap-6">
                                    <div class="min-w-0 space-y-5">
                                        <div class="rounded-lg bg-[#F6FBFD] border border-[#DDECF2] px-4 py-3">
                                            <p class="text-xs font-bold text-[#0B4F7C]">Instruksi</p>
                                            <p class="text-sm text-[#15324A] mt-1.5 leading-relaxed"><?= e($tugas['catatan_wali_kelas'] ?? '-') ?></p>
                                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                                                <?php if (!empty($tugas['dokumentasi'])): ?>
                                                    <button type="button" class="buka-foto min-h-[44px] inline-flex items-center text-xs font-bold text-[#0B4F7C] underline underline-offset-4 rounded focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]" data-src="assets/uploads/pembinaan/<?= e($tugas['dokumentasi']) ?>" data-judul="Foto wali kelas" data-keterangan="Wali kelas">Lihat foto</button>
                                                <?php endif; ?>
                                                <?php if (!empty($tugas['nama_pelanggaran'])): ?>
                                                    <p class="text-xs text-[#546E80]">Kasus: <?= e($tugas['nama_pelanggaran']) ?></p>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if ($tugas['status_pembinaan'] === 'ditolak' && !empty($tugas['alasan_tolak'])): ?>
                                            <div class="rounded-lg bg-[#FDECEF] border border-[#F3C5CD] px-4 py-3">
                                                <p class="text-xs font-bold text-[#A32035]">Ditolak</p>
                                                <p class="text-sm text-[#15324A] mt-1.5"><?= e($tugas['alasan_tolak']) ?></p>
                                            </div>
                                        <?php endif; ?>

                                        <div>
                                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                                <h5 class="text-sm font-bold text-[#15324A]">Progres</h5>
                                                <p class="text-xs font-semibold text-[#546E80]"><?= $jumlah ?>/<?= $butuh ?></p>
                                            </div>
                                            <?php if (empty($progres_group[$id_tugas])): ?>
                                                <p class="text-sm text-[#546E80] mt-3 rounded-lg border border-dashed border-[#D5E5EE] px-4 py-4">Belum ada progres.</p>
                                            <?php else: ?>
                                                <ul class="mt-3 space-y-2.5">
                                                    <?php foreach ($progres_group[$id_tugas] as $progres): ?>
                                                        <li class="rounded-lg border border-[#EEF3F7] p-3.5 sm:p-4">
                                                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                                                <div class="min-w-0 flex items-start gap-3">
                                                                    <span class="shrink-0 rounded-md bg-[#E8F2F8] px-2.5 py-1 text-xs font-bold text-[#0B4F7C]"><?= tanggal_pembinaan_pendek($progres['tanggal']) ?></span>
                                                                    <div class="min-w-0">
                                                                        <p class="text-sm text-[#15324A] break-words"><?= e($progres['keterangan']) ?></p>
                                                                        <p class="text-xs text-[#546E80] mt-1"><?= e($progres['nama_pencatat'] ?? 'Siswa') ?></p>
                                                                    </div>
                                                                </div>
                                                                <button type="button" class="buka-foto inline-flex min-h-[44px] shrink-0 items-center rounded-lg border border-[#D5E5EE] px-3 py-2 text-xs font-bold text-[#0B4F7C] hover:bg-[#F6FBFD] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]" data-src="assets/uploads/pembinaan/<?= e($progres['foto']) ?>" data-judul="Foto progres" data-keterangan="<?= e('Progres tanggal ' . tanggal_pembinaan_pendek($progres['tanggal']) . (!empty($progres['nama_pencatat']) ? ' · oleh ' . $progres['nama_pencatat'] : '')) ?>">Lihat foto</button>
                                                            </div>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>

                                        <?php if (!empty($log_group[$id_tugas])): ?>
                                            <details class="border-t border-[#EEF3F7] pt-3">
                                                <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-xs font-bold text-[#0B4F7C] rounded focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Riwayat</summary>
                                                <ul class="mt-3 space-y-2 text-xs text-[#546E80]">
                                                    <?php foreach ($log_group[$id_tugas] as $log): ?>
                                                        <li><span class="font-bold text-[#15324A]"><?= e($log['status']) ?></span> · <?= e($log['keterangan'] ?? '-') ?> · <?= date('d/m/Y H:i', strtotime($log['created_at'])) ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </details>
                                        <?php endif; ?>

                                        <?php if (!$pantau_staf && $boleh_progres): ?>
                                            <form method="POST" enctype="multipart/form-data" class="border-t border-[#EEF3F7] pt-5">
                                                <input type="hidden" name="csrf" value="<?= e($bina_csrf) ?>">
                                                <input type="hidden" name="pencatatan_poin_id" value="<?= $id_tugas ?>">
                                                <h5 class="text-sm font-bold text-[#15324A]">Progres baru</h5>
                                                <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                    <div class="min-w-0">
                                                        <label for="tglProgres<?= $id_tugas ?>" class="block text-xs font-semibold text-[#546E80] mb-1.5">Tanggal</label>
                                                        <input type="date" id="tglProgres<?= $id_tugas ?>" name="tanggal_progres" min="<?= e($tugas['tanggal_mulai']) ?>" max="<?= e($tugas['tanggal_selesai']) ?>" required class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                                                    </div>
                                                    <div class="min-w-0">
                                                        <label for="ketProgres<?= $id_tugas ?>" class="block text-xs font-semibold text-[#546E80] mb-1.5">Keterangan</label>
                                                        <input type="text" id="ketProgres<?= $id_tugas ?>" name="keterangan_progres" required maxlength="255" placeholder="Contoh: membersihkan musala" class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                                                    </div>
                                                </div>
                                                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                                                    <div class="min-w-0 flex-1">
                                                        <label for="fotoProgres<?= $id_tugas ?>" class="block text-xs font-semibold text-[#546E80] mb-1.5">Foto</label>
                                                        <input type="file" id="fotoProgres<?= $id_tugas ?>" name="foto_progres" accept=".jpg,.jpeg,.png,.pdf" required class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2 text-sm text-[#546E80] file:mr-3 file:min-h-[36px] file:rounded-md file:border-0 file:bg-[#E8F2F8] file:px-3 file:text-xs file:font-bold file:text-[#0B4F7C] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                                                    </div>
                                                    <button type="submit" name="simpan_progres" class="min-h-[44px] shrink-0 rounded-lg bg-[#0B4F7C] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#093D61] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Kirim progres</button>
                                                </div>
                                            </form>
                                        <?php endif; ?>
                                    </div>

                                    <aside class="min-w-0 space-y-4">
                                        <div class="rounded-lg border border-[#DDECF2] p-4">
                                            <p class="text-xs font-bold text-[#546E80]">Ringkasan</p>
                                            <dl class="mt-3 space-y-2 text-sm">
                                                <div class="flex items-baseline justify-between gap-3">
                                                    <dt class="text-[#546E80]">Target</dt>
                                                    <dd class="font-bold text-[#15324A]"><?= $butuh ?> hari</dd>
                                                </div>
                                                <div class="flex items-baseline justify-between gap-3">
                                                    <dt class="text-[#546E80]">Terkirim</dt>
                                                    <dd class="font-bold text-[#15324A]"><?= $jumlah ?> hari</dd>
                                                </div>
                                            </dl>
                                            <div class="mt-4 h-2 w-full rounded-full bg-[#EEF3F7]" role="img" aria-label="<?= $jumlah ?> dari <?= $butuh ?> hari progres terkirim">
                                                <div class="h-2 rounded-full bg-[#0B4F7C]" style="width: <?= $persen_tugas ?>%"></div>
                                            </div>
                                            <p class="text-xs text-[#546E80] mt-2"><?= $persen_tugas ?>%</p>
                                        </div>

                                        <div class="rounded-lg bg-[#F6FBFD] border border-[#DDECF2] p-4">
                                            <p class="text-xs font-bold text-[#546E80]">Tindakan</p>
                                            <div class="mt-3 space-y-3">
                                                <?php if (!$pantau_staf): ?>
                                                    <?php if ($boleh_ajukan): ?>
                                                        <form method="POST">
                                                            <input type="hidden" name="csrf" value="<?= e($bina_csrf) ?>">
                                                            <input type="hidden" name="pencatatan_poin_id" value="<?= $id_tugas ?>">
                                                            <button type="submit" name="ajukan_pembinaan" class="w-full min-h-[44px] rounded-lg bg-[#0B4F7C] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#093D61] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Ajukan konfirmasi</button>
                                                        </form>
                                                        <p class="text-sm text-[#15324A]">Menunggu tinjauan.</p>
                                                    <?php elseif ($boleh_progres): ?>
                                                        <p class="text-sm text-[#15324A]"><?= max(0, $butuh - $jumlah) ?> lagi.</p>
                                                    <?php elseif ($tugas['status_pembinaan'] === 'menunggu_konfirmasi'): ?>
                                                        <p class="text-sm text-[#15324A]">Menunggu konfirmasi.</p>
                                                    <?php else: ?>
                                                        <p class="text-sm text-[#15324A]">Selesai.</p>
                                                    <?php endif; ?>
                                                <?php elseif ($tugas['status_pembinaan'] === 'menunggu_konfirmasi'): ?>
                                                    <div class="space-y-3">
                                                        <form method="POST">
                                                            <input type="hidden" name="csrf" value="<?= e($bina_csrf) ?>">
                                                            <input type="hidden" name="pencatatan_poin_id" value="<?= $id_tugas ?>">
                                                            <button type="submit" name="setujui_pembinaan" class="w-full min-h-[44px] rounded-lg bg-[#176B4B] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#12573D] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Setujui</button>
                                                        </form>
                                                        <form method="POST">
                                                            <input type="hidden" name="csrf" value="<?= e($bina_csrf) ?>">
                                                            <input type="hidden" name="pencatatan_poin_id" value="<?= $id_tugas ?>">
                                                            <label for="alasan<?= $id_tugas ?>" class="block text-xs font-semibold text-[#546E80] mb-1.5">Alasan</label>
                                                            <textarea id="alasan<?= $id_tugas ?>" name="alasan_tolak" required rows="3" maxlength="500" class="w-full rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]"></textarea>
                                                            <button type="submit" name="tolak_pembinaan" class="mt-2 w-full min-h-[44px] rounded-lg border border-[#A32035] px-4 py-2.5 text-sm font-bold text-[#A32035] hover:bg-[#FDECEF] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Tolak</button>
                                                        </form>
                                                    </div>
                                                <?php elseif ($tugas['status_pembinaan'] === 'ditolak'): ?>
                                                    <p class="text-sm text-[#15324A]">Progres ulang.</p>
                                                <?php elseif ($tugas['status_pembinaan'] === 'berjalan'): ?>
                                                    <p class="text-sm text-[#15324A]">Menunggu progres.</p>
                                                <?php else: ?>
                                                    <p class="text-sm text-[#15324A]">Selesai.</p>
                                                <?php endif; ?>
                                                <?php if ($pantau_staf && in_array($tugas['status_pembinaan'], ['berjalan', 'menunggu_konfirmasi', 'ditolak'], true)): ?>
                                                    <details class="border-t border-[#EEF3F7] pt-3">
                                                        <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-xs font-bold text-[#15324A] rounded focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Batalkan</summary>
                                                        <form method="POST" class="mt-3 space-y-3">
                                                            <input type="hidden" name="csrf" value="<?= e($bina_csrf) ?>">
                                                            <input type="hidden" name="pencatatan_poin_id" value="<?= $id_tugas ?>">
                                                            <div>
                                                                <label for="alasanBatal<?= $id_tugas ?>" class="block text-xs font-semibold text-[#546E80] mb-1.5">Alasan</label>
                                                                <textarea id="alasanBatal<?= $id_tugas ?>" name="alasan_batal" required rows="3" maxlength="500" class="w-full rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]"></textarea>
                                                            </div>
                                                            <button type="submit" name="batal_pembinaan" class="w-full min-h-[44px] rounded-lg border border-[#546E80] px-4 py-2.5 text-sm font-bold text-[#15324A] hover:bg-[#E8F2F8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Batalkan</button>
                                                        </form>
                                                    </details>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </aside>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($total_halaman_tugas > 1): ?>
                <nav class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#DDECF2] bg-white px-4 py-3" aria-label="Navigasi halaman pembinaan aktif">
                    <p class="text-xs font-semibold text-[#546E80]"><?= $halaman_tugas ?> / <?= $total_halaman_tugas ?></p>
                    <div class="flex items-center gap-2">
                        <?php if ($halaman_tugas > 1): ?>
                            <a href="<?= e(url_halaman_bina($halaman_tugas - 1, $id_siswa)) ?>" class="inline-flex min-h-[44px] items-center rounded-lg border border-[#DDECF2] px-3 text-xs font-bold text-[#0B4F7C] hover:bg-[#F6FBFD] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Sebelumnya</a>
                        <?php else: ?>
                            <span class="inline-flex min-h-[44px] items-center rounded-lg border border-[#DDECF2] px-3 text-xs font-bold text-[#546E80] opacity-60">Sebelumnya</span>
                        <?php endif; ?>
                        <?php if ($halaman_tugas < $total_halaman_tugas): ?>
                            <a href="<?= e(url_halaman_bina($halaman_tugas + 1, $id_siswa)) ?>" class="inline-flex min-h-[44px] items-center rounded-lg border border-[#DDECF2] px-3 text-xs font-bold text-[#0B4F7C] hover:bg-[#F6FBFD] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Berikutnya</a>
                        <?php else: ?>
                            <span class="inline-flex min-h-[44px] items-center rounded-lg border border-[#DDECF2] px-3 text-xs font-bold text-[#546E80] opacity-60">Berikutnya</span>
                        <?php endif; ?>
                    </div>
                </nav>
                <?php endif; ?>
            </section>

            <?php if (!$pantau_staf || $data_siswa): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                <div class="bg-white rounded-xl shadow-sm border border-[#e5e7eb] overflow-hidden">
                    <div class="p-5 border-b border-[#f1f5f9] flex justify-between items-center">
                        <h3 class="text-base font-semibold text-[#102a43]">Status Tindakan Kedisiplinan</h3>
                        <span class="bg-[#102a43] text-white text-xs font-medium px-2.5 py-1 rounded-md"><?= $poin_akhir ?> Poin</span>
                    </div>
                    <div class="p-6">
                        <div class="<?= $warna_bg ?> <?= $warna_teks ?> p-4 rounded-lg flex gap-4">
                            <svg class="w-6 h-6 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                            <div>
                                <h4 class="text-base font-semibold mb-1">Tahap: <?= $status_sp ?></h4>
                                <p class="text-sm leading-relaxed">Pelaksana / Pendamping:<br><span class="font-medium"><?= $pelaksana ?></span></p>
                            </div>
                        </div>
                        <div class="mt-6 mb-2 flex justify-between text-xs text-[#52606d]">
                            <span>0 Poin</span>
                            <span>Batas: 1300 Poin</span>
                        </div>
                        <div class="w-full bg-[#eef2f7] rounded-full h-2 mb-2">
                            <div class="<?= $warna_bar ?> h-2 rounded-full" style="width: <?= $persentase ?>%"></div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-[#e5e7eb] overflow-hidden">
                    <div class="p-5 border-b border-[#f1f5f9]">
                        <h3 class="text-base font-semibold text-[#102a43]">Predikat Penilaian Kepribadian</h3>
                    </div>
                    <div class="p-6">
                        <div class="border <?= $warna_nilai ?> p-5 rounded-lg text-center flex flex-col items-center justify-center h-full">
                            <p class="text-sm opacity-80 mb-1">Nilai Rapor Saat Ini</p>
                            <h2 class="text-3xl font-extrabold tracking-tight mb-2"><?= $nilai_huruf ?></h2>
                            <?php if ($peringatan_rapor): ?>
                                <div class="mt-2 bg-rose-50 text-rose-700 text-xs p-3 rounded-lg text-left border border-rose-200 flex gap-2 items-start">
                                    <svg class="w-4 h-4 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    <p><?= $peringatan_rapor ?></p>
                                </div>
                            <?php else: ?>
                                <p class="text-xs opacity-80 mt-2">Dihitung berdasarkan akumulasi poin pelanggaran dikurangi kompensasi yang disetujui.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="bg-white rounded-xl shadow-sm border border-[#e5e7eb] overflow-hidden mb-6">
                    <div class="p-5 border-b border-[#f1f5f9] flex items-center gap-3">
                        <div class="bg-[#f0f9ff] text-[#2563eb] p-2 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-semibold text-[#102a43]">Riwayat Pembinaan</h3>
                            <p class="text-xs text-[#52606d] mt-0.5">Hasil akhir pembinaan.</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-[#52606d] uppercase bg-[#f8fafc] border-b border-[#f1f5f9]">
                                <tr>
                                    <th class="px-6 py-2.5">Tanggal</th>
                                    <?php if ($pantau_staf): ?><th class="px-6 py-2.5">Siswa</th><?php endif; ?>
                                    <th class="px-6 py-2.5">Kegiatan</th>
                                    <th class="px-6 py-2.5">Status</th>
                                    <th class="px-6 py-2.5">Catatan / Alasan</th>
                                    <th class="px-6 py-2.5 text-center">Foto</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#f1f5f9] text-[#3e4c59]">
                                <?php if (!$riwayat_rows): ?>
                                    <tr><td colspan="<?= $pantau_staf ? 6 : 5 ?>" class="px-6 py-10 text-center text-[#52606d]">Belum ada riwayat.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($riwayat_rows as $rb): ?>
                                        <tr class="hover:bg-[#f8fafc]/70">
                                            <td class="px-6 py-3 whitespace-nowrap text-[#52606d]"><?= tanggal_pembinaan_pendek($rb['tanggal_pembinaan'] ?: $rb['tanggal_selesai'] ?: $rb['tanggal']) ?></td>
                                            <?php if ($pantau_staf): ?>
                                                <td class="px-6 py-3"><p class="font-medium text-[#102a43]"><?= e($rb['nama_siswa']) ?></p><p class="text-[11px] text-[#546E80]"><?= e($rb['nama_kelas'] ?? '-') ?></p></td>
                                            <?php endif; ?>
                                            <td class="px-6 py-3">
                                                <p class="font-medium text-emerald-700"><?= e($rb['nama_kegiatan'] ?? '-') ?></p>
                                                <p class="text-[11px] text-[#546E80]"><?= (int)$rb['jumlah_hari'] ?>/<?= (int)$rb['lama_hari'] ?> hari · -<?= (int)$rb['poin'] ?> poin</p>
                                            </td>
                                            <td class="px-6 py-3"><?= badge_status_pembinaan($rb['status_pembinaan']) ?></td>
                                            <td class="px-6 py-3">
                                                <?php if (in_array($rb['status_pembinaan'], ['ditolak', 'batal'], true) && !empty($rb['alasan_tolak'])): ?>
                                                    <p class="text-[#A32035]"><?= e($rb['alasan_tolak']) ?></p>
                                                <?php else: ?>
                                                    <p><?= e($rb['catatan_wali_kelas'] ?? '-') ?></p>
                                                <?php endif; ?>
                                                <?php if (!empty($rb['nama_peninjau'])): ?>
                                                    <p class="text-[11px] text-[#546E80] mt-0.5">Diproses <?= e($rb['nama_peninjau']) ?></p>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-6 py-3 text-center">
                                                <?php if (!empty($rb['dokumentasi'])): ?>
                                                    <button type="button" class="buka-foto inline-flex min-h-[44px] items-center rounded-md px-2.5 text-xs font-bold text-[#0B4F7C] hover:bg-[#E8F2F8] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]" data-src="assets/uploads/pembinaan/<?= e($rb['dokumentasi']) ?>" data-judul="Dokumentasi pembinaan" data-keterangan="<?= e($rb['nama_kegiatan'] ?? '') ?>">Lihat</button>
                                                <?php else: ?>
                                                    <span class="text-[#546E80]">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-white p-5 rounded-xl shadow-sm border border-[#e5e7eb]">
                    <h4 class="text-sm font-semibold text-[#102a43] mb-3">Rentang Bobot Pelanggaran (SP)</h4>
                    <ul class="space-y-1.5 text-sm text-[#3e4c59]">
                        <li class="flex justify-between items-center py-1.5 px-2 rounded-md"><span>0 - 800</span> <span class="text-[#102a43]">SP I</span></li>
                        <li class="flex justify-between items-center py-1.5 px-2 rounded-md bg-amber-50/70"><span>801 - 1000</span> <span class="text-amber-700">SP II</span></li>
                        <li class="flex justify-between items-center py-1.5 px-2 rounded-md bg-orange-50/70"><span>1001 - 1200</span> <span class="text-orange-700">SP III</span></li>
                        <li class="flex justify-between items-center py-1.5 px-2 rounded-md bg-rose-50/70"><span>&gt; 1301</span> <span class="text-rose-700">Sidang / Kembali ke Ortu</span></li>
                    </ul>
                </div>
                <div class="bg-white p-5 rounded-xl shadow-sm border border-[#e5e7eb]">
                    <h4 class="text-sm font-semibold text-[#102a43] mb-3">Kriteria Penilaian Rapor</h4>
                    <ul class="space-y-1.5 text-sm text-[#3e4c59]">
                        <li class="flex justify-between items-center py-1.5 px-2"><span>0</span> <span class="text-emerald-700">A (Baik Sekali)</span></li>
                        <li class="flex justify-between items-center py-1.5 px-2 bg-[#f8fafc] rounded-md"><span>1 - 100</span> <span class="text-[#2563eb]">B (Baik)</span></li>
                        <li class="flex justify-between items-center py-1.5 px-2"><span>101 - 500</span> <span class="text-amber-700">C (Cukup)</span></li>
                        <li class="flex justify-between items-center py-1.5 px-2 bg-[#f8fafc] rounded-md"><span>501 - 700</span> <span class="text-orange-700">D (Kurang)</span></li>
                        <li class="flex justify-between items-center py-1.5 px-2 bg-rose-50/70 rounded-md"><span>&gt; 700</span> <span class="text-rose-700">E (Kurang Sekali)</span></li>
                    </ul>
                </div>
            </div>

        </main>
    </div>
    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>

    <?php if ($pantau_staf): ?>
    <dialog id="beriPembinaanDialog" class="w-[92vw] max-w-[38rem] max-h-[92vh] overflow-y-auto rounded-2xl border border-[#DDECF2] p-0 shadow-2xl" aria-labelledby="bpJudul">
        <form method="POST" action="" enctype="multipart/form-data" id="bpForm">
            <input type="hidden" name="csrf" value="<?= e($bina_csrf) ?>">

            <div class="flex items-start justify-between gap-4 border-b border-[#EEF3F7] px-6 py-4">
                <div class="min-w-0">
                    <h3 id="bpJudul" class="text-lg font-bold text-[#15324A]">Beri Pembinaan</h3>
                    <p class="mt-1 text-xs text-[#546E80]">Pilih siswa binaan, lalu isi rencana pembinaan.</p>
                </div>
                <button type="button" id="bpTutup" aria-label="Tutup formulir" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-xl leading-none text-[#546E80] hover:bg-[#F6FBFD] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">&times;</button>
            </div>

            <div class="space-y-4 px-6 py-5">
                <div>
                    <label for="bpSiswa" class="mb-1.5 block text-xs font-semibold text-[#546E80]">Nama siswa</label>
                    <select id="bpSiswa" name="siswa_id_pembinaan" required class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                        <option value="">Pilih siswa</option>
                        <?php foreach ($daftar_siswa as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" <?= (int)$id_siswa === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="bpKegiatan" class="mb-1.5 block text-xs font-semibold text-[#546E80]">Kegiatan pembinaan</label>
                    <select id="bpKegiatan" name="kebaikan_id_pembinaan" required class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                        <option value="">Pilih kegiatan</option>
                        <?php foreach ($daftar_kebaikan as $dk): ?>
                            <option value="<?= (int)$dk['id'] ?>"><?= e($dk['nama_kegiatan']) ?> (-<?= (int)$dk['poin'] ?> poin)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="bpLama" class="mb-1.5 block text-xs font-semibold text-[#546E80]">Lama</label>
                        <input type="number" id="bpLama" name="lama_hari" min="1" max="30" value="1" required class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                    </div>
                    <div>
                        <label for="bpMulai" class="mb-1.5 block text-xs font-semibold text-[#546E80]">Mulai</label>
                        <input type="date" id="bpMulai" name="tanggal_mulai" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                    </div>
                    <div>
                        <label for="bpSelesai" class="mb-1.5 block text-xs font-semibold text-[#546E80]">Selesai</label>
                        <input type="date" id="bpSelesai" name="tanggal_selesai" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                    </div>
                </div>
                <p class="-mt-2 text-xs text-[#546E80]">Siswa mengirim satu progres per hari. Poin dicatat setelah pembinaan disetujui.</p>

                <div>
                    <label for="bpCatatan" class="mb-1.5 block text-xs font-semibold text-[#546E80]">Instruksi pembinaan</label>
                    <textarea id="bpCatatan" name="catatan_wali_kelas" required rows="3" maxlength="500" placeholder="Contoh: membersihkan musala selama tiga hari dan melaporkan hasilnya." class="w-full rounded-lg border border-[#D5E5EE] bg-white px-3 py-2.5 text-sm text-[#15324A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]"></textarea>
                </div>

                <div>
                    <label for="bpDokumentasi" class="mb-1.5 block text-xs font-semibold text-[#546E80]">Foto wali kelas (opsional)</label>
                    <input type="file" id="bpDokumentasi" name="dokumentasi" accept=".jpg,.jpeg,.png,.pdf" class="w-full min-h-[44px] rounded-lg border border-[#D5E5EE] bg-white px-3 py-2 text-sm text-[#546E80] file:mr-3 file:min-h-[36px] file:rounded-md file:border-0 file:bg-[#E8F2F8] file:px-3 file:text-xs file:font-bold file:text-[#0B4F7C] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">
                </div>
            </div>

            <div class="flex flex-col gap-3 border-t border-[#EEF3F7] px-6 py-4 sm:flex-row sm:justify-end">
                <button type="button" id="bpBatal" class="min-h-[44px] rounded-lg border border-[#D5E5EE] px-4 py-2.5 text-sm font-bold text-[#546E80] hover:bg-[#F6FBFD] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B4F7C]">Batal</button>
                <button type="submit" name="simpan_pembinaan_mandiri" class="min-h-[44px] rounded-lg bg-[#0B4F7C] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#093D61] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">Beri pembinaan</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>

    <dialog id="fotoPembinaanDialog" class="w-[92vw] max-w-[56rem] max-h-[92vh] rounded-xl border border-white/20 p-4 shadow-2xl text-white" aria-labelledby="fotoPembinaanJudul">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p id="fotoPembinaanJudul" class="text-sm font-bold text-white">Foto pembinaan</p>
                <p id="fotoPembinaanKeterangan" class="text-xs text-[#CDEAF5] mt-0.5" hidden></p>
            </div>
            <button type="button" id="fotoPembinaanTutup" aria-label="Tutup gambar" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-white/30 text-white hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"></path></svg>
            </button>
        </div>
        <div class="mt-3 flex justify-center">
            <img id="fotoPembinaanGambar" src="" alt="" class="max-h-[72vh] max-w-full rounded-lg object-contain">
        </div>
    </dialog>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        (function () {
            const input = document.getElementById('cariSiswaBina');
            if (!input) return;
            const panel = document.getElementById('daftarSiswaBina');
            const hapus = document.getElementById('hapusSiswaBina');
            const sumber = document.getElementById('dataSiswaBina');
            const teksAwal = input.value;
            let daftar = [];
            try {
                daftar = JSON.parse((sumber && sumber.textContent) || '[]');
            } catch (e) {
                daftar = [];
            }
            let aktif = -1;

            function haystack(item) {
                return [item.nama, item.nis, item.nisn, item.kelas].filter(Boolean).join(' ').toLowerCase();
            }

            function sinkronHapus() {
                if (hapus) hapus.classList.toggle('hidden', input.value.trim() === '');
            }

            function tutup() {
                panel.classList.add('hidden');
                panel.innerHTML = '';
                input.setAttribute('aria-expanded', 'false');
                input.removeAttribute('aria-activedescendant');
                aktif = -1;
            }

            function sorot() {
                const opsi = panel.querySelectorAll('[role="option"]');
                opsi.forEach(function (item, indeks) {
                    const dipilih = indeks === aktif;
                    item.classList.toggle('bg-[#E8F2F8]', dipilih);
                    item.classList.toggle('text-[#0B4F7C]', dipilih);
                    item.setAttribute('aria-selected', dipilih ? 'true' : 'false');
                });
                if (opsi[aktif]) {
                    input.setAttribute('aria-activedescendant', opsi[aktif].id);
                    opsi[aktif].scrollIntoView({ block: 'nearest' });
                }
            }

            function buka() {
                const q = input.value.trim().toLowerCase();
                const cocok = daftar.filter(function (item) {
                    return !q || haystack(item).indexOf(q) !== -1;
                }).slice(0, 8);

                panel.innerHTML = '';
                const opsi = [{ id: 0, label: 'Semua siswa kelas saya' }].concat(cocok);

                opsi.forEach(function (item, indeks) {
                    const tombol = document.createElement('button');
                    tombol.type = 'button';
                    tombol.id = 'opsiSiswaBina' + indeks;
                    tombol.dataset.id = String(item.id || 0);
                    tombol.setAttribute('role', 'option');
                    tombol.setAttribute('aria-selected', item.id === Number(input.dataset.pilih || 0) ? 'true' : 'false');
                    tombol.className = 'flex min-h-[44px] w-full items-center rounded-lg px-3 py-2 text-left text-sm text-[#15324A] hover:bg-[#E8F2F8] hover:text-[#0B4F7C] focus:bg-[#E8F2F8] focus:outline-none';
                    tombol.textContent = item.label;
                    tombol.addEventListener('mousedown', function (event) { event.preventDefault(); });
                    tombol.addEventListener('click', function () { pilih(Number(tombol.dataset.id || 0)); });
                    panel.appendChild(tombol);
                });

                if (!cocok.length) {
                    const pesan = document.createElement('p');
                    pesan.className = 'px-3 py-2 text-sm text-[#546E80]';
                    pesan.textContent = 'Tidak ada siswa yang cocok.';
                    panel.appendChild(pesan);
                }

                panel.classList.remove('hidden');
                input.setAttribute('aria-expanded', 'true');
                aktif = -1;
            }

            function pilih(id) {
                const url = new URL(window.location.href);
                if (id > 0) {
                    url.searchParams.set('siswa_id', id);
                } else {
                    url.searchParams.delete('siswa_id');
                }
                window.location.assign(url.toString());
            }

            sinkronHapus();
            input.addEventListener('focus', buka);
            input.addEventListener('input', function () {
                sinkronHapus();
                buka();
            });
            input.addEventListener('blur', function () { setTimeout(tutup, 120); });
            input.addEventListener('keydown', function (event) {
                if (panel.classList.contains('hidden')) return;
                const opsi = panel.querySelectorAll('[role="option"]');

                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    aktif = Math.min(aktif + 1, opsi.length - 1);
                    sorot();
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    aktif = Math.max(aktif - 1, 0);
                    sorot();
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    const opsiDipilih = opsi[aktif >= 0 ? aktif : 0];
                    if (opsiDipilih) pilih(Number(opsiDipilih.dataset.id || 0));
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    input.value = teksAwal;
                    sinkronHapus();
                    tutup();
                }
            });
            document.addEventListener('click', function (event) {
                if (!panel.contains(event.target) && event.target !== input && !(hapus && hapus.contains(event.target))) {
                    tutup();
                }
            });
            if (hapus) {
                hapus.addEventListener('click', function () {
                    input.value = '';
                    sinkronHapus();
                    const url = new URL(window.location.href);
                    url.searchParams.delete('siswa_id');
                    window.location.assign(url.toString());
                });
            }
        })();

        (function () {
            const dialog = document.getElementById('fotoPembinaanDialog');
            const gambar = document.getElementById('fotoPembinaanGambar');
            const keterangan = document.getElementById('fotoPembinaanKeterangan');
            const tutup = document.getElementById('fotoPembinaanTutup');
            const utama = document.querySelector('main');
            if (!dialog || !gambar || !tutup) return;

            document.querySelectorAll('.buka-foto').forEach(function (tombol) {
                tombol.addEventListener('click', function () {
                    gambar.src = tombol.dataset.src || '';
                    gambar.alt = tombol.dataset.judul || 'Foto pembinaan';
                    const teksKeterangan = tombol.dataset.keterangan || '';
                    keterangan.textContent = teksKeterangan;
                    keterangan.hidden = !teksKeterangan;
                    if (utama) utama.style.overflow = 'hidden';
                    if (typeof dialog.showModal === 'function') {
                        dialog.showModal();
                    } else {
                        dialog.setAttribute('open', '');
                    }
                });
            });

            tutup.addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) dialog.close();
            });
            dialog.addEventListener('close', function () {
                gambar.src = '';
                if (utama) utama.style.overflow = '';
            });
        })();

        (function () {
            const dialog = document.getElementById('beriPembinaanDialog');
            const pemicu = document.getElementById('tombolBeriPembinaan');
            if (!dialog || !pemicu) return;

            const form = document.getElementById('bpForm');
            const siswa = document.getElementById('bpSiswa');
            const kegiatan = document.getElementById('bpKegiatan');
            const catatan = document.getElementById('bpCatatan');
            const dokumen = document.getElementById('bpDokumentasi');
            const mulai = document.getElementById('bpMulai');
            const selesai = document.getElementById('bpSelesai');
            const lama = document.getElementById('bpLama');
            const tutupAtas = document.getElementById('bpTutup');
            const tutupBawah = document.getElementById('bpBatal');
            const utama = document.querySelector('main');
            const siswaAwal = siswa ? siswa.value : '';
            let tsSiswa = null;
            let tsKegiatan = null;

            if (window.TomSelect && siswa && kegiatan) {
                tsSiswa = new TomSelect(siswa, { maxItems: 1, allowEmptyOption: true, create: false, placeholder: 'Pilih siswa' });
                tsKegiatan = new TomSelect(kegiatan, { maxItems: 1, allowEmptyOption: true, create: false, placeholder: 'Pilih kegiatan' });
            }

            function sinkanPlaceholder(ts) {
                if (!ts || !ts.control) return;
                const input = ts.control.querySelector('input');
                if (!input) return;
                ts.control.classList.toggle('sedang-mengetik', input.value.trim() !== '');
            }

            function pasangSembunyiPlaceholder(ts) {
                if (!ts || !ts.control) return;
                const input = ts.control.querySelector('input');
                if (!input) return;
                input.addEventListener('input', function () { sinkanPlaceholder(ts); });
                input.addEventListener('blur', function () { setTimeout(function () { sinkanPlaceholder(ts); }, 0); });
                ts.on('item_add', function () { sinkanPlaceholder(ts); });
                ts.on('clear', function () { sinkanPlaceholder(ts); });
                sinkanPlaceholder(ts);
            }

            pasangSembunyiPlaceholder(tsSiswa);
            pasangSembunyiPlaceholder(tsKegiatan);

            function format(tanggal) {
                return tanggal.getFullYear() + '-' + String(tanggal.getMonth() + 1).padStart(2, '0') + '-' + String(tanggal.getDate()).padStart(2, '0');
            }

            function batasSelesai() {
                if (!mulai || !selesai || !lama || !mulai.value) return;
                const jumlah = parseInt(lama.value, 10) || 1;
                const tanggal = new Date(mulai.value + 'T00:00:00');
                tanggal.setDate(tanggal.getDate() + jumlah);
                const batas = format(tanggal);
                selesai.min = batas;
                if (!selesai.value || selesai.value < batas) selesai.value = batas;
            }

            if (mulai && lama) {
                mulai.addEventListener('change', batasSelesai);
                mulai.addEventListener('input', batasSelesai);
                lama.addEventListener('change', batasSelesai);
                lama.addEventListener('input', batasSelesai);
            }

            function tutup() {
                if (typeof dialog.close === 'function') {
                    dialog.close();
                } else {
                    dialog.removeAttribute('open');
                    if (utama) utama.style.overflow = '';
                }
            }

            pemicu.addEventListener('click', function () {
                const sekarang = new Date();
                const hariIni = format(sekarang);
                if (mulai) {
                    mulai.min = hariIni;
                    mulai.value = hariIni;
                }
                if (selesai) selesai.min = hariIni;
                if (lama) lama.value = '1';
                batasSelesai();

                if (utama) utama.style.overflow = 'hidden';
                if (typeof dialog.showModal === 'function') {
                    dialog.showModal();
                } else {
                    dialog.setAttribute('open', '');
                }
                if (tsSiswa) {
                    const input = tsSiswa.control.querySelector('input');
                    if (input) input.focus();
                } else if (siswa) {
                    siswa.focus();
                }
                sinkanPlaceholder(tsSiswa);
                sinkanPlaceholder(tsKegiatan);
            });

            function bersihkan() {
                if (tsSiswa) {
                    tsSiswa.setValue(siswaAwal || '', true);
                } else if (siswa) {
                    siswa.value = siswaAwal;
                }
                if (tsKegiatan) {
                    tsKegiatan.clear();
                } else if (kegiatan) {
                    kegiatan.value = '';
                }
                sinkanPlaceholder(tsSiswa);
                sinkanPlaceholder(tsKegiatan);
                if (catatan) catatan.value = '';
                if (dokumen) dokumen.value = '';
            }

            if (tutupAtas) tutupAtas.addEventListener('click', tutup);
            if (tutupBawah) tutupBawah.addEventListener('click', tutup);
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) tutup();
            });
            dialog.addEventListener('close', function () {
                if (utama) utama.style.overflow = '';
                bersihkan();
            });
        })();
    </script>
</body>
</html>
