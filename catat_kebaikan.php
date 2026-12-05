<?php
session_start();
require 'koneksi.php';
require_once 'semester.php';
require_once 'modal_form.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function info_hasil_kompensasi($total, $offset, $ditampilkan, $kata)
{
    if ($total === 0) {
        return 'Tidak ada ' . $kata . ' yang cocok.';
    }
    return 'Menampilkan ' . ($offset + 1) . '–' . ($offset + $ditampilkan) . ' dari ' . $total . ' ' . $kata;
}

function paginasi_kompensasi($halaman, $total_halaman, $params, $kunci_param, $label)
{
    if ($total_halaman <= 1) return '';

    $mulai = max(1, $halaman - 2);
    $selesai = min($total_halaman, $mulai + 4);
    $mulai = max(1, $selesai - 4);

    $href = function ($n) use ($params, $kunci_param) {
        return e('catat_kebaikan.php?' . http_build_query(array_merge($params, [$kunci_param => $n])));
    };

    $html = '<nav class="flex flex-wrap items-center justify-center gap-1 mt-3" aria-label="Navigasi ' . e($label) . '">';
    if ($halaman > 1) {
        $html .= '<a href="' . $href($halaman - 1) . '" class="inline-flex min-h-[34px] items-center justify-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50">Sebelumnya</a>';
    }
    for ($n = $mulai; $n <= $selesai; $n++) {
        $aktif = ($n === $halaman);
        $kelas = $aktif
            ? 'inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg bg-[#1e3a5f] px-2 text-xs font-bold text-white'
            : 'inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg border border-gray-200 bg-white px-2 text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50';
        $html .= '<a href="' . $href($n) . '" class="' . $kelas . '"' . ($aktif ? ' aria-current="page"' : '') . '>' . $n . '</a>';
    }
    if ($halaman < $total_halaman) {
        $html .= '<a href="' . $href($halaman + 1) . '" class="inline-flex min-h-[34px] items-center justify-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-[#1e3a5f] hover:bg-gray-50">Berikutnya</a>';
    }
    return $html . '</nav>';
}

function render_kartu_tugas($rows)
{
    if (empty($rows)) {
        return '<div class="col-span-full rounded-xl border border-dashed border-red-200 bg-white px-4 py-8 text-center text-sm text-gray-500">Tidak ada tugas pembinaan yang cocok.</div>';
    }

    ob_start();
    foreach ($rows as $tb): ?>
        <div class="bg-white border border-red-200 rounded-xl p-4 shadow-sm flex flex-col justify-between">
            <div>
                <div class="flex justify-between items-start mb-2">
                    <h4 class="font-bold text-gray-800"><?= e($tb['nama_siswa']) ?></h4>
                    <span class="text-xs font-bold bg-red-100 text-red-600 px-2 py-1 rounded">+<?= (int)$tb['bobot_poin'] ?> Poin</span>
                </div>
                <p class="text-xs text-gray-500 mb-1 leading-relaxed">
                    <i class="bi bi-calendar-event mr-1" aria-hidden="true"></i><?= date('d/m/Y', strtotime($tb['tanggal'])) ?> |
                    Jam: <?= e($tb['jam_ke'] ?? '-') ?> |
                    Mapel: <?= e($tb['mapel'] ?? '-') ?><br>
                    <span class="font-medium text-gray-600">Pelapor: <?= e($tb['nama_pelapor'] ?? 'Sistem/Tidak Diketahui') ?></span>
                </p>
                <p class="text-sm text-gray-700 mb-2 mt-2 border-l-2 border-red-400 pl-2">Kena SP: <?= e($tb['nama_pelanggaran']) ?></p>
            </div>
            <button type="button"
                onclick="bukaFormPembinaan(<?= (int)$tb['id'] ?>, <?= (int)$tb['siswa_id'] ?>, '<?= addslashes(e($tb['nama_siswa'])) ?>', '<?= addslashes(e($tb['nama_pelanggaran'])) ?>')"
                class="mt-5 w-full inline-flex items-center justify-center rounded-lg bg-[#102a43] px-4 py-2.5 text-sm font-medium text-white transition-colors hover:bg-[#1a365d]">
                Tetapkan Pembinaan
            </button>
        </div>
    <?php endforeach;

    return ob_get_clean();
}

function render_baris_riwayat($rows, $user_id, $role, $wali_kelas_ids = [])
{
    if (empty($rows)) {
        return '<tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada riwayat kompensasi yang cocok.</td></tr>';
    }

    ob_start();
    foreach ($rows as $row): ?>
        <tr class="hover:bg-gray-50/50 transition">
            <td class="px-4 py-3 text-gray-500 text-xs whitespace-nowrap"><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
            <td class="px-4 py-3">
                <p class="font-bold text-gray-800"><?= e($row['nama_siswa']) ?></p>
                <p class="text-[10px] text-gray-500 uppercase"><?= e($row['nama_kelas'] ?? 'Tanpa Kelas') ?></p>
            </td>
            <td class="px-4 py-3">
                <p class="font-semibold text-gray-700 text-xs"><?= e($row['nama_kegiatan']) ?></p>
                <?php if ($row['keterangan']): ?>
                    <p class="text-[10px] text-gray-400 italic mt-0.5">"<?= e($row['keterangan']) ?>"</p>
                <?php endif; ?>
            </td>
            <td class="px-4 py-3">
                <p class="text-xs font-medium text-gray-700"><?= e($row['nama_guru'] ?? 'Tidak diketahui') ?></p>
            </td>
            <td class="px-4 py-3 text-center">
                <span class="bg-green-100 text-green-700 text-xs font-bold px-2 py-1 rounded-md">-<?= (int)$row['poin'] ?></span>
            </td>
            <td class="px-4 py-3 text-right">
                <?php
                    $bisa_batalkan = $role === 'admin';
                    if (!$bisa_batalkan && $role === 'guru' && !empty($wali_kelas_ids)) {
                        $bisa_batalkan = in_array((int)$row['kelas_id'], $wali_kelas_ids, true);
                    }
                ?>
                <?php if ($bisa_batalkan): ?>
                    <a href="?hapus=<?= (int)$row['id'] ?>" onclick="return confirm('Hapus catatan kebaikan ini?')" class="text-red-500 hover:underline font-semibold text-xs">Batalkan</a>
                <?php else: ?>
                    <span class="text-xs text-gray-400">-</span>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach;

    return ob_get_clean();
}

