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

// Ambil data user untuk Header (Top Bar)
$user_id = (int)$_SESSION['user_id'];
$user_query = mysqli_query($conn, "SELECT id, nama, role, status FROM users WHERE id = $user_id");
$user = mysqli_fetch_assoc($user_query);

if (!$user || $user['status'] !== 'aktif' || !in_array($user['role'], ['admin', 'guru'])) {
    $pesanAkses = "Akses ditolak. Hanya guru atau admin yang bisa mengelola data siswa.";
    include 'akses_ditolak.php';
    exit;
}

$is_staff = true;

semester_tolak_ubah($conn, 'data_siswa.php', 'Data siswa');

// 0. PROSES IMPORT SISWA DARI EXCEL / CSV
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_siswa'])) {
    require_once 'import_siswa.php';
    try {
        $_SESSION['import_siswa_hasil'] = import_siswa_dari_upload($conn, $_FILES['file_import'] ?? []);
    } catch (mysqli_sql_exception $ex) {
        error_log('Import siswa gagal di database: ' . $ex->getMessage());
        flash('error', 'Import gagal karena kesalahan database. Coba lagi.');
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
    } catch (Throwable $ex) {
        error_log('Import siswa gagal: ' . $ex->getMessage());
        flash('error', 'Import gagal karena kesalahan server. Coba lagi.');
    }
    header("Location: data_siswa.php");
    exit;
}

// 1. PROSES TAMBAH SISWA & OTOMATIS BUAT AKUN DEFAULT
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah'])) {
    $nis = mysqli_real_escape_string($conn, trim($_POST['nis'] ?? ''));
    $nisn = mysqli_real_escape_string($conn, trim($_POST['nisn'] ?? ''));
    $nama = mysqli_real_escape_string($conn, $_POST['nama']);
    $jk = mysqli_real_escape_string($conn, $_POST['jenis_kelamin']);
    $kelas_id = (int)$_POST['kelas_id'];
    $alamat = mysqli_real_escape_string($conn, $_POST['alamat']);
    $no_hp = mysqli_real_escape_string($conn, $_POST['no_hp']);
    $status = $_POST['status'] ?? 'aktif';
    if (!in_array($status, ['aktif', 'nonaktif', 'lulus'], true)) {
        $status = 'aktif';
    }

    // Tolak data yang sudah terdaftar: cek NIS dan NISN dulu sebelum menyimpan
    $q_dup_nis = mysqli_query($conn, "SELECT id FROM siswa WHERE nis = '$nis'");
    if ($q_dup_nis && mysqli_num_rows($q_dup_nis) > 0) {
        flash('error', 'NIS tersebut sudah terdaftar di data siswa. Data tidak disimpan.');
        header("Location: data_siswa.php");
        exit;
    }
    if ($nisn !== '') {
        $q_dup_nisn = mysqli_query($conn, "SELECT id FROM siswa WHERE nisn = '$nisn'");
        if ($q_dup_nisn && mysqli_num_rows($q_dup_nisn) > 0) {
            flash('error', 'NISN tersebut sudah terdaftar di data siswa. Data tidak disimpan.');
            header("Location: data_siswa.php");
            exit;
        }
    }

    $nisn_sql = ($nisn === '') ? "NULL" : "'$nisn'";
    $query = "INSERT INTO siswa (nis, NISN, nama, jenis_kelamin, kelas_id, alamat, no_hp, status) 
              VALUES ('$nis', $nisn_sql, '$nama', '$jk', $kelas_id, '$alamat', '$no_hp', '$status')";
    
    if(mysqli_query($conn, $query)) {
        // Otomatis buatkan akun default jika NISN diisi
        if ($nisn !== '') {
            mysqli_query($conn, "INSERT IGNORE INTO users (nama, NISN, password, role) VALUES ('$nama', '$nisn', '123456', 'siswa')");
            mysqli_query($conn, "UPDATE users SET no_hp = '$no_hp', alamat = '$alamat' WHERE NISN = '$nisn'");
        }
        flash('success', 'Siswa dan akun login default berhasil ditambahkan!');
    } else {
        flash('error', 'Gagal menyimpan! Error: ' . mysqli_error($conn));
    }
    header("Location: data_siswa.php");
    exit;
}

// 2. PROSES MENYAMBUNGKAN/MENAUTKAN AKUN
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hubungkan_akun'])) {
    $id_user = (int)$_POST['id_user'];
    $nisn_siswa = mysqli_real_escape_string($conn, $_POST['nisn_siswa']);

    if ($id_user <= 0) {
        flash('error', 'Pilih akun terlebih dahulu!');
        header("Location: data_siswa.php");
        exit;
    }

    // Tolak akun yang sudah ditautkan ke siswa lain
    $cek_akun = mysqli_fetch_assoc(mysqli_query($conn, "SELECT NISN FROM users WHERE id = $id_user"));
    if (!$cek_akun) {
        flash('error', 'Akun tidak ditemukan!');
        header("Location: data_siswa.php");
        exit;
    }
    if (!empty($cek_akun['NISN'])) {
        flash('error', 'Akun tersebut sudah ditautkan ke siswa lain!');
        header("Location: data_siswa.php");
        exit;
    }

    // Update NISN di tabel users untuk menautkannya ke data siswa
    mysqli_query($conn, "UPDATE users SET NISN = '$nisn_siswa' WHERE id = $id_user");

    flash('success', 'Akun berhasil disambungkan!');
    header("Location: data_siswa.php");
    exit;
}

// 3. PROSES HAPUS SISWA 
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    
    // a. Ambil NISN siswa sebelum dihapus untuk memutuskan tautan akun
    $q_nisn = mysqli_query($conn, "SELECT nisn FROM siswa WHERE id = $id_hapus");
    if ($d_nisn = mysqli_fetch_assoc($q_nisn)) {
        $nisn_hapus = (string)$d_nisn['nisn'];
        if ($nisn_hapus !== '') {
            $nisn_esc = mysqli_real_escape_string($conn, $nisn_hapus);
            $akun = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM users WHERE NISN = '$nisn_esc' LIMIT 1"));
            if ($akun) {
                $id_akun = (int)$akun['id'];
                $nisn_nonaktif = 'nonaktif-' . $id_akun;
                mysqli_query($conn, "UPDATE users SET NISN = '$nisn_nonaktif', status = 'nonaktif' WHERE id = $id_akun");
            }
        }
    }

    // b. Hapus semua riwayat di tabel anak HANYA menggunakan nama tabel yang benar
    mysqli_query($conn, "DELETE FROM pencatatan_poin WHERE siswa_id = $id_hapus");
    
    // c. Baru hapus data utama di tabel siswa
    mysqli_query($conn, "DELETE FROM siswa WHERE id = $id_hapus");

    flash('success', 'Data siswa beserta riwayatnya berhasil dihapus!');
    header("Location: data_siswa.php");
    exit;
}

// 4. PROSES EDIT SISWA
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_siswa'])) {
    $id_edit = (int)$_POST['id'];
    $lama = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, nis, nisn FROM siswa WHERE id = $id_edit"));
    if (!$lama) {
        flash('error', 'Data siswa tidak ditemukan!');
        header("Location: data_siswa.php");
        exit;
    }

    $nis   = trim($_POST['nis'] ?? '');
    $nisn  = trim($_POST['nisn'] ?? '');
    $nama  = trim($_POST['nama'] ?? '');
    $jk    = $_POST['jenis_kelamin'] ?? '';
    $kelas_id = (int)($_POST['kelas_id'] ?? 0);
    $alamat = trim($_POST['alamat'] ?? '');
    $no_hp  = trim($_POST['no_hp'] ?? '');
    $status = $_POST['status'] ?? '';

    if ($nis === '' || $nama === '') {
        flash('error', 'NIS dan nama wajib diisi!');
        header("Location: data_siswa.php");
        exit;
    }
    if (!in_array($jk, ['L', 'P'], true) || $kelas_id <= 0) {
        flash('error', 'Jenis kelamin dan kelas harus dipilih!');
        header("Location: data_siswa.php");
        exit;
    }
    if (!in_array($status, ['aktif', 'nonaktif', 'lulus'], true)) {
        flash('error', 'Status siswa tidak valid!');
        header("Location: data_siswa.php");
        exit;
    }

    $nis_esc   = mysqli_real_escape_string($conn, $nis);
    $nisn_esc  = mysqli_real_escape_string($conn, $nisn);
    $nama_esc  = mysqli_real_escape_string($conn, $nama);
    $alamat_esc = mysqli_real_escape_string($conn, $alamat);
    $no_hp_esc = mysqli_real_escape_string($conn, $no_hp);

    // NIS unik kecuali milik siswa ini sendiri
    $q_dup = mysqli_query($conn, "SELECT id FROM siswa WHERE nis = '$nis_esc' AND id <> $id_edit");
    if (mysqli_num_rows($q_dup) > 0) {
        flash('error', 'NIS tersebut sudah dipakai siswa lain!');
        header("Location: data_siswa.php");
        exit;
    }

    // NISN baru tidak boleh menabrak NISN siswa lain atau akun lain
    $nisn_berubah = ($nisn !== '' && $nisn !== (string)$lama['nisn']);
    if ($nisn_berubah) {
        $q_s = mysqli_query($conn, "SELECT id FROM siswa WHERE nisn = '$nisn_esc' AND id <> $id_edit");
        if (mysqli_num_rows($q_s) > 0) {
            flash('error', 'NISN tersebut sudah dipakai siswa lain!');
            header("Location: data_siswa.php");
            exit;
        }
        $q_u = mysqli_query($conn, "SELECT id FROM users WHERE NISN = '$nisn_esc'");
        if (mysqli_num_rows($q_u) > 0) {
            flash('error', 'NISN tersebut sudah terhubung ke akun lain!');
            header("Location: data_siswa.php");
            exit;
        }
    }

    $nisn_sql = ($nisn === '') ? "NULL" : "'$nisn_esc'";
    $ok = mysqli_query($conn, "UPDATE siswa SET nis = '$nis_esc', nisn = $nisn_sql, nama = '$nama_esc',
                jenis_kelamin = '$jk', kelas_id = $kelas_id, alamat = '$alamat_esc', no_hp = '$no_hp_esc',
                status = '$status'
                WHERE id = $id_edit");
    if (!$ok) {
        flash('error', 'Gagal memperbarui! Error: ' . mysqli_error($conn));
        header("Location: data_siswa.php");
        exit;
    }

    // Rapikan tautan akun login bila NISN berubah, dikosongkan, atau nama diganti
    $nisn_lama = (string)$lama['nisn'];
    if ($nisn_lama !== '') {
        $lama_esc = mysqli_real_escape_string($conn, $nisn_lama);
        if ($nisn !== $nisn_lama) {
            if ($nisn === '') {
                $akun_lama = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM users WHERE NISN = '$lama_esc' LIMIT 1"));
                if ($akun_lama) {
                    $id_akun_lama = (int)$akun_lama['id'];
                    $nisn_nonaktif = 'nonaktif-' . $id_akun_lama;
                    mysqli_query($conn, "UPDATE users SET NISN = '$nisn_nonaktif', status = 'nonaktif' WHERE id = $id_akun_lama");
                }
            } else {
                mysqli_query($conn, "UPDATE users SET NISN = '$nisn_esc' WHERE NISN = '$lama_esc'");
            }
        }
        if ($nisn !== '') {
            mysqli_query($conn, "UPDATE users SET nama = '$nama_esc' WHERE NISN = '$nisn_esc' AND role = 'siswa'");
        }
    }

    mysqli_query($conn, "
        UPDATE users SET no_hp = '$no_hp_esc', alamat = '$alamat_esc'
        WHERE id IN (SELECT user_id FROM siswa WHERE id = $id_edit AND user_id IS NOT NULL)
           OR ('$nisn_esc' <> '' AND NISN = '$nisn_esc')
    ");

    flash('success', 'Data siswa berhasil diperbarui!');
    header("Location: data_siswa.php");
    exit;
}

// 5. PROSES AKTIF / NONAKTIFKAN AKUN SISWA
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['akun_status'])) {
    $id_akun = (int)$_POST['id_akun'];
    $akun = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, nama, status FROM users WHERE id = $id_akun AND role = 'siswa'"));
    if (!$akun) {
        flash('error', 'Akun siswa tidak ditemukan!');
        header("Location: data_siswa.php");
        exit;
    }
    $baru = ($akun['status'] === 'aktif') ? 'nonaktif' : 'aktif';
    mysqli_query($conn, "UPDATE users SET status = '$baru' WHERE id = $id_akun");
    flash('success', $baru === 'aktif'
        ? 'Akun login "' . $akun['nama'] . '" berhasil diaktifkan!'
        : 'Akun login "' . $akun['nama'] . '" berhasil dinonaktifkan!');
    header("Location: data_siswa.php");
    exit;
}