$user_id = (int)$_SESSION['user_id'];
$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id"));

$wali_kelas_ids = [];
if ($user && $user['role'] === 'guru') {
    $q_wali = mysqli_query($conn, "SELECT id FROM kelas WHERE wali_kelas_id = $user_id");
    while ($wk = mysqli_fetch_assoc($q_wali)) {
        $wali_kelas_ids[] = (int)$wk['id'];
    }
}
$wali_kelas_in = $wali_kelas_ids ? implode(',', $wali_kelas_ids) : '';

// Hanya guru dan admin yang boleh mengakses halaman ini
if (!$user || $user['status'] !== 'aktif' || $user['role'] === 'siswa') {
    $pesanAkses = "Akses ditolak. Hanya Guru dan Administrator yang dapat mengakses halaman ini.";
    include 'akses_ditolak.php';
    exit;
}
$is_staff = true;
$boleh_catat = $user['role'] === 'admin' || ($user['role'] === 'guru' && $wali_kelas_in !== '');

if (empty($_SESSION['bina_csrf'])) {
    $_SESSION['bina_csrf'] = bin2hex(random_bytes(16));
}
$bina_csrf = $_SESSION['bina_csrf'];

function tanggal_pembinaan_valid($nilai)
{
    $tanggal = DateTime::createFromFormat('Y-m-d', (string)$nilai);
    return $tanggal && $tanggal->format('Y-m-d') === (string)$nilai;
}

semester_tolak_ubah($conn, 'catat_kebaikan.php', 'Catatan kompensasi');
$semester = semester_pilihan($conn);

// ==========================================
// 1. PROSES SIMPAN PLH / KEBAIKAN (GURU UMUM)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_kebaikan'])) {
    $siswa_id = (int)$_POST['siswa_id'];
    $kebaikan_id = (int)$_POST['kebaikan_id'];
    $tanggal = mysqli_real_escape_string($conn, $_POST['tanggal']);
    $keterangan = mysqli_real_escape_string($conn, trim($_POST['keterangan']));
    $dicatat_oleh = $user_id;

    if (!$boleh_catat) {
        flash('error', 'Guru biasa tidak dapat mencatat kompensasi poin.');
        header('Location: catat_kebaikan.php');
        exit;
    }
    if ($user['role'] === 'guru' && $wali_kelas_in !== '') {
        $cek_siswa = mysqli_query($conn, "SELECT 1 FROM siswa WHERE id = $siswa_id AND kelas_id IN ($wali_kelas_in) LIMIT 1");
        if (!$cek_siswa || mysqli_num_rows($cek_siswa) < 1) {
            flash('error', 'Siswa di luar kelas binaan Anda tidak dapat dikompensasi.');
            header('Location: catat_kebaikan.php');
            exit;
        }
    }

    $query = "INSERT INTO pencatatan_kebaikan (siswa_id, kebaikan_id, tanggal, keterangan, dicatat_oleh) 
              VALUES ($siswa_id, $kebaikan_id, '$tanggal', '$keterangan', $dicatat_oleh)";

    if (mysqli_query($conn, $query)) {
        flash('success', 'Kebaikan/Prestasi berhasil dicatat! Poin siswa otomatis dikurangi.');
    } else {
        flash('error', 'Gagal menyimpan data: ' . mysqli_error($conn));
    }
    header("Location: catat_kebaikan.php");
    exit;
}