// Ambil data kelas lengkap untuk filter form pakai JavaScript
$kelas_result = mysqli_query($conn, "SELECT id, nama_kelas, jurusan_id FROM kelas ORDER BY nama_kelas ASC");
$semua_kelas = [];
while($k = mysqli_fetch_assoc($kelas_result)) {
    $semua_kelas[] = $k;
}

// Ambil data jurusan untuk filter tabel dan form
$jurusan_filter_query = mysqli_query($conn, "SELECT id, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC");
$semua_jurusan = [];
while ($jf = mysqli_fetch_assoc($jurusan_filter_query)) {
    $semua_jurusan[] = $jf;
}

// Filter: pencarian nama/NIS/NISN, jurusan, kelas, status, dan pagination
$per_halaman = 10;

$cari = isset($_GET['cari']) ? trim((string)$_GET['cari']) : '';
$cari_like = mysqli_real_escape_string($conn, $cari);
$filter_jurusan = isset($_GET['jurusan']) ? trim((string)$_GET['jurusan']) : '';
$filter_kelas = isset($_GET['kelas']) ? trim((string)$_GET['kelas']) : '';
$filter_status_input = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

$status_map = [
    'aktif' => 'aktif', 'Aktif' => 'aktif',
    'nonaktif' => 'nonaktif', 'Nonaktif' => 'nonaktif',
    'lulus' => 'lulus', 'Lulus' => 'lulus'
];
$filter_status = $status_map[$filter_status_input] ?? '';
$halaman = isset($_GET['halaman']) ? max(1, (int)$_GET['halaman']) : 1;

$semester = semester_pilihan($conn);
$kondisi_semester = semester_siswa_kondisi($conn, $semester, 's.id');

$where = [];
if ($kondisi_semester !== '') {
    $where[] = $kondisi_semester;
}
if ($cari !== '') {
    $where[] = "(s.nama LIKE '%$cari_like%' OR s.nis LIKE '%$cari_like%' OR s.nisn LIKE '%$cari_like%')";
}
if ($filter_jurusan !== '') {
    $jurusan_like = mysqli_real_escape_string($conn, $filter_jurusan);
    $where[] = "j.nama_jurusan LIKE '%$jurusan_like%'";
}
if ($filter_kelas !== '') {
    $kelas_like = mysqli_real_escape_string($conn, $filter_kelas);
    $where[] = "k.nama_kelas LIKE '%$kelas_like%'";
}
if ($filter_status !== '') {
    $where[] = "s.status = '$filter_status'";
}
$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Ambil SEMUA daftar akun siswa agar bisa dipaksa tautkan jika ada kesalahan input
$unlinked_users_query = mysqli_query($conn, "SELECT id, nama, NISN FROM users WHERE role = 'siswa'");
$unlinked_users = [];
while($u = mysqli_fetch_assoc($unlinked_users_query)) {
    $unlinked_users[] = $u;
}

// Ambil data siswa sesuai filter, dibatasi 10 baris per halaman
$base_siswa = "
    FROM siswa s
    LEFT JOIN kelas k ON s.kelas_id = k.id
    LEFT JOIN jurusan j ON k.jurusan_id = j.id
    LEFT JOIN users u ON s.nisn = u.NISN
    $where_sql
";

$hitungan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total $base_siswa"));
$total_data = (int)$hitungan['total'];
$total_halaman = max(1, (int)ceil($total_data / $per_halaman));
$halaman = min($halaman, $total_halaman);
$offset = ($halaman - 1) * $per_halaman;

$siswa_result = mysqli_query($conn, "
    SELECT s.id, s.nis, s.nisn, s.nama, s.jenis_kelamin, s.no_hp, s.alamat, s.kelas_id, k.jurusan_id, k.nama_kelas, j.nama_jurusan, s.status, u.id as id_akun, u.status as status_akun
    $base_siswa
    ORDER BY j.nama_jurusan ASC, k.nama_kelas ASC, s.nama ASC
    LIMIT $offset, $per_halaman
");

$rows_siswa = [];
while ($row = mysqli_fetch_assoc($siswa_result)) {
    $rows_siswa[] = $row;
}

$filter_aktif = ($cari !== '' || $filter_jurusan !== '' || $filter_kelas !== '' || $filter_status_input !== '' || $semester['kunci'] !== semester_aktif()['kunci']);
$base_params = [
    'cari' => $cari,
    'jurusan' => $filter_jurusan,
    'kelas' => $filter_kelas,
    'status' => $filter_status_input,
    'semester' => $semester['kunci']
];

function info_hasil_siswa($total, $offset, $ditampilkan)
{
    if ($total === 0) {
        return 'Tidak ada siswa ditemukan.';
    }
    return 'Menampilkan ' . ($offset + 1) . '–' . ($offset + $ditampilkan) . ' dari ' . $total . ' siswa';
}

function render_halaman_siswa($halaman, $total_halaman, $params)
{
    if ($total_halaman <= 1) {
        return '';
    }

    $mulai = max(1, $halaman - 2);
    $selesai = min($total_halaman, $mulai + 4);
    $mulai = max(1, $selesai - 4);

    $href = function ($n) use ($params) {
        return e('?' . http_build_query(array_merge($params, ['halaman' => $n])));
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

function render_baris_siswa($rows)
{
    if (empty($rows)) {
        return '<tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">Tidak ada data siswa yang cocok.</td></tr>';
    }

    ob_start();
    foreach ($rows as $row): ?>
        <tr class="hover:bg-blue-50/50 transition">
            <td class="px-4 py-3 text-gray-500">
                <span class="font-semibold text-gray-700"><?= e($row['nis']) ?></span><br>
                <span class="text-[10px] text-gray-400"><?= e($row['nisn']) ?></span>
            </td>
            <td class="px-4 py-3 font-bold text-[#1e3a5f]">
                <?= e($row['nama']) ?>
                <span class="text-[10px] ml-1 bg-gray-100 px-1.5 py-0.5 rounded text-gray-500"><?= e($row['jenis_kelamin']) ?></span>
            </td>
            <td class="px-4 py-3 text-gray-700">
                <?= e($row['nama_kelas']) ?><br>
                <span class="text-[10px] text-gray-400"><?= e($row['nama_jurusan']) ?></span>
            </td>
            <td class="px-4 py-3 text-center">
                <?php
                $statusSiswa = $row['status'] ?: 'aktif';
                $statusSiswaKelas = $statusSiswa === 'aktif'
                    ? 'text-green-700 bg-green-50 border-green-100'
                    : ($statusSiswa === 'nonaktif' ? 'text-red-700 bg-red-50 border-red-100' : 'text-blue-700 bg-blue-50 border-blue-100');
                $statusSiswaLabel = $statusSiswa === 'aktif' ? 'Aktif' : ($statusSiswa === 'nonaktif' ? 'Nonaktif' : 'Lulus');
                ?>
                <div class="flex flex-col items-center gap-1.5">
                    <span class="font-semibold px-2 py-1 rounded text-[10px] border whitespace-nowrap <?= $statusSiswaKelas ?>"><?= $statusSiswaLabel ?></span>
                    <?php if (!$row['id_akun']): ?>
                        <span class="font-semibold px-2 py-1 rounded text-[10px] cursor-default border border-gray-200 bg-gray-50 text-gray-500 whitespace-nowrap">Tanpa akun</span>
                    <?php else: ?>
                        <span class="font-semibold px-2 py-1 rounded text-[10px] cursor-default border whitespace-nowrap <?= $row['status_akun'] === 'aktif' ? 'text-green-700 bg-green-50 border-green-100' : 'text-red-700 bg-red-50 border-red-100' ?>">
                            <?= $row['status_akun'] === 'aktif' ? 'Akun Aktif' : 'Akun Nonaktif' ?>
                        </span>
                    <?php endif; ?>
                </div>
            </td>
            <td class="px-4 py-3">
                <div class="flex flex-col items-center gap-2">
                    <button type="button" class="aksi-trigger w-10 h-10 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-[#1e3a5f] hover:bg-gray-100 transition" aria-haspopup="true" aria-expanded="false" aria-controls="aksiMenu" aria-label="Menu aksi untuk <?= e($row['nama']) ?>" title="Aksi">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="12" cy="19" r="2"></circle></svg>
                    </button>

                    <?php
                    $rEdit = e(json_encode([
                        'id' => (int)$row['id'],
                        'nis' => (string)$row['nis'],
                        'nisn' => (string)$row['nisn'],
                        'nama' => (string)$row['nama'],
                        'jk' => $row['jenis_kelamin'],
                        'kelas_id' => (int)$row['kelas_id'],
                        'jurusan_id' => (int)($row['jurusan_id'] ?? 0),
                        'no_hp' => (string)($row['no_hp'] ?? ''),
                        'alamat' => (string)($row['alamat'] ?? ''),
                        'status' => (string)($row['status'] ?: 'aktif'),
                    ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP));
                    ?>
                    <div class="aksi-holder">
                        <button type="button" data-edit-row='<?= $rEdit ?>' class="bg-gray-100 text-gray-700 hover:bg-gray-200 font-semibold transition border border-gray-100">Edit</button>

                        <?php if (!$row['id_akun']): ?>
                            <button type="button" data-taut-nisn="<?= e($row['nisn']) ?>" data-taut-nama="<?= e($row['nama']) ?>" class="bg-blue-100 text-blue-700 hover:bg-blue-200 font-semibold transition border border-blue-100">Tautkan Akun</button>
                        <?php else: ?>
                            <form method="POST" action="" class="inline" onsubmit="return confirm('<?= $row['status_akun'] === 'aktif' ? 'Nonaktifkan akun login siswa ini? Ia tidak akan bisa masuk sampai diaktifkan kembali.' : 'Aktifkan kembali akun login siswa ini?' ?>')">
                                <input type="hidden" name="id_akun" value="<?= (int)$row['id_akun'] ?>">
                                <button type="submit" name="akun_status" value="1" class="font-semibold transition border <?= $row['status_akun'] === 'aktif' ? 'bg-red-50 text-red-500 hover:text-red-700 border-red-100' : 'bg-green-50 text-green-600 hover:text-green-700 border-green-100' ?>">
                                    <?= $row['status_akun'] === 'aktif' ? 'Nonaktifkan Akun' : 'Aktifkan Akun' ?>
                                </button>
                            </form>
                        <?php endif; ?>

                        <a href="data_siswa.php?hapus=<?= (int)$row['id'] ?>" onclick="return confirm('Hapus data siswa ini secara permanen?')" class="text-red-500 hover:text-red-700 font-semibold bg-red-50 transition border border-red-100">Hapus</a>
                    </div>
                </div>
            </td>
        </tr>
    <?php endforeach;

    return ob_get_clean();
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'baris' => render_baris_siswa($rows_siswa),
        'info' => info_hasil_siswa($total_data, $offset, count($rows_siswa)),
        'halaman' => render_halaman_siswa($halaman, $total_halaman, $base_params)
    ]);
    exit;
}

// Hasil import ditampilkan sekali setelah redirect, lalu dibersihkan.
$hasil_import = $_SESSION['import_siswa_hasil'] ?? null;
unset($_SESSION['import_siswa_hasil']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Siswa - Buku Tatib</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="autocomplete.js" defer></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#f8fafc] min-h-screen flex flex-col">

    <!-- Header Top Bar -->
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

    <!-- Layout Wrapper -->
    <div class="flex flex-1 overflow-hidden">
        
        <!-- Sidebar -->
        <?php include 'sidebar.php'; ?>

        <!-- Main Content Area -->
        <main class="flex-1 p-6 md:p-10 overflow-y-auto">
            
            <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
                <div>
                    <h2 class="text-2xl font-bold text-[#1e3a5f] mb-1">Data Siswa</h2>
                    <p class="text-sm text-gray-500">Kelola informasi dan daftar siswa aktif.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" data-form-open="import_siswa" class="inline-flex items-center gap-2 min-h-[44px] bg-white border border-gray-200 hover:bg-gray-50 text-[#1e3a5f] font-bold px-4 py-2.5 rounded-xl text-sm shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6] focus-visible:ring-offset-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 7.5 12 3m0 0L7.5 7.5M12 3v13.5" /></svg>
                        Import Excel
                    </button>
                    <button type="button" data-form-open="siswa" class="inline-flex items-center gap-2 min-h-[44px] bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold px-4 py-2.5 rounded-xl text-sm shadow-sm transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z" /></svg>
                        Tambah Siswa
                    </button>
                </div>
            </div>

            <?php if ($hasil_import !== null): ?>
                <?php
                $importMasuk = (int)($hasil_import['masuk'] ?? 0);
                $importTotal = (int)($hasil_import['total'] ?? $importMasuk);
                $importDilewati = $hasil_import['dilewati'] ?? [];
                $importBerhasil = $importMasuk > 0;
                ?>
                <div role="status" class="mb-6 rounded-2xl border p-4 <?= $importBerhasil ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50' ?>">
                    <p class="text-sm font-semibold <?= $importBerhasil ? 'text-green-800' : 'text-red-800' ?>">
                        <?php if ($importBerhasil): ?>
                            Import selesai. <?= $importMasuk ?> dari <?= $importTotal ?> baris masuk ke data siswa.
                        <?php else: ?>
                            Import selesai, tetapi tidak ada baris yang bisa masuk.
                        <?php endif; ?>
                    </p>
                    <?php if ($importDilewati): ?>
                        <details class="mt-2">
                            <summary class="cursor-pointer text-sm font-semibold text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6] rounded">
                                Lihat <?= count($importDilewati) ?> baris yang dilewati
                            </summary>
                            <ul class="mt-2 space-y-1 pl-5 list-disc text-xs text-gray-700">
                                <?php foreach (array_slice($importDilewati, 0, 100) as $lewat): ?>
                                    <li>Baris <?= (int)$lewat['baris'] ?>: <?= e($lewat['alasan']) ?></li>
                                <?php endforeach; ?>
                                <?php if (count($importDilewati) > 100): ?>
                                    <li>...dan <?= count($importDilewati) - 100 ?> baris lainnya.</li>
                                <?php endif; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php form_modal_start('siswa', 'Tambah Siswa Baru', 'Lengkapi data siswa baru.'); ?>
                    <form method="POST" action="">
                        <div class="grid grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">NIS</label>
                                <input type="text" name="nis" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">NISN</label>
                                <input type="text" name="nisn" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap</label>
                            <input type="text" name="nama" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Jenis Kelamin</label>
                            <select name="jenis_kelamin" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                                <option value="L">Laki-laki (L)</option>
                                <option value="P">Perempuan (P)</option>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Status Siswa</label>
                            <select name="status" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                                <option value="aktif">Aktif</option>
                                <option value="nonaktif">Nonaktif</option>
                                <option value="lulus">Lulus</option>
                            </select>
                            <p class="text-[10px] text-gray-400 mt-1">Siswa nonaktif / lulus tidak muncul di pilihan Catat Poin.</p>
                        </div>

                        <!-- KOLOM JURUSAN & KELAS DINAMIS -->
                        <div class="grid grid-cols-2 gap-4 mb-5">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Jurusan</label>
                                <select id="formJurusan" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm" onchange="filterKelas()">
                                    <option value="">Pilih Jurusan...</option>
                                    <?php foreach ($semua_jurusan as $jf): ?>
                                        <option value="<?= $jf['id'] ?>"><?= e($jf['nama_jurusan']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Kelas</label>
                                <select name="kelas_id" id="formKelas" required disabled class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-200 text-gray-500 text-sm transition-all">
                                    <option value="">Pilih Jurusan Dulu</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">No. HP / WhatsApp</label>
                            <input type="text" name="no_hp" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                        </div>

                        <div class="mb-6">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Alamat</label>
                            <textarea name="alamat" rows="2" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm"></textarea>
                        </div>

                    <div class="flex gap-2">
                        <button type="button" data-form-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                        <button type="submit" name="tambah" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl transition text-sm min-h-[48px]">Simpan Data Siswa</button>
                    </div>
                    </form>
            <?php form_modal_end(); ?>

            <?php form_modal_start('import_siswa', 'Import Data Siswa', 'Unggah file Excel atau CSV yang sudah diisi.'); ?>
                    <form method="POST" action="" enctype="multipart/form-data" id="form_import_siswa">
                        <input type="hidden" name="import_siswa" value="1">
                        <a href="template_import_siswa.php" class="flex items-center gap-2.5 rounded-xl border border-[#cfe0f3] bg-[#f3f8fd] px-4 py-3 text-sm font-semibold text-[#1e3a5f] hover:bg-[#e8f2fc] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6] transition">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                            Unduh template Excel (.xlsx)
                        </a>

                        <ol class="mt-4 pl-5 list-decimal space-y-1.5 text-sm text-gray-600">
                            <li>Isi satu siswa per baris. Jangan ubah nama kolom.</li>
                            <li>Simpan NIS, NISN, dan No HP sebagai Teks agar angka 0 di depan tidak hilang.</li>
                            <li>Unggah file. Baris valid masuk, baris bermasalah dilewati dan dilaporkan.</li>
                        </ol>

                        <div class="mt-4 rounded-xl border border-gray-200 bg-gray-50 p-3 text-xs text-gray-600 space-y-1">
                            <p><span class="font-semibold text-gray-700">Kolom wajib:</span> NIS, NISN, Nama, Jenis Kelamin (L/P), Kelas.</p>
                            <p><span class="font-semibold text-gray-700">Kolom opsional:</span> Alamat, No HP, Status (aktif, nonaktif, lulus; kosong berarti aktif).</p>
                            <p>Nama kelas harus sama dengan daftar di Kelola Kelas. Maksimal 2.000 baris dan 3 MB per file.</p>
                            <p>Akun login baru memakai password awal 123456.</p>
                        </div>

                        <div class="mt-4">
                            <label for="file_import" class="block text-xs font-semibold text-gray-700 mb-1">File Excel atau CSV</label>
                            <input id="file_import" type="file" name="file_import" accept=".xlsx,.csv" required aria-describedby="file_import_bantuan" class="block w-full text-sm text-gray-700 border border-gray-200 rounded-xl bg-gray-50 file:mr-4 file:border-0 file:bg-[#eef4fb] file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-[#1e3a5f] hover:file:bg-blue-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6]">
                            <p id="file_import_bantuan" class="text-[11px] text-gray-500 mt-1">Format .xlsx atau .csv, maksimal 3 MB.</p>
                        </div>

                        <div class="flex gap-2 mt-6">
                            <button type="button" data-form-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6]">Batal</button>
                            <button type="submit" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl transition text-sm min-h-[48px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0073E6] focus-visible:ring-offset-2 disabled:opacity-70">Mulai Import</button>
                        </div>
                    </form>
            <?php form_modal_end(); ?>

                <!-- Tabel Daftar Siswa -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200">
                    
                    <div class="flex flex-col gap-3 mb-5">
                        <div class="flex flex-wrap justify-between items-center gap-3">
                            <h3 class="text-lg font-bold text-[#1e3a8a]">Daftar Siswa</h3>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <p id="hasilCount" class="text-xs text-gray-500" role="status"><?= e(info_hasil_siswa($total_data, $offset, count($rows_siswa))) ?></p>
                                <p class="text-xs text-gray-500">Semester: <span class="font-semibold text-[#1e3a5f]"><?= e($semester['label']) ?></span></p>
                            </div>
                        </div>

                        <!-- Pencarian langsung + panel filter -->
                        <form method="GET" action="" id="filterForm" class="flex flex-col gap-2" role="search">
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="relative flex-1 min-w-[200px]">
                                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                    <input type="text" id="liveCari" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama, NIS, atau NISN..." autocomplete="off" aria-label="Cari siswa" class="w-full min-h-[44px] pl-10 pr-3 py-2 rounded-lg border border-gray-300 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                </div>
                                <button type="button" id="tombolFilter" aria-expanded="false" aria-controls="panelFilter" class="inline-flex items-center gap-2 min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-[#1e3a5f] hover:bg-gray-50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                                    <span id="labelFilter">Filter</span>
                                </button>
                                <button type="button" id="cariReset" class="min-h-[44px] px-3 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-red-500 hover:bg-red-50">Reset</button>
                            </div>

                            <div id="panelFilter" hidden>
                                <div class="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-white p-3">
                                    <div class="relative min-w-[180px] flex-1">
                                        <input type="text" id="filterJurusan" name="jurusan" data-autocomplete="daftarJurusan" data-semua="Semua Jurusan" value="<?= e($filter_jurusan) ?>" placeholder="Jurusan (ketik/cari)" autocomplete="off" aria-label="Filter jurusan" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                        <datalist id="daftarJurusan" hidden>
                                            <?php foreach ($semua_jurusan as $jf): ?>
                                                <option value="<?= e($jf['nama_jurusan']) ?>"></option>
                                            <?php endforeach; ?>
                                        </datalist>
                                    </div>
                                    <div class="relative min-w-[180px] flex-1">
                                        <input type="text" id="filterKelas" name="kelas" data-autocomplete="daftarKelas" data-semua="Semua Kelas" value="<?= e($filter_kelas) ?>" placeholder="Kelas (ketik/cari)" autocomplete="off" aria-label="Filter kelas" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                        <datalist id="daftarKelas" hidden>
                                            <?php foreach ($semua_kelas as $kk): ?>
                                                <option value="<?= e($kk['nama_kelas']) ?>"></option>
                                            <?php endforeach; ?>
                                        </datalist>
                                    </div>
                                    <div class="relative min-w-[160px] flex-1">
                                        <input type="text" id="filterStatus" name="status" data-autocomplete="daftarStatusSiswa" data-semua="Semua Status" value="<?= e($filter_status_input) ?>" placeholder="Status (ketik/cari)" autocomplete="off" aria-label="Filter status" class="w-full min-h-[44px] text-sm border border-gray-300 rounded-lg px-3 py-2 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-[#0073E6]">
                                        <datalist id="daftarStatusSiswa" hidden>
                                            <option value="Aktif"></option>
                                            <option value="Nonaktif"></option>
                                            <option value="Lulus"></option>
                                        </datalist>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table id="daftarSiswaTable" class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-gray-600 uppercase text-xs font-semibold rounded-lg">
                                <tr>
                                    <th class="px-4 py-3 rounded-l-lg">NIS / NISN</th>
                                    <th class="px-4 py-3">Nama Siswa</th>
                                    <th class="px-4 py-3">Kelas</th>
                                    <th class="px-4 py-3 text-center">Status</th>
                                    <th class="px-4 py-3 text-center rounded-r-lg">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?= render_baris_siswa($rows_siswa) ?>
                            </tbody>
                        </table>
                    </div>

                    <div id="halamanArea">
                        <?= render_halaman_siswa($halaman, $total_halaman, $base_params) ?>
                    </div>
                </div>

        </main>
    </div>
    <footer class="bg-[#083B61] px-6 py-6 text-center shrink-0">
        <p class="text-sm font-semibold text-white">&copy; 2026 SMK NEGERI 7 BATAM</p>
        <p class="text-sm text-white mt-1">Dibimbing Debby Fransurya</p>
        <p class="text-xs text-[#CDEAF5] mt-3 leading-relaxed max-w-3xl mx-auto"><a href="tentang.php" class="inline-flex items-center min-h-[44px] px-2 font-semibold text-[#CDEAF5] underline underline-offset-4 rounded hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF8A34]">#about</a></p>
    </footer>

    <script>
    (function () {
        var form = document.getElementById('filterForm');
        var input = document.getElementById('liveCari');
        var jurusan = document.getElementById('filterJurusan');
        var kelas = document.getElementById('filterKelas');
        var status = document.getElementById('filterStatus');
        var reset = document.getElementById('cariReset');
        var tbody = document.querySelector('#daftarSiswaTable tbody');
        var info = document.getElementById('hasilCount');
        var area = document.getElementById('halamanArea');
        var tombolFilter = document.getElementById('tombolFilter');
        var panel = document.getElementById('panelFilter');

        if (!form || !input || !tbody) return;

        var timer = null;
        var urutan = 0;

        function setPanel(buka) {
            if (!panel || !tombolFilter) return;
            if (buka) {
                panel.removeAttribute('hidden');
            } else {
                panel.setAttribute('hidden', '');
            }
            tombolFilter.setAttribute('aria-expanded', buka ? 'true' : 'false');
            var label = document.getElementById('labelFilter');
            if (label) label.textContent = buka ? 'Tutup Filter' : 'Filter';
        }

        if (tombolFilter && panel) {
            tombolFilter.addEventListener('click', function () {
                var buka = panel.hasAttribute('hidden');
                setPanel(buka);
                if (buka && jurusan) jurusan.focus();
            });

            if ((jurusan && jurusan.value) || (kelas && kelas.value) || (status && status.value)) {
                setPanel(true);
            }
        }

        function muatUlang() {
            var nomor = ++urutan;
            var value = input.value.trim();
            var jurusanValue = jurusan ? jurusan.value.trim() : '';
            var kelasValue = kelas ? kelas.value.trim() : '';
            var statusValue = status ? status.value.trim() : '';

            var params = new URLSearchParams();
            params.set('cari', value);
            params.set('jurusan', jurusanValue);
            params.set('kelas', kelasValue);
            params.set('status', statusValue);
            params.set('halaman', '1');
            params.set('ajax', '1');

            fetch('data_siswa.php?' + params.toString(), { credentials: 'same-origin' })
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (data) {
                    if (!data || nomor !== urutan) return;

                    document.body.click();
                    tbody.innerHTML = data.baris;
                    info.textContent = data.info;
                    area.innerHTML = data.halaman;

                    var url = new URL(window.location.href);
                    url.searchParams.set('cari', value);
                    url.searchParams.set('jurusan', jurusanValue);
                    url.searchParams.set('kelas', kelasValue);
                    url.searchParams.set('status', statusValue);
                    url.searchParams.delete('halaman');
                    url.searchParams.delete('ajax');
                    history.replaceState(null, '', url);
                })
                .catch(function () {});
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(muatUlang, 180);
        });

        [jurusan, kelas, status].forEach(function (el) {
            if (!el) return;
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
                if (jurusan) jurusan.value = '';
                if (kelas) kelas.value = '';
                if (status) status.value = '';
                muatUlang();
            });
        }
    })();
    </script>

    <!-- POPUP PILIH AKUN TAUTAN -->
    <div id="tautModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="tautTitle">
        <div class="absolute inset-0 bg-[#0f2337]/50" data-taut-close></div>
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md p-6 max-h-[80vh] overflow-y-auto">
            <div class="flex items-start justify-between gap-4 mb-1">
                <h3 id="tautTitle" class="text-lg font-bold text-[#1e3a5f]">Tautkan Akun</h3>
                <button type="button" data-taut-close aria-label="Tutup popup" class="w-9 h-9 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-gray-800 text-xl leading-none shrink-0">&times;</button>
            </div>
            <p class="text-sm text-gray-500 mb-4" id="tautSub">Pilih akun siswa yang belum tertaut.</p>
            <form method="POST" action="">
                <input type="hidden" name="nisn_siswa" id="tautNisn" value="">
                <div class="space-y-2 mb-5">
                    <?php if(empty($unlinked_users)): ?>
                        <p class="text-sm text-gray-500">Belum ada akun siswa. Buat dulu di halaman Kelola Pengguna.</p>
                    <?php endif; ?>
                    <?php foreach($unlinked_users as $uu):
                        $sudah = !empty($uu['NISN']);
                    ?>
                        <label class="flex items-center gap-3 border rounded-xl px-3 py-2.5 min-h-[48px] <?= $sudah ? 'border-gray-100 bg-gray-50' : 'border-gray-200 hover:border-[#1e3a5f] cursor-pointer' ?>">
                            <input type="radio" name="id_user" value="<?= $uu['id'] ?>" <?= $sudah ? 'disabled' : '' ?> class="w-4 h-4 accent-[#1e3a5f] shrink-0">
                            <span class="flex-1 min-w-0">
                                <span class="block text-sm font-semibold <?= $sudah ? 'text-gray-400' : 'text-gray-800' ?>"><?= htmlspecialchars($uu['nama']) ?></span>
                                <span class="block text-xs text-gray-400"><?= !empty($uu['NISN']) ? 'NISN: ' . htmlspecialchars($uu['NISN']) : 'Belum punya NISN' ?></span>
                            </span>
                            <?php if($sudah): ?>
                                <span class="text-[10px] font-bold bg-gray-200 text-gray-500 px-2 py-1 rounded shrink-0">Sudah ditautkan</span>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="flex gap-2">
                    <button type="button" data-taut-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                    <button type="submit" name="hubungkan_akun" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Tautkan Akun</button>
                </div>
            </form>
        </div>
    </div>
    <!-- POPUP EDIT DATA SISWA -->
    <div id="editModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="editTitle">
        <div class="absolute inset-0 bg-[#0f2337]/50" data-edit-close></div>
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 max-h-[85vh] overflow-y-auto">
            <div class="flex items-start justify-between gap-4 mb-1">
                <h3 id="editTitle" class="text-lg font-bold text-[#1e3a5f]">Edit Data Siswa</h3>
                <button type="button" data-edit-close aria-label="Tutup popup" class="w-9 h-9 flex items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:text-gray-800 text-xl leading-none shrink-0">&times;</button>
            </div>
            <p class="text-sm text-gray-500 mb-4" id="editSub">Perbarui data siswa.</p>
            <form method="POST" action="">
                <input type="hidden" name="id" id="editId">
                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">NIS</label>
                        <input type="text" name="nis" id="editNis" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">NISN</label>
                        <input type="text" name="nisn" id="editNisn" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                        <p class="text-[10px] text-gray-400 mt-1">Kosongkan bila siswa tidak punya NISN.</p>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap</label>
                    <input type="text" name="nama" id="editNama" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                </div>

                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Jenis Kelamin</label>
                    <select name="jenis_kelamin" id="editJk" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                        <option value="L">Laki-laki (L)</option>
                        <option value="P">Perempuan (P)</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Status Siswa</label>
                    <select name="status" id="editStatus" required class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                        <option value="lulus">Lulus</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Jurusan</label>
                        <select id="editJurusan" required onchange="filterKelasEdit()" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                            <option value="">Pilih Jurusan...</option>
                            <?php foreach ($semua_jurusan as $jf): ?>
                                <option value="<?= $jf['id'] ?>"><?= e($jf['nama_jurusan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Kelas</label>
                        <select name="kelas_id" id="editKelas" required disabled class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-200 text-gray-500 text-sm transition-all">
                            <option value="">Pilih Jurusan Dulu</option>
                        </select>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">No. HP / WhatsApp</label>
                    <input type="text" name="no_hp" id="editHp" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm">
                </div>

                <div class="mb-5">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Alamat</label>
                    <textarea name="alamat" id="editAlamat" rows="2" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:ring-2 focus:ring-[#0073E6] focus:outline-none bg-gray-50 text-sm"></textarea>
                </div>

                <div class="flex gap-2">
                    <button type="button" data-edit-close class="flex-1 border border-gray-200 text-gray-600 font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Batal</button>
                    <button type="submit" name="edit_siswa" value="1" class="flex-1 bg-[#1e3a5f] hover:bg-blue-900 text-white font-bold py-2.5 rounded-xl text-sm min-h-[48px]">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
    <!-- SCRIPT OTOMATIS FILTER KELAS -->
        <script>
            const dataKelas = <?= json_encode($semua_kelas) ?>;
                            
                function filterKelas() {
                    const idJurusan = document.getElementById('formJurusan').value;
                    const dropdownKelas = document.getElementById('formKelas');
                                
                    dropdownKelas.innerHTML = '<option value="">Pilih Kelas...</option>';
                                
                    if (idJurusan) {
                        dropdownKelas.disabled = false;
                        dropdownKelas.classList.remove('bg-gray-200', 'text-gray-500');
                        dropdownKelas.classList.add('bg-gray-50');
                                    
                        const kelasTersaring = dataKelas.filter(k => k.jurusan_id == idJurusan);
                        kelasTersaring.forEach(k => {
                            const opt = document.createElement('option');
                            opt.value = k.id;
                            opt.textContent = k.nama_kelas;
                            dropdownKelas.appendChild(opt);
                        });
                    } else {
                        dropdownKelas.innerHTML = '<option value="">Pilih Jurusan Dulu</option>';
                        dropdownKelas.disabled = true;
                        dropdownKelas.classList.add('bg-gray-200', 'text-gray-500');
                        dropdownKelas.classList.remove('bg-gray-50');
                    }
                }

                function filterKelasEdit() {
                    const idJurusan = document.getElementById('editJurusan').value;
                    const dd = document.getElementById('editKelas');
                    dd.innerHTML = '<option value="">Pilih Kelas...</option>';
                    if (idJurusan) {
                        dd.disabled = false;
                        dd.classList.remove('bg-gray-200', 'text-gray-500');
                        dd.classList.add('bg-gray-50');
                        dataKelas.filter(k => k.jurusan_id == idJurusan).forEach(k => {
                            const opt = document.createElement('option');
                            opt.value = k.id;
                            opt.textContent = k.nama_kelas;
                            dd.appendChild(opt);
                        });
                    } else {
                        dd.innerHTML = '<option value="">Pilih Jurusan Dulu</option>';
                        dd.disabled = true;
                        dd.classList.add('bg-gray-200', 'text-gray-500');
                        dd.classList.remove('bg-gray-50');
                    }
                }
        </script>
    <script>
    (function () {
        var modal = document.getElementById('tautModal');
        var nisnField = document.getElementById('tautNisn');
        var sub = document.getElementById('tautSub');
        function openTaut(nisn, nama) {
            nisnField.value = nisn;
            sub.textContent = 'Pilih akun untuk ' + nama + ' (' + nisn + '). Akun yang sudah ditautkan terkunci.';
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            var first = modal.querySelector('input[type=radio]:not([disabled])');
            if (first) first.focus();
        }
        function closeTaut() {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
        document.addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('[data-taut-nisn]') : null;
            if (b) openTaut(b.getAttribute('data-taut-nisn'), b.getAttribute('data-taut-nama'));
        });
        document.querySelectorAll('[data-taut-close]').forEach(function (b) {
            b.addEventListener('click', closeTaut);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeTaut();
        });
    })();
    </script>
    <script>
    (function () {
        var modal = document.getElementById('editModal');
        var sub = document.getElementById('editSub');
        function openEdit(data) {
            document.getElementById('editId').value = data.id;
            document.getElementById('editNis').value = data.nis;
            document.getElementById('editNisn').value = data.nisn;
            document.getElementById('editNama').value = data.nama;
            document.getElementById('editJk').value = data.jk;
            document.getElementById('editStatus').value = data.status || 'aktif';
            document.getElementById('editHp').value = data.no_hp;
            document.getElementById('editAlamat').value = data.alamat;
            document.getElementById('editJurusan').value = String(data.jurusan_id || '');
            filterKelasEdit();
            document.getElementById('editKelas').value = String(data.kelas_id || '');
            sub.textContent = 'Edit data ' + data.nama + ' (' + data.nis + '). Perubahan NISN ikut memperbarui tautan akun login.';
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.getElementById('editNis').focus();
        }
        function closeEdit() {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
        document.addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('[data-edit-row]') : null;
            if (b) openEdit(JSON.parse(b.getAttribute('data-edit-row')));
        });
        document.querySelectorAll('[data-edit-close]').forEach(function (b) {
            b.addEventListener('click', closeEdit);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeEdit();
        });
    })();
    </script>
<script>
(function () {
    var form = document.getElementById('form_import_siswa');
    if (!form) return;
    var tombol = form.querySelector('button[type="submit"]');
    form.addEventListener('submit', function () {
        if (!tombol) return;
        tombol.disabled = true;
        tombol.textContent = 'Memproses...';
    });
    window.addEventListener('pageshow', function () {
        if (!tombol) return;
        tombol.disabled = false;
        tombol.textContent = 'Mulai Import';
    });
})();
</script>
<?php if (!empty($_SESSION['_flash'])): ?>
<script>
(function () {
    var items = <?php echo json_encode(array_values($_SESSION['_flash']), JSON_UNESCAPED_UNICODE); ?>;
    items.forEach(function (it) { if (window.showToast) showToast(it.msg, it.type); });
})();
</script>
<?php unset($_SESSION['_flash']); ?>
<?php endif; ?>
<?php include 'aksi_menu.php'; ?>
</body>
</html>