// ==========================================
// 2. PROSES EKSEKUSI PEMBINAAN OLEH WALI KELAS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_pembinaan'])) {
    $gagal = function ($pesan) {
        flash('error', $pesan);
        header('Location: catat_kebaikan.php');
        exit;
    };

    if (!hash_equals($bina_csrf, (string)($_POST['csrf'] ?? ''))) {
        $gagal('Sesi formulir tidak valid. Silakan muat ulang halaman.');
    }

    $id_catatan = (int)($_POST['id_pencatatan'] ?? 0);
    $siswa_id_bina = (int)($_POST['siswa_id_bina'] ?? 0);
    $kebaikan_id = (int)($_POST['kebaikan_id_bina'] ?? 0);
    $lama_hari = (int)($_POST['lama_hari'] ?? 0);
    $tanggal_mulai = (string)($_POST['tanggal_mulai'] ?? '');
    $tanggal_selesai = (string)($_POST['tanggal_selesai'] ?? '');
    $catatan = mysqli_real_escape_string($conn, trim((string)($_POST['catatan_wali_kelas'] ?? '')));
    $hari_ini = date('Y-m-d');

    $q_tugas = mysqli_query($conn, "
        SELECT pp.id, pp.siswa_id, pp.status_pembinaan, k.wali_kelas_id, s.nama AS nama_siswa
        FROM pencatatan_poin pp
        JOIN siswa s ON pp.siswa_id = s.id
        JOIN kelas k ON s.kelas_id = k.id
        WHERE pp.id = $id_catatan LIMIT 1
    ");
    $tugas = $q_tugas ? mysqli_fetch_assoc($q_tugas) : null;

    if (!$tugas) {
        $gagal('Data pelanggaran tidak ditemukan.');
    }
    if ($user['role'] === 'guru' && (int)$tugas['wali_kelas_id'] !== $user_id) {
        $gagal('Anda bukan wali kelas dari siswa ini.');
    }
    if ($tugas['status_pembinaan'] !== 'menunggu') {
        $gagal('Pembinaan untuk kasus ini sudah ditetapkan.');
    }
    if ($siswa_id_bina <= 0 || $siswa_id_bina !== (int)$tugas['siswa_id']) {
        $gagal('Siswa tidak sesuai dengan kasus yang dipilih.');
    }
    if ($kebaikan_id <= 0) {
        $gagal('Pilih kegiatan pembinaan terlebih dahulu.');
    }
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
        $gagal('Catatan pembinaan wajib diisi.');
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
        $nama_file = 'doc_' . $id_catatan . '_' . time() . '.' . $ext;
        if (!move_uploaded_file($_FILES['dokumentasi']['tmp_name'], 'assets/uploads/pembinaan/' . $nama_file)) {
            $nama_file = '';
        }
    }

    $doc_query = $nama_file !== '' ? ", dokumentasi = '$nama_file'" : '';
    $q_bina = mysqli_query($conn, "
        UPDATE pencatatan_poin
        SET status_pembinaan = 'berjalan',
            kebaikan_id = $kebaikan_id,
            lama_hari = $lama_hari,
            tanggal_mulai = '$tanggal_mulai',
            tanggal_selesai = '$tanggal_selesai',
            catatan_wali_kelas = '$catatan',
            alasan_tolak = NULL,
            diajukan_at = NULL
            $doc_query
        WHERE id = $id_catatan AND status_pembinaan = 'menunggu'
    ");

    if (!$q_bina || mysqli_affected_rows($conn) < 1) {
        $gagal('Gagal menetapkan pembinaan: ' . mysqli_error($conn));
    }

    $keterangan_log = 'Pembinaan ditetapkan: ' . $lama_hari . ' hari (' . $tanggal_mulai . ' s.d. ' . $tanggal_selesai . ').';
    mysqli_query($conn, "
        INSERT INTO pembinaan_log (pencatatan_poin_id, status, keterangan, dicatat_oleh)
        VALUES ($id_catatan, 'berjalan', '$keterangan_log', $user_id)
    ");

    flash('success', 'Pembinaan ditetapkan. Poin akan dikurangi setelah Anda menyetujui progres siswa.');
    header('Location: catat_kebaikan.php');
    exit;
}

// Proses Hapus Catatan Kebaikan
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    $terhapus = 0;
    if ($user['role'] === 'admin') {
        mysqli_query($conn, "DELETE FROM pencatatan_kebaikan WHERE id = $id_hapus");
        $terhapus = mysqli_affected_rows($conn);
    } elseif ($user['role'] === 'guru' && $wali_kelas_in !== '') {
        mysqli_query($conn, "
            DELETE pk FROM pencatatan_kebaikan pk
            JOIN siswa s ON pk.siswa_id = s.id
            WHERE pk.id = $id_hapus AND s.kelas_id IN ($wali_kelas_in)
        ");
        $terhapus = mysqli_affected_rows($conn);
    }
    if ($terhapus > 0) {
        flash('success', 'Catatan kebaikan berhasil dihapus!');
    } else {
        flash('error', 'Catatan tidak ditemukan atau Anda tidak berhak membatalkannya.');
    }
    header("Location: catat_kebaikan.php");
    exit;
}

// ==========================================
// DATA UNTUK DITAMPILKAN DI VIEW
// ==========================================
$siswa_sql = "SELECT s.id, s.nama, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON s.kelas_id = k.id";
if ($user['role'] === 'guru' && $wali_kelas_in !== '') {
    $siswa_sql .= " WHERE s.kelas_id IN ($wali_kelas_in)";
}
$siswa_sql .= " ORDER BY k.nama_kelas ASC, s.nama ASC";
$siswa_result = mysqli_query($conn, $siswa_sql);
$kebaikan_result = mysqli_query($conn, "SELECT * FROM kategori_kebaikan ORDER BY poin DESC");

$per_halaman_tugas = 6;
$per_halaman_riwayat = 10;

$tugas_halaman = isset($_GET['tugas_halaman']) ? max(1, (int)$_GET['tugas_halaman']) : 1;

$riwayat_cari = isset($_GET['riwayat_cari']) ? trim((string)$_GET['riwayat_cari']) : '';
$riwayat_cari_like = mysqli_real_escape_string($conn, $riwayat_cari);
$riwayat_kelas = isset($_GET['riwayat_kelas']) ? trim((string)$_GET['riwayat_kelas']) : '';
$riwayat_kegiatan = isset($_GET['riwayat_kegiatan']) ? trim((string)$_GET['riwayat_kegiatan']) : '';
$riwayat_halaman = isset($_GET['riwayat_halaman']) ? max(1, (int)$_GET['riwayat_halaman']) : 1;

$semua_kelas = [];
$q_semua_kelas = mysqli_query($conn, "SELECT id, nama_kelas FROM kelas ORDER BY nama_kelas ASC");
while ($kk = mysqli_fetch_assoc($q_semua_kelas)) {
    $semua_kelas[] = $kk;
}

$semua_kegiatan = [];
$q_semua_kegiatan = mysqli_query($conn, "SELECT id, nama_kegiatan FROM kategori_kebaikan ORDER BY nama_kegiatan ASC");
while ($kb = mysqli_fetch_assoc($q_semua_kegiatan)) {
    $semua_kegiatan[] = $kb;
}

// ----- Tugas pembinaan wali kelas -----
$tugas_rows = [];
$total_tugas = 0;
$total_halaman_tugas = 1;
$offset_tugas = 0;

if ($user['role'] === 'guru') {
    $tugas_where_sql = "WHERE k.wali_kelas_id = $user_id AND p.status_pembinaan = 'menunggu'";

    $tugas_base = "
        FROM pencatatan_poin p
        JOIN siswa s ON p.siswa_id = s.id
        JOIN pelanggaran pel ON p.pelanggaran_id = pel.id
        JOIN kelas k ON s.kelas_id = k.id
        LEFT JOIN users u ON p.dicatat_oleh = u.id
        $tugas_where_sql
    ";

    $q_hitung_tugas = mysqli_query($conn, "SELECT COUNT(*) AS total $tugas_base");
    $total_tugas = (int)mysqli_fetch_assoc($q_hitung_tugas)['total'];
    $total_halaman_tugas = max(1, (int)ceil($total_tugas / $per_halaman_tugas));
    $tugas_halaman = min($tugas_halaman, $total_halaman_tugas);
    $offset_tugas = ($tugas_halaman - 1) * $per_halaman_tugas;

    $q_tugas = mysqli_query($conn, "
        SELECT p.*, s.nama as nama_siswa, pel.nama_pelanggaran, pel.poin as bobot_poin, k.nama_kelas, u.nama as nama_pelapor
        $tugas_base
        ORDER BY p.tanggal DESC
        LIMIT $offset_tugas, $per_halaman_tugas
    ");
    while ($q_tugas && ($tb = mysqli_fetch_assoc($q_tugas))) {
        $tugas_rows[] = $tb;
    }
}

$tugas_params = [];

// ----- Riwayat kompensasi poin -----
$riwayat_where = ["pk.tanggal BETWEEN '{$semester['mulai']}' AND '{$semester['selesai']}'"];
if ($riwayat_cari !== '') {
    $riwayat_where[] = "(s.nama LIKE '%$riwayat_cari_like%' OR s.nis LIKE '%$riwayat_cari_like%' OR pk.keterangan LIKE '%$riwayat_cari_like%' OR u.nama LIKE '%$riwayat_cari_like%')";
}
if ($riwayat_kelas !== '') {
    $riwayat_kelas_like = mysqli_real_escape_string($conn, $riwayat_kelas);
    $riwayat_where[] = "k.nama_kelas LIKE '%$riwayat_kelas_like%'";
}
if ($riwayat_kegiatan !== '') {
    $riwayat_kegiatan_like = mysqli_real_escape_string($conn, $riwayat_kegiatan);
    $riwayat_where[] = "kb.nama_kegiatan LIKE '%$riwayat_kegiatan_like%'";
}
$riwayat_where_sql = $riwayat_where ? 'WHERE ' . implode(' AND ', $riwayat_where) : '';

$riwayat_base = "
    FROM pencatatan_kebaikan pk
    JOIN siswa s ON pk.siswa_id = s.id
    LEFT JOIN kelas k ON s.kelas_id = k.id
    JOIN kategori_kebaikan kb ON pk.kebaikan_id = kb.id
    LEFT JOIN users u ON pk.dicatat_oleh = u.id
    $riwayat_where_sql
";

$q_hitung_riwayat = mysqli_query($conn, "SELECT COUNT(*) AS total $riwayat_base");
$total_riwayat = (int)mysqli_fetch_assoc($q_hitung_riwayat)['total'];
$total_halaman_riwayat = max(1, (int)ceil($total_riwayat / $per_halaman_riwayat));
$riwayat_halaman = min($riwayat_halaman, $total_halaman_riwayat);
$offset_riwayat = ($riwayat_halaman - 1) * $per_halaman_riwayat;

$q_riwayat = mysqli_query($conn, "
    SELECT pk.*, s.nama as nama_siswa, s.kelas_id AS kelas_id, k.nama_kelas, kb.nama_kegiatan, kb.poin, u.nama as nama_guru
    $riwayat_base
    ORDER BY pk.tanggal DESC, pk.id DESC
    LIMIT $offset_riwayat, $per_halaman_riwayat
");
$riwayat_rows = [];
while ($q_riwayat && ($row = mysqli_fetch_assoc($q_riwayat))) {
    $riwayat_rows[] = $row;
}

$riwayat_params = [
    'riwayat_cari' => $riwayat_cari,
    'riwayat_kelas' => $riwayat_kelas,
    'riwayat_kegiatan' => $riwayat_kegiatan,
];

if (isset($_GET['ajax']) && $_GET['ajax'] === 'riwayat') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_riwayat($riwayat_rows, $user_id, $user['role'], $wali_kelas_ids),
        'info' => info_hasil_kompensasi($total_riwayat, $offset_riwayat, count($riwayat_rows), 'catatan'),
        'halaman' => paginasi_kompensasi($riwayat_halaman, $total_halaman_riwayat, $riwayat_params, 'riwayat_halaman', 'riwayat')
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kompensasi & Pembinaan - SMKN 7 Batam</title>
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        .ts-control { border-radius: 0.5rem; padding: 0.625rem 0.75rem; border-color: #e5e7eb; font-size: 0.875rem; background-color: #f9fafb; }
        .ts-control.focus { border-color: #10B981; box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.2); }
        /* Pastikan z-index sangat tinggi agar tidak tenggelam di dalam modal wali kelas */
        .ts-dropdown { z-index: 1000 !important; }
    </style>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="autocomplete.js" defer></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#f8fafc] min-h-screen flex flex-col">

    <header class="flex items-center justify-between px-6 py-4 bg-white border-b border-gray-200 z-10 shrink-0">
        <button id="sidebarBtn" class="md:hidden flex items-center justify-center w-11 h-11 rounded-xl border border-gray-200 text-[#1e3a5f] shrink-0" aria-expanded="false" aria-controls="portalSidebar" aria-label="Buka menu navigasi">
            <i class="bi bi-list text-2xl" aria-hidden="true"></i>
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
            
            <!-- TUGAS PEMBINAAN KHUSUS WALI KELAS -->
            <?php if ($user['role'] === 'guru' && $total_tugas > 0): ?>
                <div class="bg-white border border-[#fee2e2] rounded-xl shadow-sm mb-8 overflow-hidden">
                    <div class="px-6 py-5 border-b border-[#fef2f2] bg-[#fef2f2]/70">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-rose-100 text-rose-600">
                                    <i class="bi bi-exclamation-triangle text-lg" aria-hidden="true"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-[#991b1b]">Tugas Pembinaan (Khusus Wali Kelas)</h3>
                                    <p class="text-sm text-rose-700/80 mt-0.5">Siswa di kelas Anda membutuhkan tindak lanjut dan pembinaan.</p>
                                </div>
                            </div>
                            <a href="pembinaan.php" class="shrink-0 inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                <i class="bi bi-eye text-sm" aria-hidden="true"></i>
                                Pantau Progres
                            </a>
                        </div>
                    </div>

                    <div class="px-6 py-3 border-b border-[#fef2f2]">
                        <p class="text-xs text-gray-500" role="status"><?= e(info_hasil_kompensasi($total_tugas, $offset_tugas, count($tugas_rows), 'tugas')) ?></p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 p-6">
                        <?= render_kartu_tugas($tugas_rows) ?>
                    </div>
                    <div id="halamanTugas" class="px-6 pb-5">
                        <?= paginasi_kompensasi($tugas_halaman, $total_halaman_tugas, $tugas_params, 'tugas_halaman', 'tugas') ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
                <div>
                    <h2 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#102a43] mb-1">Kompensasi Pengurangan Poin (PLH)</h2>
                    <p class="text-sm text-[#52606d]">Catat prestasi, tugas hukuman (PLH), atau kebaikan siswa untuk mengurangi total poin pelanggaran.</p>
                </div>
                <?php if ($boleh_catat): ?>
                <button type="button" data-form-open="kebaikan" class="inline-flex items-center gap-2 rounded-lg bg-[#102a43] px-4 py-2.5 text-sm font-medium text-white transition-colors hover:bg-[#1a365d]">
                    <i class="bi bi-plus-circle text-lg" aria-hidden="true"></i>
                    Catat Kompensasi Bebas
                </button>
                <?php endif; ?>
            </div>

            <?php if ($boleh_catat): ?>
            <?php form_modal_start('kebaikan', 'Form Pencatatan Kompensasi', 'Catat prestasi, PLH, atau kebaikan siswa.'); ?>
                    <form method="POST" action="">
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Siswa</label>
                            <?php if ($user['role'] === 'guru' && $wali_kelas_in !== ''): ?>
                                <p class="text-[11px] text-gray-500 mb-1.5">Hanya siswa kelas binaan Anda.</p>
                            <?php endif; ?>
                            <select id="pilih_siswa" name="siswa_id" required class="w-full">
                                <option value="">-- Cari / Pilih Siswa --</option>
                                <?php while($s = mysqli_fetch_assoc($siswa_result)): ?>
                                    <option value="<?= $s['id'] ?>"><?= e($s['nama_kelas']) ?> - <?= e($s['nama']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Jenis Kegiatan / PLH</label>
                            <select id="pilih_kebaikan" name="kebaikan_id" required class="w-full">
                                <option value="">-- Pilih Jenis Kegiatan --</option>
                                <?php 
                                mysqli_data_seek($kebaikan_result, 0);
                                while($k = mysqli_fetch_assoc($kebaikan_result)): 
                                ?>
                                    <option value="<?= $k['id'] ?>"><?= e($k['nama_kegiatan']) ?> (Minus <?= $k['poin'] ?> Poin)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Kegiatan</label>
                            <input type="date" name="tanggal" required value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#10B981] focus:outline-none bg-gray-50 text-sm">
                        </div>

                        <div class="mb-6">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan / Keterangan (Opsional)</label>
                            <textarea name="keterangan" rows="2" class="w-full px-3 py-2.5 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#10B981] focus:outline-none bg-gray-50 text-sm" placeholder="Contoh: Menjadi petugas upacara hari pahlawan"></textarea>
                        </div>

                    <div class="flex gap-2">
                        <button type="button" data-form-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                        <button type="submit" name="simpan_kebaikan" class="flex-1 bg-[#10B981] hover:bg-[#059669] text-white font-bold py-2.5 rounded-xl transition text-sm shadow-sm min-h-[48px]">
                            Simpan Kompensasi
                        </button>
                    </div>
                    </form>
            <?php form_modal_end(); ?>
            <?php endif; ?>

                <!-- Tabel Riwayat Kebaikan -->
                <!-- Tabel Riwayat Kebaikan -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
                        <h3 class="text-lg font-bold text-[#1e3a8a]">Riwayat Kompensasi Poin</h3>
                        <p id="infoRiwayat" class="text-xs text-gray-500" role="status"><?= e(info_hasil_kompensasi($total_riwayat, $offset_riwayat, count($riwayat_rows), 'catatan')) ?></p>
                    </div>

                    <form method="GET" action="" id="filterRiwayatForm" class="flex flex-col gap-2 mb-4" role="search">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative flex-1 min-w-[200px]">
                                <i class="bi bi-search text-sm text-gray-400 absolute left-3 top-3.5 pointer-events-none" aria-hidden="true"></i>
                                <input type="text" id="riwayatCari" name="riwayat_cari" value="<?= e($riwayat_cari) ?>" placeholder="Cari siswa, NIS, atau keterangan..." autocomplete="off" aria-label="Cari riwayat kompensasi" class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                            </div>
                            <button type="button" id="tombolFilterRiwayat" aria-expanded="false" aria-controls="panelFilterRiwayat" class="inline-flex items-center gap-2 min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-[#1e3a5f] hover:bg-gray-50">
                                <span id="labelFilterRiwayat">Filter</span>
                            </button>
                            <button type="button" id="resetRiwayat" class="min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-red-500 hover:bg-red-50">Reset</button>
                        </div>
                        <div id="panelFilterRiwayat" hidden>
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="relative min-w-[180px] flex-1">
                                    <input type="text" id="filterKelasRiwayat" name="riwayat_kelas" data-autocomplete="daftarKelasRiwayat" data-semua="Semua Kelas" value="<?= e($riwayat_kelas) ?>" placeholder="Kelas (ketik/cari)" autocomplete="off" aria-label="Filter kelas riwayat" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarKelasRiwayat" hidden>
                                        <?php foreach ($semua_kelas as $kk): ?>
                                            <option value="<?= e($kk['nama_kelas']) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="relative min-w-[180px] flex-1">
                                    <input type="text" id="filterKegiatanRiwayat" name="riwayat_kegiatan" data-autocomplete="daftarKegiatanRiwayat" data-semua="Semua Kegiatan" value="<?= e($riwayat_kegiatan) ?>" placeholder="Kegiatan (ketik/cari)" autocomplete="off" aria-label="Filter kegiatan riwayat" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                    <datalist id="daftarKegiatanRiwayat" hidden>
                                        <?php foreach ($semua_kegiatan as $kb): ?>
                                            <option value="<?= e($kb['nama_kegiatan']) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                            </div>
                        </div>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] font-bold tracking-wider rounded-lg border-b border-gray-100">
                                <tr>
                                    <th class="px-4 py-3">Tanggal</th>
                                    <th class="px-4 py-3">Siswa</th>
                                    <th class="px-4 py-3">Kegiatan / Prestasi</th>
                                    <th class="px-4 py-3">Dicatat Oleh</th>
                                    <th class="px-4 py-3 text-center">Pengurangan</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="barisRiwayat" class="divide-y divide-gray-100">
                                <?= render_baris_riwayat($riwayat_rows, $user_id, $user['role'], $wali_kelas_ids) ?>
                            </tbody>
                        </table>
                    </div>
                    <div id="halamanRiwayat">
                        <?= paginasi_kompensasi($riwayat_halaman, $total_halaman_riwayat, $riwayat_params, 'riwayat_halaman', 'riwayat') ?>
                    </div>
                </div>
        </main>
    </div>

    <!-- MODAL KHUSUS EKSEKUSI PEMBINAAN WALI KELAS -->
    <div id="modalPembinaan" class="fixed inset-0 z-[100] hidden items-center justify-center p-4" role="dialog" aria-modal="true">
        <div class="absolute inset-0 bg-[#0f2337]/50" onclick="tutupFormPembinaan()"></div>
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 overflow-y-auto">
            <div class="flex items-start justify-between mb-4 border-b pb-3">
                <div>
                    <h3 class="text-lg font-bold text-red-700">Tindak Lanjut Pembinaan</h3>
                    <p class="text-xs text-gray-500" id="teksInfoPembinaan">Memproses pelanggaran siswa.</p>
                </div>
                <button type="button" onclick="tutupFormPembinaan()" class="text-gray-400 hover:text-gray-700 text-2xl leading-none">&times;</button>
            </div>
            
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="id_pencatatan" id="inputIdPencatatan">
                <input type="hidden" name="siswa_id_bina" id="inputIdSiswaBina">
                <input type="hidden" name="csrf" value="<?= e($bina_csrf) ?>">
                
                <!-- Ganti Dropdown dengan ID khusus agar bisa dikenali TomSelect -->
                <div class="mb-5 border-b pb-5">
                    <label class="block text-xs font-semibold text-gray-700 mb-2">Tugas Kompensasi / Kegiatan PLH</label>
                    <select id="pilih_kebaikan_bina" name="kebaikan_id_bina" required class="w-full">
                        <option value="">-- Cari / Pilih Kegiatan Menebus Poin --</option>
                        <?php 
                        mysqli_data_seek($kebaikan_result, 0);
                        while($k = mysqli_fetch_assoc($kebaikan_result)): 
                        ?>
                            <option value="<?= $k['id'] ?>"><?= e($k['nama_kegiatan']) ?> (Minus <?= $k['poin'] ?> Poin)</option>
                        <?php endwhile; ?>
                    </select>
                    <p class="text-[10px] text-gray-400 mt-2">Poin belum dikurangi. Siswa mengisi progres, lalu Anda menyetujui atau menolaknya di halaman Pembinaan.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
                    <div>
                        <label for="inputLamaHari" class="block text-xs font-semibold text-gray-700 mb-1">Lama Pembinaan</label>
                        <div class="relative">
                            <input type="number" id="inputLamaHari" name="lama_hari" min="1" max="30" value="1" required class="w-full px-3 py-2 pr-12 rounded-lg border border-gray-200 focus:ring-2 focus:ring-red-500 focus:outline-none bg-gray-50 text-sm">
                            <span class="absolute right-3 top-2.5 text-xs text-gray-400">hari</span>
                        </div>
                    </div>
                    <div>
                        <label for="inputTanggalMulai" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Mulai</label>
                        <input type="date" id="inputTanggalMulai" name="tanggal_mulai" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-red-500 focus:outline-none bg-gray-50 text-sm">
                    </div>
                    <div>
                        <label for="inputTanggalSelesai" class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Selesai</label>
                        <input type="date" id="inputTanggalSelesai" name="tanggal_selesai" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-red-500 focus:outline-none bg-gray-50 text-sm">
                    </div>
                </div>
                <p class="text-[10px] text-gray-400 -mt-2 mb-4">Tanggal tidak boleh lampau. Siswa mengirim satu progres per hari selama rentang tersebut.</p>

                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Instruksi Pembinaan</label>
                    <textarea name="catatan_wali_kelas" required rows="2" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-red-500 focus:outline-none bg-gray-50 text-sm" placeholder="Contoh: Setiap hari membersihkan musala dan melaporkan hasilnya."></textarea>
                </div>

                <div class="mb-6">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Foto dari Wali Kelas (Opsional)</label>
                    <input type="file" name="dokumentasi" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-red-50 file:text-red-700 hover:file:bg-red-100">
                    <p class="text-[10px] text-gray-400 mt-1">Format: JPG, PNG, atau PDF (Misal foto siswa saat PLH atau surat perjanjian).</p>
                </div>

                <div class="flex gap-2">
                    <button type="button" onclick="tutupFormPembinaan()" class="flex-1 border border-gray-200 text-gray-600 font-bold py-2 rounded-xl text-sm">Batal</button>
                    <button type="submit" name="simpan_pembinaan" class="flex-1 bg-red-600 hover:bg-red-700 text-white font-bold py-2 rounded-xl transition text-sm">
                        Tetapkan Pembinaan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        function siapkanTomSelect() {
            if (!window.TomSelect || siapkanTomSelect.sudah) return;
            siapkanTomSelect.sudah = true;
            var opsi = { create: false, dropdownParent: 'body', sortField: { field: "text", direction: "asc" } };
            if (document.getElementById('pilih_siswa')) new TomSelect("#pilih_siswa", opsi);
            if (document.getElementById('pilih_kebaikan')) new TomSelect("#pilih_kebaikan", opsi);
        }
        var bukaFormAsli = window.bukaForm;
        window.bukaForm = function (kunci) {
            if (bukaFormAsli) bukaFormAsli(kunci);
            if (kunci === 'kebaikan') siapkanTomSelect();
        };

        // Fungsi khusus buka form pembinaan Wali Kelas
        function bukaFormPembinaan(idCatatan, siswaId, namaSiswa, jenisPelanggaran) {
            document.getElementById('inputIdPencatatan').value = idCatatan;
            document.getElementById('inputIdSiswaBina').value = siswaId;
            document.getElementById('teksInfoPembinaan').innerHTML = 'Siswa: <b>' + namaSiswa + '</b><br>Kasus: ' + jenisPelanggaran;

            var sekarang = new Date();
            var hariIni = sekarang.getFullYear() + '-' + String(sekarang.getMonth() + 1).padStart(2, '0') + '-' + String(sekarang.getDate()).padStart(2, '0');
            var mulai = document.getElementById('inputTanggalMulai');
            var selesai = document.getElementById('inputTanggalSelesai');
            var lama = document.getElementById('inputLamaHari');

            function formatTanggal(tanggal) {
                return tanggal.getFullYear() + '-' + String(tanggal.getMonth() + 1).padStart(2, '0') + '-' + String(tanggal.getDate()).padStart(2, '0');
            }

            function batasSelesai() {
                if (!mulai || !selesai || !lama || !mulai.value) return;
                var jumlah = parseInt(lama.value, 10);
                if (!jumlah || jumlah < 1) jumlah = 1;
                var tanggal = new Date(mulai.value + 'T00:00:00');
                tanggal.setDate(tanggal.getDate() + jumlah);
                var batas = formatTanggal(tanggal);
                selesai.min = batas;
                if (!selesai.value || selesai.value < batas) selesai.value = batas;
            }

            if (mulai) { mulai.min = hariIni; mulai.value = hariIni; }
            if (selesai) selesai.min = hariIni;
            if (lama) lama.value = 1;
            batasSelesai();

            if (mulai && selesai && lama && !mulai.dataset.terikat) {
                mulai.dataset.terikat = '1';
                mulai.addEventListener('change', batasSelesai);
                lama.addEventListener('change', batasSelesai);
            }

            if (!window.tsBina && window.TomSelect && document.getElementById('pilih_kebaikan_bina')) {
                window.tsBina = new TomSelect("#pilih_kebaikan_bina", {
                    create: false,
                    dropdownParent: 'body',
                    sortField: { field: "text", direction: "asc" }
                });
            }
            if (window.tsBina) window.tsBina.clear();

            const modal = document.getElementById('modalPembinaan');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function tutupFormPembinaan() {
            const modal = document.getElementById('modalPembinaan');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>
    <script>
    (function () {
        function pasangFilter(cfg) {
            var form = document.getElementById(cfg.form);
            var input = document.getElementById(cfg.input);
            var panel = document.getElementById(cfg.panel);
            var tombol = document.getElementById(cfg.tombol);
            var label = document.getElementById(cfg.label);
            var reset = document.getElementById(cfg.reset);
            var target = document.getElementById(cfg.target);
            var info = document.getElementById(cfg.info);
            var area = document.getElementById(cfg.area);
            var ekstra = (cfg.filters || []).map(function (id) {
                return document.getElementById(id);
            }).filter(Boolean);

            if (!form || !input || !target) return;

            var timer = null;
            var urutan = 0;

            function setPanel(buka) {
                if (!panel || !tombol) return;
                if (buka) panel.removeAttribute('hidden');
                else panel.setAttribute('hidden', '');
                tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
                if (label) label.textContent = buka ? 'Tutup Filter' : 'Filter';
            }

            if (tombol && panel) {
                tombol.addEventListener('click', function () {
                    var buka = panel.hasAttribute('hidden');
                    setPanel(buka);
                    if (buka && ekstra.length) ekstra[0].focus();
                });
                if (ektraAda()) setPanel(true);
            }

            function ektraAda() {
                return ekstra.some(function (el) { return el.value.trim() !== ''; });
            }

            function muatUlang() {
                var nomor = ++urutan;
                var nilai = input.value.trim();
                var params = new URLSearchParams();
                params.set('ajax', cfg.ajax);
                params.set(cfg.cari, nilai);
                ekstra.forEach(function (el) { params.set(el.name, el.value.trim()); });
                params.set(cfg.halaman, '1');

                fetch('catat_kebaikan.php?' + params.toString(), { credentials: 'same-origin' })
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (data) {
                        if (!data || nomor !== urutan) return;
                        document.body.click();
                        target.innerHTML = data.baris;
                        if (info) info.textContent = data.info;
                        if (area) area.innerHTML = data.halaman;

                        var url = new URL(window.location.href);
                        url.searchParams.set(cfg.cari, nilai);
                        ekstra.forEach(function (el) { url.searchParams.set(el.name, el.value.trim()); });
                        url.searchParams.delete(cfg.halaman);
                        url.searchParams.delete('ajax');
                        history.replaceState(null, '', url);
                    })
                    .catch(function () {});
            }

            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(muatUlang, 180);
            });

            ekstra.forEach(function (el) {
                el.addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(muatUlang, 180);
                });
                el.addEventListener('change', muatUlang);
            });

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                clearTimeout(timer);
                muatUlang();
            });

            if (reset) {
                reset.addEventListener('click', function () {
                    input.value = '';
                    ekstra.forEach(function (el) { el.value = ''; });
                    muatUlang();
                });
            }
        }

        pasangFilter({
            form: 'filterRiwayatForm',
            input: 'riwayatCari',
            panel: 'panelFilterRiwayat',
            tombol: 'tombolFilterRiwayat',
            label: 'labelFilterRiwayat',
            reset: 'resetRiwayat',
            target: 'barisRiwayat',
            info: 'infoRiwayat',
            area: 'halamanRiwayat',
            ajax: 'riwayat',
            cari: 'riwayat_cari',
            halaman: 'riwayat_halaman',
            filters: ['filterKelasRiwayat', 'filterKegiatanRiwayat']
        });
    })();
    </script>
    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>
<?php if (!empty($_SESSION['_flash'])): ?>
<script>
(function () {
    var items = <?php echo json_encode(array_values($_SESSION['_flash']), JSON_UNESCAPED_UNICODE); ?>;
    items.forEach(function (it) { if (window.showToast) showToast(it.msg, it.type); });
})();
</script>
<?php unset($_SESSION['_flash']); ?>
<?php endif; ?>
</body>
</html>
