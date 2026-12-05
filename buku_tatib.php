<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($user)) {
    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
        $user = $_SESSION['user'];
    } else {
        $user = [
            'nama' => $_SESSION['nama'] ?? $_SESSION['username'] ?? 'Pengguna',
            'role' => $_SESSION['role'] ?? $_SESSION['level'] ?? $_SESSION['jabatan'] ?? $_SESSION['hak_akses'] ?? '',
            'NISN' => $_SESSION['NISN'] ?? $_SESSION['nisn'] ?? $_SESSION['username'] ?? '-',
            'email' => $_SESSION['email'] ?? '-',
        ];
    }
}
$ROLE_BOLEH_EDIT = ['admin', 'administrator', 'guru', 'wali_kelas', 'walas', 'wali kelas', 'guruwalikelas', 'kepala_sekolah', 'waka_kesiswaan'];   // sesuaikan dengan isi role di sistem login Anda
$KUNCI_SESSION_ROLE = ['role', 'level', 'user_role', 'status', 'hak_akses', 'jabatan', 'jabatan_guru', 'tipe', 'akses'];
$KUNCI_SESSION_NAMA = ['nama', 'nama_lengkap', 'username', 'user'];

$tatibRole = '';
foreach ($KUNCI_SESSION_ROLE as $k) {
    if (!empty($_SESSION[$k]) && is_string($_SESSION[$k])) { $tatibRole = strtolower(str_replace([' ', '-'], '_', trim($_SESSION[$k]))); break; }
}
if ($tatibRole === '' && !empty($_SESSION['user']) && is_array($_SESSION['user'])) {
    foreach ($KUNCI_SESSION_ROLE as $k) {
        if (!empty($_SESSION['user'][$k])) { $tatibRole = strtolower(str_replace([' ', '-'], '_', trim((string)$_SESSION['user'][$k]))); break; }
    }
}
$tatibNama = '';
foreach ($KUNCI_SESSION_NAMA as $k) {
    if (!empty($_SESSION[$k]) && is_string($_SESSION[$k])) { $tatibNama = $_SESSION[$k]; break; }
}
$canEdit = false;
// Deteksi wali kelas dari berbagai pola
if (strpos($tatibRole, 'wali') !== false || strpos($tatibRole, 'walas') !== false) {
    $canEdit = true;
}
if (!$canEdit && in_array($tatibRole, $ROLE_BOLEH_EDIT, true)) {
    $canEdit = true;
}
// Tambahan deteksi jika role ada di session user
if (!$canEdit && !empty($_SESSION['user']) && is_array($_SESSION['user'])) {
    $uRole = strtolower(str_replace([' ', '-'], '_', trim((string)($_SESSION['user']['role'] ?? $_SESSION['user']['level'] ?? $_SESSION['user']['jabatan'] ?? $_SESSION['user']['hak_akses'] ?? ''))));
    if (strpos($uRole, 'wali') !== false || in_array($uRole, $ROLE_BOLEH_EDIT, true)) {
        $canEdit = true;
    }
    if (in_array($uRole, ['admin', 'administrator'], true)) {
        $canEdit = true;
    }
}
// Paksa izinkan admin/administrator dari berbagai sumber session
if (!$canEdit) {
    $checkList = [];
    foreach (['role','level','user_role','status','hak_akses','jabatan'] as $k) {
        if (isset($_SESSION[$k])) $checkList[] = $_SESSION[$k];
    }
    if (isset($_SESSION['username'])) $checkList[] = $_SESSION['username'];
    if (isset($_SESSION['NISN'])) $checkList[] = $_SESSION['NISN'];
    if (isset($_SESSION['nama'])) $checkList[] = $_SESSION['nama'];
    foreach ($checkList as $val) {
        if (!is_string($val)) continue;
        $v = strtolower(str_replace([' ', '-'], '_', trim($val)));
        if (in_array($v, ['admin', 'administrator'], true)) { $canEdit = true; break; }
        if ($v === 'admin') { $canEdit = true; break; }
    }
}

$dataDir  = __DIR__ . '/data';
$dataFile = $dataDir . '/tatib_edits.json';

if (empty($_SESSION['tatib_csrf'])) { $_SESSION['tatib_csrf'] = bin2hex(random_bytes(32)); }

function tatib_load($file) {
    if (!is_file($file)) return [];
    $j = json_decode((string)file_get_contents($file), true);
    return is_array($j) ? $j : [];
}

function tatib_clean($html) {
    if (trim($html) === '') return '';
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><div id="tatib-root">' . $html . '</div>', LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $xp   = new DOMXPath($dom);
    $root = $xp->query('//div[@id="tatib-root"]')->item(0);
    if (!$root) return '';

    foreach (['script','iframe','object','embed','link','meta','base','form','input','button','textarea','select','style'] as $tag) {
        foreach (iterator_to_array($xp->query('.//' . $tag, $root)) as $n) {
            if ($n->parentNode) $n->parentNode->removeChild($n);
        }
    }
    foreach (iterator_to_array($xp->query('.//*', $root)) as $el) {
        $hapus = [];
        foreach ($el->attributes as $a) {
            $nama = strtolower($a->name);
            $val  = strtolower(preg_replace('/\s+/', '', $a->value));
            if (strpos($nama, 'on') === 0 || $nama === 'contenteditable') { $hapus[] = $a->name; continue; }
            if (in_array($nama, ['href','src','xlink:href','action','formaction'], true)
                && preg_match('/^(javascript|vbscript|data):/', $val)) { $hapus[] = $a->name; continue; }
            if ($nama === 'style' && preg_match('/expression|javascript:|url\(/', $val)) { $hapus[] = $a->name; }
        }
        foreach ($hapus as $h) $el->removeAttribute($h);
    }
    $out = '';
    foreach ($root->childNodes as $c) { $out .= $dom->saveHTML($c); }
    return $out;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) $in = [];

    if (!$canEdit) { http_response_code(403); echo json_encode(['ok'=>false,'msg'=>'Anda tidak memiliki akses untuk mengedit.']); exit; }
    if (!hash_equals($_SESSION['tatib_csrf'], (string)($in['csrf'] ?? ''))) {
        http_response_code(403); echo json_encode(['ok'=>false,'msg'=>'Token tidak valid, muat ulang halaman.']); exit;
    }
    $page = (int)($in['page'] ?? 0);
    if ($page < 1 || $page > 43) { http_response_code(400); echo json_encode(['ok'=>false,'msg'=>'Nomor halaman tidak valid.']); exit; }

    $edits = tatib_load($dataFile);
    $action = $_GET['action'];
    $htmlOut = null;

    if ($action === 'save') {
        $raw = (string)($in['html'] ?? '');
        if (strlen($raw) > 500000) { http_response_code(413); echo json_encode(['ok'=>false,'msg'=>'Isi halaman terlalu besar.']); exit; }
        $htmlOut = tatib_clean($raw);
        $edits[$page] = ['html' => $htmlOut, 'by' => $tatibNama, 'role' => $tatibRole, 'at' => date('c')];
    } elseif ($action === 'reset') {
        unset($edits[$page]);
    } else {
        http_response_code(400); echo json_encode(['ok'=>false,'msg'=>'Aksi tidak dikenal.']); exit;
    }

    if (!is_dir($dataDir) && !@mkdir($dataDir, 0755, true)) {
        http_response_code(500); echo json_encode(['ok'=>false,'msg'=>'Folder data tidak bisa dibuat. Periksa izin folder.']); exit;
    }
    $ok = @file_put_contents($dataFile, json_encode($edits, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    if ($ok === false) { http_response_code(500); echo json_encode(['ok'=>false,'msg'=>'Gagal menulis file. Periksa izin folder data.']); exit; }

    echo json_encode(['ok'=>true,'html'=>$htmlOut]);
    exit;
}

$tatibEditsOut = [];
foreach (tatib_load($dataFile) as $p => $e) { if (isset($e['html'])) $tatibEditsOut[(int)$p] = $e['html']; }
?>
<!DOCTYPE html>
<html lang="id">
 <head>
  <meta charset="utf-8"/>
  <meta content="width=device-width,initial-scale=1" name="viewport"/>
  <meta content="Buku Tata Tertib Peserta Didik SMK Negeri 7 Batam 2026" name="description"/>
  <title>
   Buku Tata Tertib &mdash; SMK Negeri 7 Batam
  </title>
  <link href="style.css?v=2" rel="stylesheet"/>
     <style>
   .nav-link.nav-sub { padding-left: 32px; font-size: .92em; opacity: .9; }
   .nav-hit { background: rgba(250, 204, 21, .55); border-radius: 3px; }
   .edit-note { display: none; margin: 0 0 14px; padding: 10px 14px; border-radius: 8px; background: #eff6ff; color: #1e3a8a; font-size: .9rem; }
   .edit-bar { display: none; flex-wrap: wrap; gap: 8px; align-items: center; margin: 0 0 12px; }
   body.edit-on .edit-note { display: block; }
   body.edit-on .edit-bar { display: flex; }
   .edit-bar .btn { padding: 6px 12px; font-size: .85rem; cursor: pointer; }
   .edit-bar .edit-hint { font-size: .82rem; color: #64748b; }
   .edit-bar .edit-badge { font-size: .75rem; padding: 2px 10px; border-radius: 999px; background: #fef3c7; color: #92400e; }
   .editing { outline: 2px dashed #2563eb; outline-offset: 6px; border-radius: 6px; caret-color: #2563eb; }
   @media print { .edit-bar, .edit-note { display: none !important; } .nav-hit { background: none; } }
  </style>
 </head>
 <body>
  <header class="topbar">
   <div class="brand">
    <img src="assets/logo_skaju.jpeg" alt="Logo SMKN 7 Batam" style="width: 42px; height: 42px; object-fit: contain; drop-shadow: 0 2px 4px rgba(0,0,0,0.1);">
    <div>
     <strong>
      SMK NEGERI 7 BATAM
     </strong>
     <span>
      Buku Tata Tertib Peserta Didik
     </span>
    </div>
   </div>
    <div class="top-actions">
    <button aria-expanded="false" aria-label="Buka daftar isi" class="icon-btn" id="menuBtn"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
    <a href="dashboard.php" class="btn secondary" style="text-decoration: none; color: inherit;">
     Kembali
    </a>
    <?php if ($canEdit): ?>
    <button class="btn secondary" id="editToggle" type="button">✎ Mode Edit</button>
    <?php endif; ?>
    <button class="btn secondary" id="printBtn">
     Cetak
    </button>
   </div>
  </header>
  <div class="layout">
   <aside class="sidebar" id="sidebar">
    <div class="side-title">
     Daftar Isi
    </div>
    <label class="search">
     <span>
      &telrec;
     </span>
     <input id="search" placeholder="Cari isi buku..." type="search"/>
    </label>
    <nav>
         <nav>
     <a class="nav-link" href="#cover" data-page="1">Cover</a>
     <a class="nav-link" href="#pengantar" data-page="2">Kata Pengantar</a>
     <a class="nav-link" href="#daftar-isi" data-page="3">Daftar Isi</a>
     <a class="nav-link" href="#lampiran-list" data-page="4">Daftar Lampiran</a>
     <a class="nav-link" href="#gambar-list" data-page="5">Daftar Gambar</a>
     <a class="nav-link" href="#bab-1" data-page="6" data-find="^\s*1\.\s+Tujuan">1. Tujuan</a>
     <a class="nav-link" href="#bab-2" data-page="6" data-find="^\s*2\.\s+Ruang Lingkup">2. Ruang Lingkup</a>
     <a class="nav-link" href="#bab-3" data-page="6" data-find="^\s*3\.\s+Pelaksana">3. Pelaksana</a>
     <a class="nav-link" href="#bab-4" data-page="6" data-find="^\s*4\.\s+Langkah Kerja">4. Langkah Kerja</a>
     <a class="nav-link" href="#bab-5" data-page="6" data-find="^\s*5\.\s+Ketentuan Umum">5. Ketentuan Umum</a>
     <a class="nav-link nav-sub" href="#janji-siswa" data-page="7" data-find="5\.3\s+Janji Siswa">5.3 Janji Siswa</a>
     <a class="nav-link" href="#bab-6" data-page="7" data-find="^\s*6\.\s+Masuk Sekolah">6. Masuk Sekolah</a>
     <a class="nav-link" href="#bab-7" data-page="8" data-find="^\s*7\.\s+Izin Siswa">7. Izin Siswa</a>
     <a class="nav-link" href="#bab-8" data-page="10" data-find="^\s*8\.\s+Kewajiban">8. Kewajiban</a>
     <a class="nav-link" href="#bab-9" data-page="11" data-find="^\s*9\.\s+Hak Setiap Siswa">9. Hak Setiap Siswa</a>
     <a class="nav-link" href="#bab-10" data-page="11" data-find="^\s*10\.\s+Larangan Siswa">10. Larangan Siswa</a>
     <a class="nav-link" href="#bab-11" data-page="12" data-find="^\s*11\.\s+Konflik Siswa">11. Konflik Siswa</a>
     <a class="nav-link" href="#bab-12" data-page="12" data-find="^\s*12\.\s+Kerajinan">12. Kerajinan</a>
     <a class="nav-link" href="#bab-13" data-page="13" data-find="^\s*13\.\s+Kerapian">13. Kerapian</a>
     <a class="nav-link" href="#bab-14" data-page="15" data-find="^\s*14\.\s+Siswa Pindah">14. Pindah / Mengundurkan Diri</a>
     <a class="nav-link" href="#bab-15" data-page="15" data-find="^\s*15\.\s+Tertib Berkendaraan">15. Tertib Berkendaraan</a>
     <a class="nav-link" href="#bab-16" data-page="16" data-find="^\s*16\.\s+Keamanan Lingkungan">16. Keamanan Lingkungan</a>
     <a class="nav-link" href="#bab-17" data-page="16" data-find="^\s*17\.\s+Handphone">17. Handphone</a>
     <a class="nav-link" href="#bab-18" data-page="17" data-find="^\s*18\.\s+Merokok">18. Merokok</a>
     <a class="nav-link" href="#bab-19" data-page="17" data-find="^\s*19\.\s+Lain-lain">19. Lain-lain</a>
     <a class="nav-link" href="#bab-20" data-page="18" data-find="^\s*20\.\s+Komponen Penilaian">20. Penilaian Kepribadian</a>
     <a class="nav-link" href="#bab-21" data-page="18" data-find="^\s*21\.\s+Kriteria Penilaian">21. Kriteria Nilai Rapor</a>
     <a class="nav-link" href="#bab-22" data-page="19" data-find="^\s*22\.\s+DAFTAR PENILAIAN">22. Daftar Pelanggaran &amp; Pembinaan</a>
     <a class="nav-link nav-sub" href="#bab-22-2" data-page="23" data-find="22\.2\s+Kerajinan">22.2 Kerajinan</a>
     <a class="nav-link nav-sub" href="#bab-22-3" data-page="23" data-find="22\.3\s+Kerapian">22.3 Kerapian</a>
     <a class="nav-link nav-sub" href="#bab-22-4" data-page="24" data-find="22\.4\s+Kegiatan Pengurangan">22.4 Pengurangan Poin (PLH)</a>
     <a class="nav-link" href="#bab-23" data-page="25" data-find="^\s*23\.\s+Rentang Bobot">23. Rentang Bobot Pelanggaran</a>
     <a class="nav-link" href="#bab-24" data-page="25" data-find="^\s*24\.\s+CATATAN">24. Catatan</a>

     <a class="nav-link" href="#lampiran" data-page="26">Lampiran</a>
     <a class="nav-link nav-sub" href="#lampiran-1" data-page="26">1. Surat Panggilan Orang Tua</a>
     <a class="nav-link nav-sub" href="#lampiran-2" data-page="27">2. Surat Perjanjian Siswa</a>
     <a class="nav-link nav-sub" href="#lampiran-3" data-page="28">3. Form Pembinaan Wali Kelas</a>
     <a class="nav-link nav-sub" href="#lampiran-4" data-page="29">4. Surat Izin Keluar Siswa</a>
     <a class="nav-link nav-sub" href="#lampiran-5" data-page="30">5. Surat Keterangan Pindah Sekolah</a>
     <a class="nav-link nav-sub" href="#lampiran-6" data-page="31">6. Surat Permohonan Pengunduran Diri</a>
     <a class="nav-link nav-sub" href="#lampiran-7" data-page="32">7. Surat Penyelesaian Administrasi</a>
     <a class="nav-link nav-sub" href="#lampiran-8" data-page="33">8. Surat Pernyataan Orang Tua/Wali</a>

     <a class="nav-link" href="#gambar" data-page="34">Daftar Gambar &amp; Informasi</a>
     <a class="nav-link nav-sub" href="#gambar-1" data-page="34">1. Seragam Putih Abu-abu</a>
     <a class="nav-link nav-sub" href="#gambar-2" data-page="35">2. Seragam PDH</a>
     <a class="nav-link nav-sub" href="#gambar-3" data-page="36">3. Seragam Pramuka</a>
     <a class="nav-link nav-sub" href="#gambar-4" data-page="37">4. Seragam Melayu</a>
     <a class="nav-link nav-sub" href="#gambar-5" data-page="38">5. Seragam Olahraga</a>
     <a class="nav-link nav-sub" href="#gambar-6" data-page="39">6. Atribut Sekolah</a>
     <a class="nav-link nav-sub" href="#gambar-7" data-page="40">7. Logo SMKN 7 &amp; Jurusan</a>
     <a class="nav-link nav-sub" href="#gambar-8" data-page="41">8. Sepatu Hitam Putih</a>
     <a class="nav-link nav-sub" href="#gambar-9" data-page="42">9. Sepatu Pentofel</a>
     <a class="nav-link nav-sub" href="#gambar-10" data-page="43">10. Ukuran Rambut &amp; Jilbab</a>
    </nav>
    </nav>
   </aside>
   <main class="main" id="content">
    <section class="hero">
     <div class="hero-kicker">
      SMK NEGERI 7 BATAM
     </div>
     <h1>
      Buku Tata Tertib
      <br/>
      Peserta Didik
     </h1>
     <p>
      Versi digital dari Buku Tata Tertib SMK Negeri 7 Batam. Seluruh teks yang tersedia pada PDF dimasukkan ke dalam halaman ini agar mudah dibaca melalui laptop maupun HP.
     </p>
     <div class="hero-meta">
      <span>Dokumen 2026</span>
      <span>43 halaman PDF</span>
      <span>Responsif</span>
     </div>
    </section>
    <div class="result-info" id="count"></div>
    <div id="pages">
     <section class="pdf-page" data-page="1">
      <span class="anchor" id="cover"></span>
      <div class="page-head">
       <span>Halaman 1</span>
       <span class="page-label">Cover</span>
      </div>
      <div class="cover-page">
       <div class="cover-kicker">PEMERINTAH PROVINSI KEPULAUAN RIAU</div>
       <div class="cover-title">DINAS PENDIDIKAN<br/><strong>SMK NEGERI 7 BATAM</strong></div>
       <div class="cover-sub">BUKU TATA TERTIB PESERTA DIDIK</div>
       <div class="cover-year">2026</div>
       <p>Dokumen digital berdasarkan buku tata tertib SMK Negeri 7 Batam.</p>
      </div>
     </section>
     <section class="pdf-page" data-page="2">
      <span class="anchor" id="pengantar"></span>
      <div class="page-head">
       <span>Halaman 2</span>
       <span class="page-label">Kata Pengantar</span>
      </div>
      <pre class="source-text">KATA PENGANTAR

      Puji syukur senantiasa kita panjatkan kehadirat Allah SWT atas segala
limpahan Rahmat dan Hidayah-Nya, sehingga buku pedoman Tata tertib
siswa di lingkungan SMK Negeri 7 Batam dapat tersusun dengan baik.

      Bahwa sesungguhnya siswa adalah warga negara yang terdidik, oleh
sebab itu sudah seharusnya merupakan warga negara yang baik, loyal, tertib
dan pantas dicontoh. Bahwa kehidupan pelajar adalah masa yang paling baik
dalam membentuk fisik, mental dan karakter untuk menjadi manusia cerdas
dan berbudi pekerti luhur.

     Tata tertib siswa buan sekedar kelengkapan sekolah, tetapi
merupakan bagian dari kehidupan siswa itu sendiri.

      Sekolah merupakan lembaga pendidik formal dan sekaligus tempat
belajar sumber disiplin dan tempat untuk memberi ilmu pengetahuan pusat
kebudayaan. Sesuai dengan maksud tersebut, maka tata tertib ini disusun.

        Semoga Buku Tata Tertib ini dapat bermanfaat bagi kita semua,
Amin.

 Kepala SMKN 7 Batam

  Nursya&rsquo;bani, M. Pd
  Pembina Utama Muda,IV c
  NIP 197010121997032006

                                     ii</pre>
     </section>
     <section class="pdf-page" data-page="3">
      <span class="anchor" id="daftar-isi"></span>
      <div class="page-head">
       <span>Halaman 3</span>
       <span class="page-label">Daftar Isi</span>
      </div>
      <pre class="source-text">DAFTAR ISI
COVER .......................................................................................................... i
KATA PENGANTAR ..................................................................................... ii
DAFTAR ISI .................................................................................................. iii
DAFTAR LAMPIRAN .................................................................................... iv
DAFTAR GAMBAR ........................................................................................ v

1. Tujuan ......................................................................................................... 1
2. Ruang Lingkup .................................................................................          1
3. Pelaksana .................................................................................................   1
4. Langkah Kerja .................................................................................           1
5. Ketentuan Umum .................................................................................      1
6. Masuk Sekolah .................................................................................          2
7. Izin Siswa .................................................................................................   3
8. Kewajiban .................................................................................................  5
9. Hak Setiap Siswa .................................................................................       6
10. Larangan Siswa .................................................................................        6
11. Konflik Siswa ............................................................................................ 7
12. Kerajinan .................................................................................................. 7
13. Kerapian .................................................................................................-- 8
14. Siswa Pindah, Mengundurkan Diri, Dikembalikan ke Orang Tua Siswa,
    Istirahat dan Drop Out ............................................................................... 10
15. Tertib Berkendaraan ................................................................................ 10
16. Keamanan Lingkungan ............................................................................ 11
17. Handphone (HP) ...................................................................................... 11
18. Merokok ................................................................................................... 12
19. Klaim Asuransi ......................................................................................... 12
20. Lain-lain .................................................................................................-- 12
21. Komponen Penilaian Kepribadian Siswa ................................................ 13
22. Kriteria Penilaian Kepribadian untuk Nilai Rapor ................................. 13
23. Daftar Penilaian Kepribadian dan Pembinaan ....................................... 14
24. Rentang Bobot Pelanggaran Tata Tertib ................................................ 20
25. Catatan .................................................................................................... 20

                                        iii</pre>
     </section>
     <section class="pdf-page" data-page="4">
      <span class="anchor" id="lampiran-list"></span>
      <div class="page-head">
       <span>Halaman 4</span>
       <span class="page-label">Daftar Lampiran</span>
      </div>
      <pre class="source-text">DAFTAR LAMPIRAN

1. Surat Panggilan Orang Tua..................................................................... 21
2. Surat Perjanjian Siswa .................................................................          22
3. Bukti Otentik Penanganan Kasus Harian Siswa&hellip; ................................ 23
4. Surat Izin PBM ....................................................................................... 24
5. Surat Permohonan Pindah Sekolah .................................................      25
6. Surat Permohonan Pengunduran Diri .................                  26
7. Surat Penyelesaian Administrasi Siswa................                  27
8. Surat Pernyataan Orang Tua/Wali Murid Baru ...................                  28

                                                iv</pre>
     </section>
     <section class="pdf-page" data-page="5">
      <span class="anchor" id="gambar-list"></span>
      <div class="page-head">
       <span>Halaman 5</span>
       <span class="page-label">Daftar Gambar</span>
      </div>
      <pre class="source-text">DAFTAR GAMBAR

1. Seragam PDB Putih Abu-abu.............................................................. 29
2. Seragam PDH .................................................................................    30
3. Seragam Pramuka .............................................................................. 31
4. Seragam Melayu ................................................................................. 32
5. Seragam Olahraga............................................................................... 33
6. Atribut Sekolah SMKN 7 Batam .................................................       34
7. Logo SMKN 7 Batam dan Jurusan................................................      35
8. Sepatu Hitam Putih .................................................................           37
9. Sepatu Pentoefel Siswa .................................................................      38
10. Ukuran Rambut Siswa dan Pemakaian Jilbab Siswi ....................... 39

                                                v</pre>
     </section>
     <section class="pdf-page" data-page="6">
      <div class="page-head">
       <span>Halaman 6</span>
       <span class="page-label">1. Tujuan</span>
      </div>
      <pre class="source-text"><span class="anchor" id="bab-1"></span>1.   Tujuan :
     Instruksi kerja Tata Tertib Peserta Didik ini bertujuan untuk memastikan
     bahwa pelaksanaan tata tertib dapat berjalan dengan baik dan lancar.

<span class="anchor" id="bab-2"></span>2.   Ruang Lingkup :
      Instruksi kerja ini berlaku bagi seluruh peserta didik SMK  Negeri 7 Batam
      yang diselenggarakan oleh Wakil Kepala Sekolah Bidang Kesiswaan,
      dalam pelaksanaan tata tertib peserta didik dibantu oleh Guru Bimbingan
      Konseling dan Wali Kelas.

<span class="anchor" id="bab-3"></span>3.   Pelaksana :
      Instruksi kerja pelaksanaan tata tertib peserta didik ini dilaksanakan oleh
      Wakil Kepala Sekolah Bidang Kesiswaan SMK Negeri 7 Batam sebagai
      penanggung jawab dan dibantu oleh Guru Bimbingan Konseling dan
      Wali Kelas sebagai pelaksana tata tertib peserta didik.

<span class="anchor" id="bab-4"></span>4.   Langkah Kerja :
   4.1. Wakil Kepala Sekolah Bidang Kesiswaan menyusun Peraturan
          dan Tata Tertib Peserta Didik yang berlaku di SMK Negeri 7
          Batam.
   4.2. Wakil Kepala Sekolah Bidang Kesiswaan mensosialisasikan Tata
          Tertib Peserta Didik kepada seluruh Guru dan Karyawan SMK
          Negeri 7 Batam.
   4.3. Wakil Kepala Sekolah Bidang Kesiswaan mensosialisasikan Tata
          Tertib Peserta Didik kepada seluruh peserta didik SMK Negeri 7
          Batam dengan dibantu oleh Guru Bimbingan Konseling dan Wali
          kelas.

<span class="anchor" id="bab-5"></span>5.   Ketentuan Umum :
   5.1. Surat    Pernyataan        Siswa   dan     Orang Tua   tentang
          kesediaan melaksanakan tata tertib Sekolah.
   5.2 Ciri khas Pelajar SMK Negeri 7 Batam.
     5.2.1    Patuh dan taat kepada Orang tua, Kepala Sekolah,
                   Guru, dan Karyawan SMK Negeri 7 Batam.
     5.2.2    Siswa laki-laki selalu berambut pendek (Model
                   Rambut TNI ukuran 0-1-0).
     5.2.3    Perempuan yang berambut panjang diikat rapi dan
                   yang menggunakan Jilbab berwarna Putih &amp; Hitam
                   (Sesuai Jadwal).
     5.2.4    Menggunakan pakaian seragam SMK Negeri 7 Batam
                   beserta atribut lengkap dalam keadaan bersih dan rapi
                   sesuai ketentuan yang berlaku.
     5.2.5    Disiplin, menjunjung tinggi nama dan kehormatan
                   diri sendiri, keluarga dan sekolah.

                                     1</pre>
     </section>
     <section class="pdf-page" data-page="7">
      <div class="page-head">
       <span>Halaman 7</span>
       <span class="page-label">6. Masuk Sekolah</span>
      </div>
      <pre class="source-text">
     5.2.6   Bila bertemu dengan Guru, Kepala Sekolah dan
                   Karyawan di Sekolah :
        5.2.6.1 Pertama berjumpa maupun akan pulang selalu
                             memberikan salam atau cium tangan tanda
                             hormat.
        5.2.6.2 Menganggukkan kepala dan disertai senyum
                             atau mengucapkan salam, sapa ketika
                             bertemu dengan siapa saja di lingkungan
                             sekolah.
        5.2.6.3 Bila akan masuk ruangan harus mengetuk
                             pintu disertai salam dan ketika di dalam
                             ruangan berlaku sopan dan menjaga kerapian.
        5.2.6.4 Memandang, atau memperhatikan lawan
                             bicara, dan berbicara dengan bahasa
                             Indonesia yang santun, baik dan benar.
     5.2.7   Mengawali dan mengakhiri pelajaran dengan berdo&rsquo;a
                   penuh Khidmat.
     5.2.8   Mengacungkan tangan terlebih dahulu bila akan
                   bertanya atau mengajukan pendapat maupun
                   usul/saran.

   5.3   Janji Siswa
           Kami siswa/ siswi SMK Negeri 7 Batam Berjanji:
           1. Taqwa kepada Tuhan Yang Maha Esa.
           2. Setia kepada Pancasila dan Undang-undang Dasar 1945
           3. Hormat, tunduk dan taat kepada Orang tua,Bapak dan Ibu Guru.
           4. Melaksanakan dan Mentaati tata tertib sekolah.
           5. Menjaga nama baik diri sendiri, keluarga dan sekolah.
           6. Selalu berinovasi serta berbudaya
           7. Bersedia menerima sangsi apabila melanggar janji.

<span class="anchor" id="bab-6"></span>6.   Masuk Sekolah
   6.1 Siswa harus hadir di sekolah selambat-lambatnya 5 menit
         sebelum apel pagi.
   6.2 Upacara dan Apel pagi dimulai jam 06.45 WIB s/d 07.00 WIB.
   6.3 Siswa yang terlambat ke sekolah mengisi link data keterlambatan
         dan diberikan pembinaan sesuai dengan SOP(Kunci motor di
         titipkan di Kesiswaan dan diambil pas bel pulang berbunyi atau
         jika tidak membawa motor maka akan di jemput oleh Walas).
   6.4 Siswa sudah harus berada didalam ruangan kelas sebelum
         pelajaran di mulai/sebelum guru memasuki ruangan kelas.

                                   2</pre>
     </section>
     <section class="pdf-page" data-page="8">
      <div class="page-head">
       <span>Halaman 8</span>
       <span class="page-label">7. Izin Siswa</span>
      </div>
      <pre class="source-text"><span class="anchor" id="bab-7"></span>7.   Izin Siswa
   7.1 Izin Tidak Masuk Sekolah
     7.1.1 Siswa di perbolehkan izin tidak masuk sekolah karena
                   ada keperluan sangat penting atau ada urusan keluarga
                   harus di sertai dengan surat keterangan atau informasi
                   langsung dari orang tua.
     7.1.2 Siswa yang sakit 2 hari harus disertai dengan MC/surat
                   berobat dari dokter.
     7.1.3 Surat izin di anggap sah bila di tanda tangani orang
                   tua/wali disertai alamat lengkap dan nomor telepon.

   7.2   Izin Siswa Pulang
     7.2.1    Siswa yang diberikan surat izin pulang adalah siswa
                    yang benar-benar sakit atau siswa yang di jemput oleh
                    orang tuanya untuk kepentingan keluarga.
     7.2.2    Siswa izin pulang karena sakit dan kepentingan lainnya
                    dapat mengambil surat dari guru piket serta ditanda
                    tangani oleh wali kelas, guru mapel dan guru piket

   7.3   Izin Siswa di Perusahaan
     7.3.1    Siswa yang izin dari perusahaan atau sedang dalam
                    masa praktek agar diberikan izin untuk mengikuti
                    kegiatan yang membawa nama sekolah.
     7.3.2    Surat izin di keluarkan oleh Kesiswaan dan HUMAS
                    diurus oleh guru pendamping.
     7.3.3    Surat izin yang di keluarkan oleh Kesiswaan dan
                    HUMAS sah di tanda tangani oleh Wakil Kepala Sekolah
                    Bidang HUMAS SMK Negeri 7 Batam.
     7.3.4    Guru pendamping kegiatan wajib menyerahkan
                    permohonan izin kepada pembimbing siswa di
                    perusahaan dan pemberitahuan kepada pihak Humas.

   7.4   Dispensasi Siswa
     7.4.1   Siswa yang mendapatkan dispensasi adalah siswa yang
                   mengikuti lomba atau pelatihan yang bertujuan
                   membawa nama sekolah.
     7.4.2   Dispensasi di urus oleh guru pendamping kegiatan
                   tersebut.

                                   3</pre>
     </section>
     <section class="pdf-page" data-page="9">
      <div class="page-head">
       <span>Halaman 9</span>
       <span class="page-label">Halaman 9</span>
      </div>
      <pre class="source-text">
     7.4.3    Siswa yang mendapatkan dispensasi di anggap hadir
               dalam kegiatan pembelajaran.
     7.4.4    Siswa yang mendapatkan dispensasi setiap tugas dan
               nilai-nilai yang tertinggal diberikan kemudahan dalam
               penyelesaiannya.

   7.5   Izin Membesuk Orang Sakit
      Bila ada teman atau guru sedang sakit, maka membesuk hanya
      boleh di lakukan setelah pulang sekolah atau di luar jam pelajaran.

   7.6   Izin Takziah
      Jika yang meninggal:
      7.6.1    Guru / TU SMK Negeri 7 Batam, maka semua
                keluarga besar SMK Negeri 7 Batam ( seluruh guru, TU
                dan Siswa) takziah dan dilakukan setelah apel.
      7.6.2    Jika yang meninggal keluarga dari guru SMK Negeri
                7 Batam Yang beragama islam maka yang wajib
                menghadiri : Kepala sekolah, Wakasek dan guru-guru
                yang tidak ada jam, semua guru PAI dan siswa
                diwakili oleh rohis dan perwakikan pengurus osis.
      7.6.3    Jika yang meninggal keluarga dari guru SMK Negeri
                7 Batam yang beragama Kristen maka yang wajib
                menghadiri : Kepala sekolah, Wakasek dan guru-guru
                yang tidak ada jam, semua guru pendidikan agama
                Kristen dan siswa diwakili oleh rokris/BPH dan
                perwakikan pengurus osis.
      7.6.4    Jika siswa yang beragama islam meninggal dunia
                maka yang takziah adalah : semua siswa dan guru-guru
                dalam satu jurusan dan guru PAI, Rohis dan perwakilan
                pengurus osis serta guru yang tidak ada jam.
      7.6.5    Jika siswa yang beragama kristen meninggal dunia
                maka yang takziah adalah: semua siswa dan guru-guru
                dalam satu jurusan dan guru agama kristen serta rokris
                dan perwakilan pengurus osis serta guru yang tidak ada
                jam.
      7.6.6    Jika orang tuanya siswa beragama islam meninggal
                maka yang takziah: siswa yang ada dalam satu kelas,
                perwakilan guru agama islam, walas, Kaprodi,
                perwakilan rohis dan pengurus osis serta guru yang
                tidak ada jam.
      7.6.7    Orang tua siswa kristen yang meninggal dunia maka
               yang takziah adalah: semua siswa dalam satu kelas,
               walas, perwakilan guru agama kristen, Kaprodi, rokris
                dan pengurusan osis serta guru yang tidak ada jam.
      7.6.8     Sumbang duka dari seluruh siswa dikumpulkan
                                4</pre>
     </section>
     <section class="pdf-page" data-page="10">
      <div class="page-head">
       <span>Halaman 10</span>
       <span class="page-label">8. Kewajiban</span>
      </div>
      <pre class="source-text">oleh anggota OSIS diberikan kepada wali kelas dan
                   serahkan kepada yang berduka.

<span class="anchor" id="bab-8"></span>8.   Kewajiban
   8.1 Kewajiban Siswa
      8.1.1  Siswa wajib mengikuti seluruh kegiatan pagi (Upacara senin
                 dan hari besar Nasional, apel jurusan, sholat
                 dhuha/Mentoring, BTS, Senam, Sosialisasi, gotong royong
                 dan Budi Pekerti/ Rokris) setiap hari di lapangan.
      8.1.2  Seluruh siswa berkewajiban membersihkan ruangan
                 kelas sebelum dan sesudah belajar.
      8.1.3  Siswa harus berambut pendek sesuai dengan SOP.
      8.1.4  Siswi yang berambut panjang harus diikat rapi.
      8.1.5  Siswi yang berjilbab wajib mengenakan jilbab
                 menyesuaikan seragam yang ditentukan dalam
                 SOP.
      8.1.6  Siswa wajib mempunyai kelengkapan belajar dan
                 penunjang lainnya.
      8.1.7  Siswa wajib menjaga suasana kekeluargaan sesama
                 siswa ,bapak dan ibu guru, kepala sekolah dan staf tata
                 usaha.
      8.1.8  Siswa wajib menjaga nama baik diri sendiri ,keluarga
                 dan sekolah
      8.1.9  Siswa wajib taat dan patuh serta menghormati orang
                 tua, guru dan tenaga kependidikan sekolah.
      8.1.10 Siswa wajib menjalankan perintah agamanya masing-
                 masing.
      8.1.11 Siswa wajib berperan serta aktif melaksanakan dan
                 menjaga 7 K (Keamaanan, Ketertiban, Kebersihan,
                 Keindahan, Kesehatan, Kekeluargaan, Keharmonisan).
      8.1.12 Siswa wajib berpartisipasi setiap kegiatan yang
                 diadakan Osis.
      8.1.13 Siswa wajib ikut bertanggung jawab atas pemeliharaan
                 gedung, halaman, perabot dan segenap peralatan
                 sekolah.
      8.1.14 Siswa kelas sepuluh (X) wajib mengikuti kegiatan
                 ekstrakurikuler (minimal 1).

                                  5</pre>
     </section>
     <section class="pdf-page" data-page="11">
      <div class="page-head">
       <span>Halaman 11</span>
       <span class="page-label">9. Hak Setiap Siswa</span>
      </div>
      <pre class="source-text">
      8.1.15   Bagi siswa yang menggunakan Sepeda Motor wajib
                    memiliki SIM, memakai Helm, standar dan Sticker
                    SMKN 7 Batam yang ditempel dikendaraan.

   8.2   Kewajiban Orang tua/ Wali
      8.2.1   Membantu mengawasi tingkah laku anaknya baik di
                   rumah, maupun di lingkungan pergaulan.
      8.2.2   Memperhatikan dan mengawasi anak dalam belajar di
                   rumah.
      8.2.3   Orang tua bekerjasama dengan pihak sekolah untuk
                   memajukan belajar anak.
      8.2.4   Orang tua berkomunikasi dengan pihak sekolah
                   tentang kemajuan belajar anak.
      8.2.5   Orang tua wajib datang apabila dipanggil oleh pihak
                   sekolah.

<span class="anchor" id="bab-9"></span>9.   Hak Setiap Siswa
   9.1 Setiap siswa mendapat perlakuan / pelayanan yang sama
          sepanjang tidak melanggar tata tertib.
   9.2 Setiap siswa berhak mengikuti pelajaran selama tidak melanggar
          tata tertib.
   9.3 Setiap siswa secara individu / kelompok berhak menggunakan
          fasilitas yang ada, sesuai dengan ketentuan yang berlaku.
   9.4 Setiap siswa berhak mengikuti kegiatan ekstra kurikuler kegiatan
          yang diadakan oleh sekolah.

<span class="anchor" id="bab-10"></span>10. Larangan Siswa
  10.1 Tidak diizinkan pinjam atau minjamkan kendaraan pribadi kepada
         orang lain / siswa lainnya tanpa izin dari Wali Kelas, Kaprodi /
         Waka.Kesiswaan.
  10.2 Tidak diizinkan duduk-duduk baik sendiri maupun berkelompok di
         Area parkir.
  10.3 Siswa diizinkan ketoilet sendiri (tidak bersama teman) dan tidak
         berlama-lama ditoilet.
  10.4 Tidak diizinkan membawa Gitar ke dalam kelas diluar
         pembelajaran seni musik.
  10.5 Meninggalkan sekolah selama pelajaran berlangsung tanpa izin.
  10.6 Berkelahi dan main hakim sendiri , membully.
  10.7 Membawa komik, majalah, tabloid, VCD porno atau alat lain yang
         tidak ada kaitannya dengan pelajaran, apalagi porno di dalam
         memori HP/VCD akan mendapatkan tindakan keras.
  10.8 Mencoret/merusak; tembok, pintu, jendela, meja, kursi, serta
         sarana dan prasana sekolah dengan tip-ex, spidol, pylox dan yang
         lainnya.
  10.9 Bermain bola pada waktu istirahat atau bukan pada waktu
         pelajaran olah raga.
                                   6</pre>
     </section>
     <section class="pdf-page" data-page="12">
      <div class="page-head">
       <span>Halaman 12</span>
       <span class="page-label">11. Konflik Siswa</span>
      </div>
      <pre class="source-text">
  10.10 Bermain kartu atau judi di lingkungan sekolah.
  10.11 Membawa minum-minuman keras di sekolah maupun di luar
          sekolah.
  10.12 Membawa senjata tajam, dan benda-benda lain yang dapat
          membahayakan orang lain.
  10.13 Memakai perhiasan dan aksesoris, kecuali jam tangan. Menaruh
          dompet yang berisi uang, surat-surat berharga dan dokumen
          berharga sembarangan atau meninggalkannya di dalam kelas / di
          luar kelas
  10.14 Menitipkan helm atau tas dimeja piket atau ruang guru lainnya.
  10.15 Membawa sepeda motor yang tidak dikunci double (gembok).
  10.16 Siswa tidak dibenarkan parkir kendaraan diluar lokasi SMK
          Negeri 7 Batam.
  10.17 Siswa tidak diperkenankan nongkrong/merokok diwarung, rumah
          warga dan tempat tempat lainnya pada jam sekolah dan saat
          memakai seragam sekolah.
  10.18 Siswa / siswi dilarang mewarnai rambut, mewarnai kuku, kuku
          panjang, memakai kosmetik bagi siswa putri, mengecilkan
          seragam sekolah.

<span class="anchor" id="bab-11"></span>11. Konflik Siswa
    11.1 Bila terjadi pertengkaran antar siswa di SMK Negeri 7 Batam,
          maka siswa yang mengetahui / terlibat dalam pertengkaran wajib
          lapor kepada Kesiswaan / Bapak Ibu Guru.
    11.2 Bila terjadi konflik antar sekolah, maka siswa yang mengetahui /
          terlibat dalam pertengkaran wajib lapor kepada petugas
          Kesiswaan / Bapak Ibu Guru.
    11.3 Jika terjadi perkelahian di lingkungan sekolah, maka yang
          memukul / bertindak lebih dahulu dinyatakan bersalah dan jika
          masalah berkelanjutan pendidikan dikembalikan kepada
          Orangtua.
    11.4 Jika terjadi perkelahian dengan pihak luar, yang berakibat luas
          maka yang terbukti bersalah, tanggung jawab pendidikan siswa
          tersebut dikembalikan ke orang tua.

<span class="anchor" id="bab-12"></span>12. Kerajinan
  12.1 Terlambat
        Ketentuan pelanggaran :
           Satu (1) x :Pembinaan  dengan wali  kelas  (Bukti
                        otentik, membersihkan dan merawat lingkungan sekolah, melatih
            kebugaran tubuh dan kekuatan fisik).
           Dua (2) x : Pembinaan dengan wali kelas dan BK
                        (Bukti otentik, membersihkan dan merawat lingkungan
                        sekolah, melatih kebugaran tubuh dan kekuatan fisik)
                                   7</pre>
     </section>
     <section class="pdf-page" data-page="13">
      <div class="page-head">
       <span>Halaman 13</span>
       <span class="page-label">13. Kerapian</span>
      </div>
      <pre class="source-text">
           Tiga (3) x : Pembinaan dengan wali kelas, BK,dan  Kaprodi.
                        (Bukti otentik dan Panggilan orang tua dengan surat
                        perjanjian, membersihkan dan merawat lingkungan sekolah,
                        melatih kebugaran tubuh dan kekuatan fisik).
           Empat (4) : Pembinaan dengan Wali Kelas, BK, Kaprodi, dan
                        Waka Kesiswaan(Ikut latihan PBB).

  12.2 Cabut
        Ketentuan pelanggaran :
                 Pelanggaran                         Keterangan
                                           Pembinaan dengan walikelas
           Cabut PBM                       (Bukti otentik, PLH 1 hari: max
                                           3 jam)
                                           Pembinaan dengan walikelas
           Cabut keluar lingkungan         (Bukti otentik, Perjanjian siswa
           sekolah                         PLH 3 hari: max 3 jam)

    12.3 Alfa
         Ketentuan pelanggaran :
        Satu (1) x : Pembinaan dengan wali kelas.
        Dua (2) x : Pembinaan dengan wali kelas disertai surat
         perjanjian
        Tiga (3) x : Pembinaan dengan wali kelas (Bukti otentik, poin
         dan panggilan Orang tua dengan surat perjanjian).

<span class="anchor" id="bab-13"></span>13. Kerapian
    13.1 Seragam
         13.1.1  Siswa wajib menggunakan pakaian seragam SMK
                 Negeri 7 Batam beserta atributnya lengkap dalam
                 keadaan bersih dan rapi.
         13.1.2  Hari Senin seragam putih abu dan atribut lengkap,
                 Selasa memakai seragam PDH lengkap, Rabu memakai
                 seragam pramuka dan Kamis seragam batik/ Olahraga
                 (menyesuaikan kegiatan), Jum&rsquo;at memakai baju melayu.
         13.1.3  Pada saat praktik siswa wajib menggunakan pakaian
                 praktik yang telah ditetapkan dan mentaati semua
                 peraturan yang telah ditetapkan oleh jurusan masing-
                 masing.

                                     8</pre>
     </section>
     <section class="pdf-page" data-page="14">
      <div class="page-head">
       <span>Halaman 14</span>
       <span class="page-label">Halaman 14</span>
      </div>
      <pre class="source-text">13.1.4   Seragam sekolah harus lengkap dengan identitas
               (badge, tanda pengenal lokasi sekolah, logo jurusan,
               nama siswa, memakai kaos kaki putih, ikat pinggang
               hitam, sepatu hitam, jilbab berwarna putih polos,
               maupun kelengkapan lainnya), tidak boleh memakai
               jaket selama pelajaran berlangsung kecuali sakit parah.
      13.1.5   Siswa yang berkunjung ke sekolah di luar jam
               belajar supaya berpakaian yang sopan/rapi,
               bersepatu dan dilarang memakai sandal dan kaos
               oblong.

   Ketentuan pelanggaran :
    Pelanggaran                       Keterangan
         1x                   siswa diberi peringatan<br>
         2x                  siswa diberi peringatan dan dikenakan sangsi<br>
                               siswa diberi pembinaan,dikenakan sangsi
         3x.                dan panggilan orang tua

13.2 Sepatu
     13.2.1  Razia sandal TIDAK DIKEMBALIKAN.
     13.2.2  Razia sepatu standar (tidak sesuai dengan harinya) dan
             Razia sepatu yang tidak standar.
    Pelanggaran                       Keterangan
        1-2x                Jangka waktu pengambilan sepatu setelah
                            melakukan pembinaan 1 Hari (max 1 Jam/hari)<br>
                            sepatu tidak akan dikembalikan, akan di
         3x                 sumbangkan ke panti asuhan atau ke mesjid dan
                            sepatu yang sudah tidak layak akan di musnahkan
                            oleh Kesiswaan dan dikenakan poin

13.3 Rambut, kuku, asesoris, kosmetik
     Siswa laki-laki selalu berambut pendek (Model Rambut TNI 0-1-0).
     Ketentuan pelanggaran :
    Pelanggaran                         Keterangan
         1x                       diperingatkan dan dikenakan poin<br>
                                  dipotong/ disita/ dibersihankan 
         2x.                    oleh petugas dan
                                  dikenakan poin
  Untuk rambut putra setiap tanggal 8 di wali kelas, tanggal 9 di
  kepala program, dan tanggal 10 setiap bulannya langsung
  tindakan oleh kesiswaan.

                              9</pre>
     </section>
     <section class="pdf-page" data-page="15">
      <div class="page-head">
       <span>Halaman 15</span>
       <span class="page-label">14. Pindah / Mengundurkan Diri</span>
      </div>
      <pre class="source-text"><span class="anchor" id="bab-14"></span>14. Siswa Pindah, Mengundurkan Diri, Dikembalikan ke Orang Tua
    Siswa, Istirahat dan pelanggaran berat
    14.1 Siswa Pindah
         Siswa dinyatakan pindah dari SMKN 7 Batam jika orang tua siswa
         tersebut mengajukan permohonan pindah yang ditandatangani
         oleh orang tuanya diatas materai.
    14.2 Siswa Mengundurkan Diri
         Siswa dinyatakan mengundurkan diri dari SMKN 7 Batam jika
         orang    tua  siswa    tersebut   mengajukan      permohonan
         mengundurkan diri yang ditandatangani oleh orang tuanya diatas
         materai.
    14.3 Siswa dikembalikan ke Orang Tua
         Siswa akan dikembalikan ke orang tuanya jika siswa tersebut
         telah melakukan bobot pelanggaran berat poin sebesar 1300.
    14.4 Siswa Istirahat
         Siswa diizinkan mengajukan istirahat sekolah jika kondisinya sakit
         atau karena bencana alam sehingga siswa tersebut tidak bisa
         datang ke sekolah, izin istirahat tidak berlaku karena siswa sering
         absen atau karena nilai tidak lulus / kegagalan akademik.
    14.5 Siswa dengan pelanggaran berat
         Jika siswa tersebut melakukan tindakan asusila (pencabulan,
         pemerkosaan, hamil diluar nikah, ketahuan melakukan hubungan
         seksual) dan tindakan pidana (narkoba, mencuri lebih dari sekali,
         jambret, tawuran yang berakibat fatal) maka orang tua diwajibkan
         untuk mengajukan pindah sekolah.
<span class="anchor" id="bab-15"></span>15. Tertib Berkendaraan
    15.1 Sosialisasi pada saat apel pagi.
    15.2 Edaran ke Orang tua/ Wali murid.
    15.3 Pemulangan siswa dengan mencatat nama siswa, dan wali kelas
          menginformasikan ke orang tua.
          Ketentuan pelanggaran :
          15.3.1  Helm
            Pelanggaran                     Keterangan
                          dipulangkan dan pembinaan wali  kelas
                 1x.      (Bukti otentik dan surat perjanjian).
                          dipulangkan dan kembali ke sekolah bersama
                          dengan orang tua, <br>
                 2x.      pembinaan dengan wali
                          kelas (Bukti     otentik, surat
                          perjanjian, PLH 2 hari: max 1 jam/hari).

                                    10</pre>
     </section>
     <section class="pdf-page" data-page="16">
      <div class="page-head">
       <span>Halaman 16</span>
       <span class="page-label">16. Keamanan Lingkungan</span>
      </div>
      <pre class="source-text">15.3.2   Knalpot Racing
             Pelanggaran                    Keterangan

                  1x                   dipulangkan dan pembinaan wali kelas
                                       (.Bukti otentik dan surat perjanjian).
                                       dipulangkan dan kembali ke sekolah bersama<br>
                  2x                   dengan orang tua, pembinaan dengan wali
                                       kelas (Bukti     otentik, surat
                                       perjanjian, PLH 2 hari: max 1.5 jam/hari).

<span class="anchor" id="bab-16"></span>16. Keamanan Lingkungan
    16.1 Setiap siswa ikut bertanggung jawab tercipta dan terpeliharanya
         keamanan di kelas maupun di lingkungan sekolah
    16.2 Setiap siswa ikut menjaga dan memelihara sarana prasarana
         sekolah
    16.3 Semua kendaraan agar diparkir di tempat yang disediakan
    16.4 Pengamanan hak milik pribadi menjadi tanggung jawab siswa
         oleh sebab itu bila terjadi kehilangan, sekolah tidak
         berkewajiban menggantinya
    16.5 Setiap siswa tidak diperkenankan berada di area lingkungan
         parkir
    16.6 Kendaraan dapat dikeluarkan dari tempat parkir jika membawa
         surat keterangan yang ditandatangani oleh Guru Pengajar / Piket
         / Walas / Wakasek kurikulum
<span class="anchor" id="bab-17"></span>17. Handphone (HP)
    17.1 Siswa dilarang membawa HP kesekolah (Jika siswa ingin
         mengubungi orang tua dipersilahkan menemui operator sekolah
         atau jika orang tua mau berkomunikasi dengan siswanya
         silahkan ke wali kelasnya masing-masing.
    17.2 Tertangkap membawa HP ke Sekolah.
         17.2.1 Pembinaan oleh wali kelas.
         17.2.2 PLH pembinaan 1 hari (Max 1 jam/hari), poin dan
                 setelah selesai PLH HP dikembalikan.
         17.2.3 Surat perjanjian di tanda tangani orang tua dan wali
                 kelas.
         17.2.4 Adm (Bukti otentik, Surat perjanjian, kronologi, Surat
                 panggilan orang tua).

                                  11</pre>
     </section>
     <section class="pdf-page" data-page="17">
      <div class="page-head">
       <span>Halaman 17</span>
       <span class="page-label">18. Merokok</span>
      </div>
      <pre class="source-text"><span class="anchor" id="bab-18"></span>18. Merokok atau membawa rokok kesekolah
    18.1 Panggilan orang tua oleh wali kelas.
    18.2 PLH Pembinaan 1 hari (Max 1 jam/hari) dan poin
    18.3 Surat Perjanjian di tanda tangani orang tua dan wali kelas
    18.4 Adm (Bukti otentik, Surat perjanjian, kronologi dan Surat
         panggilan orang tua)

<span class="anchor" id="bab-19"></span>19. Lain-lain
    19.1 Apabila orangtua tidak memenuhi undangan sekolah, maka siswa
          yang bersangkutan (berkasus) tidak diperkenankan mengikuti
          pelajaran (mengikuti pembinaan PLH) sampai Orangtua / Wali
          murid datang ke sekolah
    19.2 Sebelum sanksi dilaksanakan dengan baik ,siswa tidak di
          benarkan mengikuti PBM.
    19.3 Selama siswa menjalani pembinaan, Absensi siswa adalah P
          (pembinaan)

                                     12</pre>
     </section>
     <section class="pdf-page" data-page="18">
      <div class="page-head">
       <span>Halaman 18</span>
       <span class="page-label">20. Penilaian Kepribadian</span>
      </div>
      <pre class="source-text">19.4 Untuk mengurangi jumlah bobot pelanggaran dikompensasikan
         dengan minta tugas dari wali kelas diketahui guru bimbingan
         konseling dan Waka Kesiswaan. Setiap kali meminta kompensasi
         siswa, penindak disiplin harus mencatatnya pada buku catatan
         pelanggaran, besar pengurangan bobot ditentukan dari
         keseriusan dan hasil yang telah dilakukan siswa, dengan nilai
         setiap pengurangan bobot rentangnya 0 &ndash; 50
<span class="anchor" id="bab-20"></span>20. Komponen Penilaian Kepribadian Siswa
    Komponen penilaian kepribadian siswa meliputi :
    20.1 Kelakuan atau sikap/ perilaku
    20.2 Kerajinan, kebersihan dan ketaatan/ kepatuhan
    20.3 Kerapian, kebersihan dan keindahan.

<span class="anchor" id="bab-21"></span><h3>21. Kriteria Penilaian Kepribadian untuk Nilai Rapor</h3>

<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Kepribadian<br>Yang Dinilai</th>
            <th>Jumlah Bobot</th>
            <th>Nilai Huruf</th>
            <th>Keterangan</th>
        </tr>
    </thead>

    <tbody>
        <tr>
            <td rowspan="5">1</td>
            <td rowspan="5">Kelakuan</td>
            <td>0</td>
            <td>A</td>
            <td>Baik Sekali</td>
        </tr>
        <tr>
            <td>0 – 100</td>
            <td>B</td>
            <td>Baik</td>
        </tr>
        <tr>
            <td>101 – 500</td>
            <td>C</td>
            <td>Cukup</td>
        </tr>
        <tr>
            <td>501 – 700</td>
            <td>D</td>
            <td>Kurang</td>
        </tr>
        <tr>
            <td>Lebih dari 700</td>
            <td>E</td>
            <td>Kurang Sekali</td>
        </tr>
        <tr>
            <td rowspan="5">2</td>
            <td rowspan="5">Kerajinan</td>
            <td>0</td>
            <td>A</td>
            <td>Baik Sekali</td>
        </tr>
        <tr>
            <td>0 – 100</td>
            <td>B</td>
            <td>Baik</td>
        </tr>
        <tr>
            <td>101 – 500</td>
            <td>C</td>
            <td>Cukup</td>
        </tr>
        <tr>
            <td>501 – 700</td>
            <td>D</td>
            <td>Kurang</td>
        </tr>
        <tr>
            <td>Lebih dari 700</td>
            <td>E</td>
            <td>Kurang Sekali</td>
        </tr>
        <tr>
            <td rowspan="5">3</td>
            <td rowspan="5">Kerapian</td>
            <td>0</td>
            <td>A</td>
            <td>Baik Sekali</td>
        </tr>
        <tr>
            <td>0 – 100</td>
            <td>B</td>
            <td>Baik</td>
        </tr>
        <tr>
            <td>101 – 500</td>
            <td>C</td>
            <td>Cukup</td>
        </tr>
        <tr>
            <td>501 – 700</td>
            <td>D</td>
            <td>Kurang</td>
        </tr>
        <tr>
            <td>Lebih dari 700</td>
            <td>E</td>
            <td>Kurang Sekali</td>
        </tr>
    </tbody>
</table>
    Catatan:
    Jumlah bobot pelanggaran kelakuan, kerajinan dan kerapian &gt; 700,
    mendapatkan predikat kurang sekali dan dapat direkomendasikan tidak
    naik kelas/ tidak boleh ikut ujian semester.

                                 13</pre>
     </section>
     <section class="pdf-page" data-page="19">
      <div class="page-head">
       <span>Halaman 19</span>
       <span class="page-label">22. Daftar Pelanggaran &amp; Pembinaan</span>
      </div>
      <pre class="source-text">
    <span class="anchor" id="bab-22"></span><h3>22. DAFTAR PENILAIAN KEPRIBADIAN DAN PEMBINAAN</h3>
    <h4>22.1 Kelakuan</h4>

    <table class="tabel-kepribadian">
        <thead>
            <tr>
                <th>No.</th>
                <th>Jenis Pelanggaran</th>
                <th>Poin</th>
                <th>Pembinaan<br>(1 Jam/Hari)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>Mengedar/pemakai narkoba atau barang haram lainnya di dalam dan di luar lingkungan sekolah.</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr>
                <td>2</td>
                <td>Berurusan dengan pihak berwajib karena melakukan kejahatan/kriminalitas.</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr>
                <td>3</td>
                <td>Tindakan perencanaan dan penyerangan atau tawuran terhadap sekelompok orang, sekolah atau lembaga lainnya.</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr>
                <td>4</td>
                <td>Mencabuli, menghamili/hamil/menikah dan melakukan penyimpangan seksual selama tercatat sebagai siswa/i SMKN 7 Batam.</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr>
                <td>5</td>
                <td>Terlibat perilaku seksual (jual diri, melakukan hubungan intim dengan orang lain atau siswa SMKN 7 Batam, video seksual dan lain-lain).</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr>
                <td rowspan="4">6</td>
                <td rowspan="4">Mengancam/melawan/memukul Kepala Sekolah, Guru, Tenaga Kependidikan di dalam dan di luar lingkungan sekolah. (Berdasarkan analisis kasus)</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr><td>1000</td><td>25 Hari</td></tr>
            <tr><td>800</td><td>20 Hari</td></tr>
            <tr><td>500</td><td>10 Hari</td></tr>
            <tr>
                <td rowspan="4">7</td>
                <td rowspan="4">Mengambil barang yang bukan miliknya (mencuri), menyeludupkan barang hasil curian baik barang milik sekolah atau perorangan/individu di dalam dan di luar lingkungan sekolah dan terlibat dalam komplotan pencurian di lokasi sekolah maupun di luar lingkungan sekolah. (Berdasarkan analisis kasus)</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr><td>1000</td><td>25 Hari</td></tr>
            <tr><td>800</td><td>20 Hari</td></tr>
            <tr><td>500</td><td>10 Hari</td></tr>
            <tr>
                <td rowspan="4">8</td>
                <td rowspan="4">Bermesraan, berbuat tidak sopan di lingkungan sekolah atau di luar lingkungan sekolah dengan menggunakan atribut sekolah atau identitas lainnya. (Berdasarkan analisis kasus)</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr><td>1000</td><td>25 Hari</td></tr>
            <tr><td>800</td><td>20 Hari</td></tr>
            <tr><td>500</td><td>10 Hari</td></tr>
            <tr>
                <td rowspan="4">9</td>
                <td rowspan="4">Melakukan/terlibat tindakan bullying terhadap teman di dalam maupun di luar lingkungan sekolah, baik melalui media sosial ataupun secara langsung. (Berdasarkan analisis kasus)</td>
                <td>1300</td>
                <td>30 Hari</td>
            </tr>
            <tr><td>1000</td><td>25 Hari</td></tr>
            <tr><td>800</td><td>20 Hari</td></tr>
            <tr><td>500</td><td>10 Hari</td></tr>
        </tbody>
    </table>
                                    14</pre>
     </section>
     <section class="pdf-page" data-page="20">
      <div class="page-head">
       <span>Halaman 20</span>
       <span class="page-label">Halaman 20</span>
      </div>
      <pre class="source-text">
<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Pelanggaran</th>
            <th>Poin</th>
            <th>Pembinaan<br>(1 Jam/Hari)</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td rowspan="4">10</td>
            <td rowspan="4">Menyebarkan isu / hoax berupa fitnah (perbuatan yang tidak benar) dan provokasi dengan tujuan untuk mempengaruhi siswa lain (baik melalui tulisan, Poster, Spanduk &amp; media lainnya) yang menyebabkan kondisi kurang kondusif, gerakan demo atau mogok belajar dll. (Berdasarkan analisis kasus)</td>
            <td>1300</td><td>30 Hari</td>
        </tr>
        <tr><td>1000</td><td>25 Hari</td></tr>
        <tr><td>800</td><td>20 Hari</td></tr>
        <tr><td>500</td><td>10 Hari</td></tr>
        <tr>
            <td rowspan="4">11</td>
            <td rowspan="4">Bermain judi, judi online dan game online di dalam dan luar lingkungan sekolah. (Berdasarkan analisis kasus)</td>
            <td>1300</td><td>30 Hari</td>
        </tr>
        <tr><td>1000</td><td>25 Hari</td></tr>
        <tr><td>800</td><td>20 Hari</td></tr>
        <tr><td>500</td><td>10 Hari</td></tr>
        <tr>
            <td rowspan="4">12</td>
            <td rowspan="4">Dengan sengaja mengubah, merusak, memalsukan raport, buku tatib atau dokumen penting lainnya yang berhubungan dengan sekolah. (Berdasarkan analisis kasus)</td>
            <td>1300</td><td>30 Hari</td>
        </tr>
        <tr><td>1000</td><td>25 Hari</td></tr>
        <tr><td>800</td><td>20 Hari</td></tr>
        <tr><td>500</td><td>10 Hari</td></tr>
        <tr>
            <td rowspan="4">13</td>
            <td rowspan="4">Berbicara tidak sopan, menulis kata-kata yang tidak sopan, tulisan porno atau gambar porno. (Berdasarkan analisis kasus)</td>
            <td>1300</td><td>30 Hari</td>
        </tr>
        <tr><td>1000</td><td>25 Hari</td></tr>
        <tr><td>800</td><td>20 Hari</td></tr>
        <tr><td>500</td><td>10 Hari</td></tr>
        <tr><td>14</td><td>Melanggar Tatib di Industri / prakerin dikembalikan ke sekolah untuk kedua kali</td><td>1000</td><td>25 Hari</td></tr>
        <tr><td>15</td><td>Terlibat Cyber Crime (Penyebaran Hoax, asusila, peretasan, penipuan &amp; penggelapan)</td><td>1000</td><td>25 Hari</td></tr>
        <tr><td>16</td><td>Menulis kata-kata, mengupload foto/gambar/video di media sosial yang merusak nama baik SMK Negeri 7 Batam dan civitas akademiknya</td><td>1000</td><td>25 Hari</td></tr>
        <tr><td>17</td><td>Membawa dan mengedarkan/mengirim data foto/video pornografi pada media HP/VCD/CD/DVD/Flashdisk dan buku porno</td><td>1000</td><td>25 Hari</td></tr>
        <tr><td>18</td><td>Memprovokasi perkelahian massal atau perlakuan anarkis terhadap sekolah lain</td><td>1000</td><td>25 Hari</td></tr>
        <tr><td>19</td><td>Berkelahi atau memukul orang/siswa di dalam maupun di luar lingkungan sekolah</td><td>1000</td><td>25 Hari</td></tr>
        <tr><td>20</td><td>Terlibat tawuran/perkelahian massal di lingkungan sekolah atau sekitarnya</td><td>1000</td><td>25 Hari</td></tr>
        <tr><td>21</td><td>Membawa senjata tajam atau benda yang berbahaya lainnya tanpa seizin sekolah</td><td>1000</td><td>25 Hari</td></tr>
    </tbody>
</table>
                                   15</pre>
     </section>
     <section class="pdf-page" data-page="21">
      <div class="page-head">
       <span>Halaman 21</span>
       <span class="page-label">Halaman 21</span>
      </div>
      <pre class="source-text">
<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Pelanggaran</th>
            <th>Poin</th>
            <th>Pembinaan<br>(1 Jam/Hari)</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>22</td><td>Terjaring razia Satpol PP</td><td>800</td><td>20 Hari</td></tr>
        <tr><td>23</td><td>Melanggar tatib di perusahaan tempat praktik sehingga dikembalikan ke sekolah untuk pertama kali.</td><td>800</td><td>20 Hari</td></tr>
        <tr><td>24</td><td>Minum–minuman keras di sekolah dan sekitarnya atau di luar lingkungan sekolah</td><td>800</td><td>20 Hari</td></tr>
        <tr><td>25</td><td>Melanggar Tatib di Industri yang sudah ditetapkan (Terlambat/Alpa/Cabut/Tidak Safety)</td><td>500</td><td>10 Hari</td></tr>
        <tr><td>26</td><td>Menolak ditempatkan di Industri yang ditentukan sekolah.</td><td>500</td><td>10 Hari</td></tr>
        <tr><td>27</td><td>Memalsukan tanda tangan Orangtua, Guru, Kepala sekolah atau lainnya</td><td>500</td><td>10 Hari</td></tr>
        <tr><td>28</td><td>Menggunakan HP saat PBM berlangsung dan kegiatan di lapangan tanpa izin dari guru mata pelajaran</td><td>500</td><td>10 Hari</td></tr>
        <tr><td>29</td><td>Berbohong/membuat pernyataan palsu terhadap guru dan staf</td><td>500</td><td>10 Hari</td></tr>
        <tr><td>30</td><td>Membawa dan merokok atau vape (Vaping) di luar dan di dalam lingkungan sekolah.</td><td>500</td><td>10 Hari</td></tr>
        <tr><td>31</td><td>Melakukan live di media sosial menggunakan seragam sekolah pada jam sekolah (06.45 - 16.15 WIB)</td><td>300</td><td>7 Hari</td></tr>
        <tr><td>32</td><td>Menginjak rumput dan merusak tanaman di lingkungan sekolah.</td><td>300</td><td>7 Hari</td></tr>
        <tr><td>33</td><td>Merusak bangunan dan sarana prasarana sekolah atau mengotorinya. (Skala kecil: mencoret dinding/meja, merusak pintu/jendela dan lain-lain)</td><td>300</td><td>7 Hari</td></tr>
        <tr><td>34</td><td>Menerobos/meloncat pagar sekolah atau tidak masuk/keluar melewati pintu gerbang utama.</td><td>300</td><td>7 Hari</td></tr>
        <tr><td>35</td><td>Menggunakan knalpot racing/tidak standar</td><td>300</td><td>7 Hari</td></tr>
        <tr><td>36</td><td>Nongkrong diluar sekolah menggunakan baju seragam SMK Negeri 7 Batam</td><td>300</td><td>7 Hari</td></tr>
        <tr><td>37</td><td>Melindungi teman yang berbuat salah dan atau menyembunyikannya</td><td>250</td><td>6 Hari</td></tr>
        <tr><td>38</td><td>Menggunakan HP bermain Game dilingkungan sekolah</td><td>200</td><td>5 Hari</td></tr>
        <tr><td>39</td><td>Melakukan tindakan yang dapat mengakibatkan cidera fisik seperti (memanjat pohon, melompat dari ketinggian, memanjat atap dan tindakan berbahaya lainnya) Tanpa pengawasan dari guru yang terkait.</td><td>200</td><td>-</td></tr>
    </tbody>
</table>
                                   16</pre>
     </section>
     <section class="pdf-page" data-page="22">
      <div class="page-head">
       <span>Halaman 22</span>
       <span class="page-label">Halaman 22</span>
      </div>
      <pre class="source-text">
<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Pelanggaran</th>
            <th>Poin</th>
            <th>Pembinaan<br>(1 Jam/Hari)</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>40</td><td>Membawa kendaraan bermotor tanpa menggunakan helm SNI</td><td>200</td><td>-</td></tr>
        <tr><td>41</td><td>Ceroboh/lalai tidak menjaga barang milik pribadi dan menyusahkan orang lain</td><td>200</td><td>-</td></tr>
        <tr><td>42</td><td>Parkir sepeda motor sembarangan diluar lingkungan sekolah</td><td>200</td><td>-</td></tr>
        <tr><td>43</td><td>Parkir sepeda motor sembarangan didalam lingkungan sekolah</td><td>100</td><td>-</td></tr>
        <tr><td>44</td><td>Tidur atau tidur-tiduran di dalam atau di luar kelas saat PBM.</td><td>100</td><td>-</td></tr>
        <tr><td>45</td><td>Mengganggu/mengacau di dalam kelas atau di kelas lain.</td><td>100</td><td>-</td></tr>
        <tr><td>46</td><td>Merusakkan barang milik orang lain di dalam dan di luar lingkungan sekolah</td><td>100</td><td>-</td></tr>
        <tr><td>47</td><td>Membaca komik, majalah, novel &amp; sejenisnya saat PBM (kecuali literasi) atau ada izin dari sekolah.</td><td>100</td><td>-</td></tr>
        <tr><td>48</td><td>Berada di tempat parkir/berada di lapangan olahraga/berada di kantin/di luar kelas pada saat PBM (proses belajar mengajar) tanpa izin dari pihak sekolah.</td><td>100</td><td>-</td></tr>
        <tr><td>49</td><td>Membeli makanan di dalam atau di luar pagar sekolah pada saat PBM tanpa izin dari pihak sekolah</td><td>100</td><td>-</td></tr>
        <tr><td>50</td><td>Menyontek, kerjasama dengan teman pada saat ulangan/ujian</td><td>100</td><td>-</td></tr>
        <tr><td>51</td><td>Membuang sampah sembarangan, menginjak rumput, duduk di pot bunga</td><td>100</td><td>-</td></tr>
        <tr><td>52</td><td>Siswa yang tidak memakai atau menggunakan APD/Alat pelindung/K3 pada saat praktek</td><td>100</td><td>-</td></tr>
    </tbody>
</table>
                                    17</pre>
     </section>
     <section class="pdf-page" data-page="23">
      <div class="page-head">
       <span>Halaman 23</span>
       <span class="page-label">Halaman 23</span>
      </div>
      <pre class="source-text">
<h3 class="judul-kepribadian">22.2 Kerajinan</h3>
<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Pelanggaran</th>
            <th>Bobot</th>
            <th>Pembinaan<br>(1 Jam/Hari)</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>1</td><td>Absen (Alpa) lebih dari 15 hari secara komulatif dalam 1 semester dan telah dilakukan pembinaan.</td><td>1000</td><td>30 Hari</td></tr>
        <tr><td>2</td><td>Tidak mengikuti ekstrakurikuler selama 1 semester</td><td>1000</td><td>30 Hari</td></tr>
        <tr><td>3</td><td>Keluar dari Organisasi yang ada di sekolah</td><td>1000</td><td>30 Hari</td></tr>
        <tr><td>4</td><td>Tidak mengikuti senam, budi pekerti dan kegiatan peringatan pada hari besar nasional dan agama yang diadakan sekolah sesuai dengan jadwal.</td><td>250</td><td>-</td></tr>
        <tr><td>5</td><td>Tidak mengikuti kegiatan dalam peringatan tertentu</td><td>200</td><td>-</td></tr>
        <tr><td>6</td><td>Tidak mengikuti upacara bendera pada hari Senin.</td><td>200</td><td>-</td></tr>
        <tr><td>7</td><td>Menghilangkan/tidak membawa / merusakkan / Buku Penilaian Kepribadian.</td><td>100</td><td>-</td></tr>
        <tr><td>8</td><td>Meninggalkan pelajaran tanpa mendapat izin dari guru yang bertugas saat itu (cabut PBM).</td><td>100</td><td>-</td></tr>
        <tr><td>9</td><td>Tidak masuk sekolah tanpa keterangan (alpha).</td><td>75</td><td>-</td></tr>
        <tr><td>10</td><td>Terlambat mengikuti Apel pagi/siang</td><td>50</td><td>-</td></tr>
        <tr><td>11</td><td>Tidak hadir dalam kegiatan ekstra kurikuler tanpa keterangan.</td><td>50</td><td>-</td></tr>
        <tr><td>12</td><td>Tidak mengerjakan PR maupun tugas-tugas lainnya dan tidak membawa alat praktik/seragam praktik</td><td>50</td><td>-</td></tr>
        <tr><td>13</td><td>Tidak melaksanakan shalat Zhuhur/Ashar/Jum'at/kajian putri berjamaah bagi yang muslim/pendalaman alkitab bagi yang Kristen.</td><td>50</td><td>-</td></tr>
        <tr><td>14</td><td>Tidak membawa botol minum/kotak bekal</td><td>25</td><td>-</td></tr>
    </tbody>
</table>

<h3 class="judul-kepribadian">22.3 Kerapian</h3>
<table class="tabel-kepribadian tabel-kerapian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Pelanggaran</th>
            <th>Bobot</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>1</td><td>Bertato atau bertindik</td><td>1200</td></tr>
        <tr><td>2</td><td>Mengecat rambut selain warna hitam.</td><td>500</td></tr>
        <tr><td>3</td><td>Tidak menggunakan sepatu sesuai standar SMK Negeri 7 Batam</td><td>100</td></tr>
        <tr><td>4</td><td>Potongan rambut tidak sesuai dengan aturan sekolah bagi siswa putra</td><td>100</td></tr>
    </tbody>
</table>
                                   18</pre>
     </section>
     <section class="pdf-page" data-page="24">
      <div class="page-head">
       <span>Halaman 24</span>
       <span class="page-label">Halaman 24</span>
      </div>
      <pre class="source-text">
<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Pelanggaran</th>
            <th>Bobot</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>5</td><td>Bentuk pakaian seragam tidak sesuai dengan ketentuan berlaku.</td><td>100</td></tr>
        <tr><td>6</td><td>Tidak berpakaian rapi/baju tidak dimasukan/tidak lengkap atribut</td><td>100</td></tr>
        <tr><td>7</td><td>Makan / minum didalam kelas</td><td>100</td></tr>
        <tr><td>8</td><td>Berambut panjang terurai bagi siswa putri / tidak rapi</td><td>100</td></tr>
        <tr><td>9</td><td>Memakai lipstik/bersolek/menghias kuku (kuteks/inai)/ memakai perhiasan berlebihan bagi siswa putri</td><td>100</td></tr>
        <tr><td>10</td><td>Memakai rok di bawah pinggang, ketat, terbelah ditengah bagi siswa putri.</td><td>100</td></tr>
        <tr><td>11</td><td>Memanjangkan kumis, jenggot, jambang dan kuku.</td><td>100</td></tr>
        <tr><td>12</td><td>Tidak menggunakan manset bagi siswi yang beragama islam</td><td>100</td></tr>
        <tr><td>13</td><td>Apel menggunakan seragam olahraga atau wearpack</td><td>100</td></tr>
        <tr><td>14</td><td>Tidak menggunakan jilbab standar SMKN 7 Batam bagi siswi yang beragama islam</td><td>100</td></tr>
        <tr><td>15</td><td>Memakai anting, kalung dan gelang bagi siswa putra.</td><td>100</td></tr>
    </tbody>
</table>

<h3 class="judul-kepribadian">22.4 Kegiatan Pengurangan Point (PLH)</h3>
<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Kegiatan</th>
            <th>Bobot</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>1</td><td>Sebagai petugas upacara bendera/panitia kegiatan peringatan hari besar nasional/keagamaan</td><td>100</td></tr>
        <tr><td>2</td><td>Mewakili sekolah dalam Lomba tingkat Provinsi/tingkat Nasional</td><td>200</td></tr>
        <tr><td>3</td><td>Mewakili sekolah dalam Lomba tingkat Kec/Kota</td><td>150</td></tr>
        <tr><td>4</td><td>Mewakili sekolah dalam event tertentu yang diadakan oleh Institusi atau Badan penyuluhan dengan Surat Izin yang telah di setujui oleh sekolah</td><td>150</td></tr>
        <tr><td>5</td><td>Memberikan informasi berkaitan pelanggaran siswa</td><td>100</td></tr>
        <tr><td>6</td><td>Kegiatan yang menggunakan fisik berat, misalnya: mencangkul / menggali / mengangkat. Yang dilakukan minimal 1 jam, apabila lebih dari 1 jam merupakan kebijakan dari pendamping PLH. (max: 300 point/hari)</td><td>100</td></tr>
    </tbody>
</table>
                                      19</pre>
     </section>
     <section class="pdf-page" data-page="25">
      <div class="page-head">
       <span>Halaman 25</span>
       <span class="page-label">23. Rentang Bobot Pelanggaran</span>
      </div>
      <pre class="source-text">
<table class="tabel-kepribadian">
    <thead>
        <tr>
            <th>No.</th>
            <th>Jenis Kegiatan</th>
            <th>Bobot</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>7</td><td>Kegiatan membuat tugas terstruktur mata pelajaran tertentu minimal 1 Indikator dalam 1 KD perharinya atau membaca satu judul buku dan dapat menceritakan isinya</td><td>50</td></tr>
        <tr><td>8</td><td>Kegiatan membersihkan lingkungan baik itu sampah, debu, kotoran, dan merapikan letak benda.</td><td>50</td></tr>
        <tr><td>9</td><td>Bagi siswa muslim menghafal satu surat pendek dengan baik dan benar</td><td>50</td></tr>
        <tr><td>10</td><td>Bagi siswa non muslim menghafal 5 ayat dalam kitab suci dengan baik dan benar</td><td>50</td></tr>
    </tbody>
</table>

<span class="anchor" id="bab-23"></span><h3 class="judul-kepribadian">23. Rentang Bobot Pelanggaran Tata Tertib</h3>
<table class="tabel-kepribadian tabel-rentang">
    <thead>
        <tr>
            <th>No.</th>
            <th>Pelaksana (Didampingi)</th>
            <th>Rentang Bobot</th>
            <th>Keterangan</th>
        </tr>
    </thead>
    <tbody>
        <tr><td>1</td><td>Wali kelas dan BK</td><td>0 - 800</td><td>SP I</td></tr>
        <tr><td>2</td><td>Wali kelas, BK dan Ketua Jurusan</td><td>801 - 1000</td><td>SP II</td></tr>
        <tr><td>3</td><td>Wali kelas, BK, Ketua Jurusan dan Kesiswaan</td><td>1001 - 1200</td><td>SP III</td></tr>
        <tr><td>4</td><td>Sidang Majelis Guru dan Kepala Sekolah</td><td>&gt; 1301</td><td>Tinjauan kasus / kesempatan kedua (perjanjian) / dikembalikan kepada Orangtua</td></tr>
    </tbody>
</table>

<span class="anchor" id="bab-24"></span><div class="catatan">
    <h3>24. CATATAN</h3>
    <div class="catatan-item"><strong>26.1</strong> Hal-hal yang belum tercantum di dalam peraturan ini akan ditentukan kemudian.</div>
    <div class="catatan-item"><strong>26.2</strong> Sesuatu yang terjadi di luar ketentuan di atas akan diambil kebijaksanaan melalui rapat manajemen SMK Negeri 7 Batam yang sesuai dengan kondisi pelanggaran yang dibuat.</div>
    <div class="catatan-item"><strong>26.3</strong> Peraturan ini berlaku sejak tanggal ditetapkan. Apabila dikemudian hari terdapat kekeliruan akan ditinjau dan ditetapkan kembali.</div>
</div>
Revisi : 2 Februari 2026
                                   20</pre>
     </section>
     <!-- ===================================================== -->
     <!-- BAGIAN LAMPIRAN SURAT (HALAMAN 26 - 33) SESUAI PDF    -->
     <!-- ===================================================== -->
     
     <style>
        .surat-box { font-family: 'Times New Roman', Times, serif; color: #000; background: #fff; padding: 30px; border: 1px solid #cbd5e1; border-radius: 4px; line-height: 1.5; font-size: 14px; margin-top: 15px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); overflow-x: auto; }
        .kop-surat { text-align: center; border-bottom: 3px solid #000; padding-bottom: 10px; margin-bottom: 20px; }
        .kop-surat h4 { margin: 0; font-size: 14px; font-weight: normal; }
        .kop-surat h3 { margin: 2px 0; font-size: 18px; font-weight: bold; }
        .kop-surat p { margin: 0; font-size: 11px; }
        .surat-title { text-align: center; font-weight: bold; text-decoration: underline; margin-bottom: 20px; font-size: 16px; }
        .surat-ttd { display: flex; justify-content: space-between; margin-top: 30px; text-align: center; }
        .surat-ttd-box { width: 45%; }
        .surat-table { width: 100%; margin: 10px 0; }
        .surat-table td { padding: 4px 0; vertical-align: top; }
     </style>

     <section class="pdf-page" data-page="26">
      <span class="anchor" id="lampiran"></span>
      <div class="page-head">
       <span>Halaman 26</span>
       <span class="page-label">Lampiran 1</span>
      </div>
      <div class="surat-box">
          <div class="kop-surat">
              <h4>PEMERINTAH PROVINSI KEPULAUAN RIAU</h4>
              <h4>DINAS PENDIDIKAN</h4>
              <h3>SMK NEGERI 7 BATAM</h3>
              <p>PERUM SEKAWAN PEMKO<br>KELURAHAN BELIAN KECAMATAN BATAM KOTA - KOTA BATAM<br>NPSN 69774885 NSS 401316012001<br>Telp. (0778) 4805790 Web: smknegeri7batam.sch.id, Email: smknegeri7batam@gmail.com<br>Kode Pos: 29464</p>
          </div>
          <table class="surat-table" style="width: 60%;">
              <tr><td style="width: 80px;">Nomor</td><td>: .../..../Kesiswaan/2026</td></tr>
              <tr><td>Lampiran</td><td>: -</td></tr>
              <tr><td>Panggilan Ke</td><td>: .......................................</td></tr>
          </table>
          <p style="margin-top: 15px;">Kepada Yth,<br>Orang Tua/Wali:<br>...................................................<br>di -<br>Batam</p>
          <p>Dengan hormat,<br>Semoga Bapak/Ibu dalam keadaan sehat selalu dan sukses melakukan kegiatan sehari-hari, dikarenakan ada beberapa hal yang harus disampaikan dengan ini kami mengundang Orangtua dan siswa yang bersangkutan hadir di SMK N 7 Batam pada:</p>
          <table class="surat-table" style="margin-left: 20px; width: 90%;">
              <tr><td style="width: 120px;">Hari/Tanggal</td><td>: ..........................................................................</td></tr>
              <tr><td>Jam</td><td>: ................................................. WIB s.d. Selesai</td></tr>
              <tr><td>Yang ditemui</td><td>: Wali Kelas</td></tr>
              <tr><td>Hal</td><td>: Pembinaan Siswa.</td></tr>
          </table>
          <p>Demikian surat panggilan ini dibuat atas kerjasama yang baik, diucapkan terima kasih.</p>
          <div class="surat-ttd">
              <div class="surat-ttd-box"></div>
              <div class="surat-ttd-box">Batam, .......................... 2026<br>a.n. Kepala Sekolah<br>Wali Kelas,<br><br><br><br>( .......................................... )<br>NIP.</div>
          </div>
      </div>
     </section>

     <section class="pdf-page" data-page="27">
      <div class="page-head">
       <span>Halaman 27</span>
       <span class="page-label">Lampiran 2</span>
      </div>
      <div class="surat-box">
          <div class="kop-surat">
              <h4>PEMERINTAH PROVINSI KEPULAUAN RIAU</h4>
              <h4>DINAS PENDIDIKAN</h4>
              <h3>SMK NEGERI 7 BATAM</h3>
              <p>PERUM SEKAWAN PEMKO<br>KELURAHAN BELIAN KECAMATAN BATAM KOTA - KOTA BATAM<br>NPSN 69774885 NSS 401316012001<br>Telp. (0778) 4805790 Web: smknegeri7batam.sch.id, Email: smknegeri7batam@gmail.com<br>Kode Pos: 29464</p>
          </div>
          <div class="surat-title">SURAT PERJANJIAN SISWA</div>
          <p>Saya yang bertanda tangan dibawah ini:</p>
          <table class="surat-table">
              <tr><td style="width: 150px;">Nama Lengkap</td><td>: ..........................................................................</td></tr>
              <tr><td>Tempat/Tgl Lahir</td><td>: ..........................................................................</td></tr>
              <tr><td>Kelas/Jurusan</td><td>: ..........................................................................</td></tr>
              <tr><td>Kasus</td><td>: ..........................................................................</td></tr>
          </table>
          <p>Berjanji akan mematuhi tata tertib yang berlaku SMKN 7 Batam dan proaktif dalam mengikuti aturan sekolah. Untuk itu saya bersedia :</p>
          <ol style="padding-left: 20px; margin-bottom: 10px;">
              <li>Tidak melakukan perbuatan seperti tersebut di atas</li>
              <li>Menerima sanksi dari sekolah sesuai dengan tata tertib yang berlaku, yaitu:
                  <ol type="a">
                      <li>Bobot pelanggaran sebesar .................... point</li>
                      <li>Kerja PLH selama .................... hari</li>
                      <li>Panggilan orang tua</li>
                      <li>Surat perjanjian bermaterai Rp. 10.000,-</li>
                      <li>Denda berupa barang yang bermanfaat bagi sekolah.</li>
                  </ol>
              </li>
          </ol>
          <p>Demikian surat perjanjian yang ke 1/2/3/terakhir saya buat, jika saya mengulangi lagi perbuatan yang melanggar peraturan sekolah, maka saya bersedia menerima sanksi.</p>
          <ol style="padding-left: 20px; margin-bottom: 20px;">
              <li>Pembinaan dilanjutkan ketingkat<br>
                  O Wali Kelas &nbsp;&nbsp;&nbsp; O Guru BK &nbsp;&nbsp;&nbsp; O Ka. Prodi &nbsp;&nbsp;&nbsp; O Kesiswaan
              </li>
              <li>Dikembalikan kepada orang tua/wali siswa</li>
          </ol>
          <div class="surat-ttd">
              <div class="surat-ttd-box" style="text-align: left;">Saksi-Saksi<br>1. ........................................<br><br>2. ........................................<br><br><br>Orang tua/ wali<br><br>( ........................................ )</div>
              <div class="surat-ttd-box">Batam, ..........................<br>Dengan ini,<br><br><em>Materai 10.000</em><br><br>( .......................................... )<br>(Nama Lengkap)</div>
          </div>
      </div>
     </section>

     <section class="pdf-page" data-page="28">
      <div class="page-head">
       <span>Halaman 28</span>
       <span class="page-label">Lampiran 3</span>
      </div>
      <div class="surat-box">
          <div class="kop-surat">
              <h4>PEMERINTAH PROVINSI KEPULAUAN RIAU</h4>
              <h4>DINAS PENDIDIKAN</h4>
              <h3>SMK NEGERI 7 BATAM</h3>
              <p>PERUM SEKAWAN PEMKO<br>KELURAHAN BELIAN KECAMATAN BATAM KOTA - KOTA BATAM<br>Telp. (0778) 7079492 Email: smknegeri7batam@gmail.com Kode Pos: 29463</p>
          </div>
          <div class="surat-title" style="text-decoration: none;">FORM PEMBINAAN WALI KELAS</div>
          <table class="surat-table" style="margin-bottom: 15px; width: 50%;">
              <tr><td style="width: 100px;">Nama Siswa</td><td>: ...................................................</td></tr>
              <tr><td>Kelas</td><td>: ...................................................</td></tr>
              <tr><td>Wali Kelas</td><td>: ...................................................</td></tr>
          </table>
          
          <table style="width: 100%; border-collapse: collapse; margin-top: 15px; text-align: center; font-size: 12px;" border="1">
              <thead style="background-color: #f1f5f9; font-weight: bold;">
                  <tr>
                      <th rowspan="2" style="padding: 10px; width: 5%;">No</th>
                      <th rowspan="2" style="padding: 10px; width: 15%;">HARI/TANGGAL</th>
                      <th rowspan="2" style="padding: 10px; width: 25%;">PELANGGARAN</th>
                      <th rowspan="2" style="padding: 10px; width: 20%;">PEMBINAAN</th>
                      <th colspan="3" style="padding: 5px;">TANDA TANGAN</th>
                  </tr>
                  <tr>
                      <th style="padding: 5px;">SISWA</th>
                      <th style="padding: 5px;">ORANG TUA</th>
                      <th style="padding: 5px;">WALI KELAS</th>
                  </tr>
              </thead>
              <tbody>
                  <tr><td style="padding: 20px;"></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                  <tr><td style="padding: 20px;"></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                  <tr><td style="padding: 20px;"></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                  <tr><td style="padding: 20px;"></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                  <tr><td style="padding: 20px;"></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
              </tbody>
          </table>
      </div>
     </section>

     <section class="pdf-page" data-page="29">
      <div class="page-head">
       <span>Halaman 29</span>
       <span class="page-label">Lampiran 4</span>
      </div>
      <div class="surat-box">
          <div class="kop-surat">
              <h4>PEMERINTAH PROPINSI KEPULAUAN RIAU</h4>
              <h4>DINAS PENDIDIKAN</h4>
              <h3>SMK NEGERI 7 BATAM</h3>
              <p>PERUM SEKAWAN PEMKO<br>KELURAHAN BELIAN KECAMATAN BATAM KOTA - KOTA BATAM<br>Telp. 08117779492 E-Mail: smknegeri7batam@gmail.com Kode Pos: 29463</p>
          </div>
          <div class="surat-title">SURAT IZIN KELUAR SISWA</div>
          <table class="surat-table" style="margin-bottom: 20px;">
              <tr><td style="width: 150px;">Keperluan Izin Keluar</td><td>: ..........................................................................</td></tr>
              <tr><td>Nama</td><td>: ..........................................................................</td></tr>
              <tr><td>Kelas / Jurusan</td><td>: ..........................................................................</td></tr>
              <tr><td>Waktu Keluar</td><td>: ..........................................................................</td></tr>
              <tr><td>Waktu Kembali</td><td>: ..........................................................................</td></tr>
              <tr><td>catatan</td><td>: ..........................................................................</td></tr>
          </table>
          <p style="text-align: center; font-weight: bold; font-size: 12px; font-style: italic;">Surat ini wajib dibawa saat keluar dari lingkungan sekolah.<br>Wajib diserahkan ke pos keamanan sekolah setelah kembali ke sekolah</p>
          <div class="surat-ttd" style="justify-content: space-around;">
              <div>Guru Mapel<br><br><br><br>(........................)</div>
              <div>Walas<br><br><br><br>(........................)</div>
              <div>Batam, .......................... 2026<br>Guru Piket<br><br><br><br>(........................)</div>
          </div>
      </div>
     </section>

     <section class="pdf-page" data-page="30">
      <div class="page-head">
       <span>Halaman 30</span>
       <span class="page-label">Lampiran 5</span>
      </div>
      <div class="surat-box">
          <div class="kop-surat">
              <h4>PEMERINTAH PROVINSI KEPULAUAN RIAU</h4>
              <h4>DINAS PENDIDIKAN</h4>
              <h3>SMK NEGERI 7 BATAM</h3>
              <p>PERUM SEKAWAN PEMKO<br>KELURAHAN BELIAN KECAMATAN BATAM KOTA - KOTA BATAM<br>NPSN 69774885 NSS 401316012001<br>Telp. (0778) 4805790 Web: smknegeri7batam.sch.id, Email: smknegeri7batam@gmail.com<br>Kode Pos: 29464</p>
          </div>
          <div class="surat-title">SURAT KETERANGAN PINDAH SEKOLAH</div>
          <p style="text-align: center;">Nomor: B/400.3.8.9/...../SMKN7-BTM/2026</p>
          <p style="margin-top: 20px;">Yang bertanda tangan di bawah ini :</p>
          <table class="surat-table">
              <tr><td style="width: 150px;">Nama</td><td>: NURSYA BANI, M.Pd</td></tr>
              <tr><td>NIP</td><td>: 197010121997032006</td></tr>
              <tr><td>Pangkat/Gol</td><td>: Pembina Utama Muda/IVc</td></tr>
              <tr><td>Jabatan</td><td>: Kepala Sekolah</td></tr>
              <tr><td>Unit Kerja</td><td>: SMK N 7 Batam</td></tr>
              <tr><td>Alamat Unit Kerja</td><td>: Perum Sekawan Pemko, Kelurahan Belian, Kecamatan Batam Kota.</td></tr>
          </table>
          <p style="margin-top: 15px;">Dengan ini menerangkan bahwa:</p>
          <table class="surat-table">
              <tr><td style="width: 150px;">Nama</td><td>: ..........................................................................</td></tr>
              <tr><td>Tempat/Tanggal Lahir</td><td>: ..........................................................................</td></tr>
              <tr><td>NISN</td><td>: ..........................................................................</td></tr>
              <tr><td>Jurusan</td><td>: ..........................................................................</td></tr>
              <tr><td>Kelas</td><td>: ..........................................................................</td></tr>
          </table>
          <p style="margin-top: 15px; text-align: justify;">Berdasarkan keterangan dan permohonan orang tua telah mengajukan pindah sekolah ke SMA Negeri 15 Batam. Maka setelah surat keterangan pindah sekolah ini dikeluarkan yang bersangkutan sudah tidak menjadi siswa SMK Negeri 7 Batam dan tidak bisa diterima kembali di SMK Negeri 7 Batam.</p>
          <p style="text-align: justify;">Demikian surat keterangan pindah ini dibuat dengan sebenarnya dan dapat dipergunakan sebagaimana mestinya.</p>
          <div class="surat-ttd">
              <div class="surat-ttd-box"></div>
              <div class="surat-ttd-box">Batam, ..........................<br>Kepala Sekolah,<br><br><br><br><strong>NURSYA BANI, M.Pd</strong><br>Pembina Utama Muda / IVc<br>NIP. 197010121997032006</div>
          </div>
      </div>
     </section>

     <section class="pdf-page" data-page="31">
      <div class="page-head">
       <span>Halaman 31</span>
       <span class="page-label">Lampiran 6</span>
      </div>
      <div class="surat-box">
          <p>Kepada Yth<br>Kepala SMK Negeri 7 Batam<br>Di<br>Tempat</p>
          <p style="margin-top: 20px;">Dengan hormat, kami yang bertanda tangan dibawah ini :</p>
          <table class="surat-table">
              <tr><td style="width: 150px;">Nama</td><td>: ..........................................................................</td></tr>
              <tr><td>Pekerjaan</td><td>: ..........................................................................</td></tr>
              <tr><td>Alamat</td><td>: ..........................................................................</td></tr>
          </table>
          <p style="margin-top: 15px;">Dengan ini mengajukan permohonan pengunduran diri putra/putri kami:</p>
          <table class="surat-table">
              <tr><td style="width: 150px;">Nama</td><td>: ..........................................................................</td></tr>
              <tr><td>NIS</td><td>: ..........................................................................</td></tr>
              <tr><td>Jenis Kelamin</td><td>: ..........................................................................</td></tr>
              <tr><td>Kelas/Jurusan</td><td>: ..........................................................................</td></tr>
              <tr><td>Dengan alasan</td><td>: ..........................................................................</td></tr>
          </table>
          <p style="margin-top: 15px;">Demikian surat permohonan pengunduran diri ini dibuat, atas perhatiannya diucapkan terima kasih.</p>
          <div class="surat-ttd">
              <div class="surat-ttd-box"></div>
              <div class="surat-ttd-box">Batam, ..........................<br>Hormat Saya,<br>Orang Tua/Wali Murid<br><br><br><br><br>( .......................................... )</div>
          </div>
      </div>
     </section>

     <section class="pdf-page" data-page="32">
      <div class="page-head">
       <span>Halaman 32</span>
       <span class="page-label">Lampiran 7</span>
      </div>
      <div class="surat-box">
          <div class="kop-surat">
              <h4>PEMERINTAH PROVINSI KEPULAUAN RIAU</h4>
              <h4>DINAS PENDIDIKAN</h4>
              <h3>SMK NEGERI 7 BATAM</h3>
              <p>PERUM SEKAWAN PEMKO<br>KELURAHAN BELIAN KECAMATAN BATAM KOTA - KOTA BATAM<br>NPSN 69774885 NSS 401316012001<br>Telp. (0778) 4805790 Web: smknegeri7batam.sch.id, Email: smknegeri7batam@gmail.com<br>Kode Pos: 29464</p>
          </div>
          <div class="surat-title">SURAT PENYELESAIAN ADMINISTRASI SISWA</div>
          <p>Yang bertanda tangan di bawah ini:</p>
          <table class="surat-table" style="margin-bottom: 20px;">
              <tr><td style="width: 150px;">Nama Siswa</td><td>: ..........................................................................</td></tr>
              <tr><td>NIS/NISN</td><td>: ..........................................................................</td></tr>
              <tr><td>Kelas</td><td>: ..........................................................................</td></tr>
          </table>
          <p style="text-align: center; font-weight: bold; margin-top: 30px; margin-bottom: 10px;">LEMBAR VERIFIKASI PENYELESAIAN ADMINISTRASI</p>
          <p>Siswa tersebut di atas diwajibkan menyelesaikan seluruh administrasi pada setiap bagian sebagai berikut:</p>
          <table style="width: 100%; border-collapse: collapse; margin-top: 10px; text-align: left; font-size: 12px;" border="1">
              <thead style="background-color: #f1f5f9; font-weight: bold; text-align: center;">
                  <tr>
                      <th style="padding: 8px; width: 5%;">No.</th>
                      <th style="padding: 8px; width: 20%;">Bagian</th>
                      <th style="padding: 8px; width: 35%;">Uraian Administrasi</th>
                      <th style="padding: 8px; width: 15%;">Status</th>
                      <th style="padding: 8px; width: 25%;">Nama & Tanda Tangan Petugas</th>
                  </tr>
              </thead>
              <tbody>
                  <tr><td style="padding: 10px; text-align:center;">1</td><td style="padding: 10px;">Perpustakaan</td><td style="padding: 10px;">Tidak memiliki pinjaman buku / tanggungan perpustakaan</td><td></td><td></td></tr>
                  <tr><td style="padding: 10px; text-align:center;">2</td><td style="padding: 10px;">Kesiswaan</td><td style="padding: 10px;">Berkelakuan baik dan tidak memiliki pelanggaran yang belum diselesaikan</td><td></td><td></td></tr>
                  <tr><td style="padding: 10px; text-align:center;">3</td><td style="padding: 10px;">Kurikulum</td><td style="padding: 10px;">Seluruh administrasi pembelajaran telah diselesaikan</td><td></td><td></td></tr>
                  <tr><td style="padding: 10px; text-align:center;">4</td><td style="padding: 10px;">Hubungan Masyarakat (Humas)</td><td style="padding: 10px;">Administrasi Praktik Kerja Lapangan (PKL) diselesaikan</td><td></td><td></td></tr>
                  <tr><td style="padding: 10px; text-align:center;">5</td><td style="padding: 10px;">Wali Kelas</td><td style="padding: 10px;">Seluruh administrasi kelas telah diperiksa dan dinyatakan lengkap</td><td></td><td></td></tr>
              </tbody>
          </table>
          <p style="margin-top: 15px;">Keterangan:<br>Berdasarkan hasil verifikasi dari seluruh bagian di atas, siswa yang bersangkutan dinyatakan:<br>O Telah Menyelesaikan Seluruh Administrasi Sekolah<br>O Belum Menyelesaikan Seluruh Administrasi Sekolah</p>
          <p>Sehingga surat ini dapat dipergunakan sebagaimana mestinya.</p>
          <div class="surat-ttd">
              <div class="surat-ttd-box">Mengetahui,<br>Wakil Kepala Sekolah Bidang Kesiswaan<br><br><br><br>( .......................................... )<br>NIP.</div>
              <div class="surat-ttd-box">Batam, ..........................<br>Wali Kelas<br><br><br><br><br>( .......................................... )<br>NIP.</div>
          </div>
      </div>
     </section>

     <section class="pdf-page" data-page="33">
      <div class="page-head">
       <span>Halaman 33</span>
       <span class="page-label">Lampiran 8</span>
      </div>
      <div class="surat-box">
          <div class="kop-surat">
              <h4>PEMERINTAH PROVINSI KEPULAUAN RIAU</h4>
              <h4>DINAS PENDIDIKAN</h4>
              <h3>SMK NEGERI 7 BATAM</h3>
              <p>PERUM SEKAWAN PEMKO<br>KELURAHAN BELIAN KECAMATAN BATAM KOTA - KOTA BATAM<br>NPSN 69774885 NSS 401316012001<br>Telp. (0778) 4805790 Web: smknegeri7batam.sch.id, Email: smknegeri7batam@gmail.com<br>Kode Pos: 29464</p>
          </div>
          <div class="surat-title">SURAT PERNYATAAN ORANG TUA / WALI MURID BARU<br>SMK NEGERI 7 BATAM<br>TAHUN PELAJARAN 2026/2027</div>
          <p>Saya yang bertanda tangan di bawah ini:</p>
          <table class="surat-table">
              <tr><td style="width: 150px;">Nama Orang Tua/Wali</td><td>: ..........................................................................</td></tr>
              <tr><td>NIK</td><td>: ..........................................................................</td></tr>
              <tr><td>Hubungan dengan siswa</td><td>: ..........................................................................</td></tr>
              <tr><td>Nomor HP</td><td>: ..........................................................................</td></tr>
          </table>
          <p style="margin-top: 10px;">Adalah benar Orang Tua/Wali dari siswa:</p>
          <table class="surat-table">
              <tr><td style="width: 150px;">Nama Siswa</td><td>: ..........................................................................</td></tr>
              <tr><td>Jurusan</td><td>: ..........................................................................</td></tr>
              <tr><td>Alamat</td><td>: ..........................................................................</td></tr>
          </table>
          <p>Dengan ini menyatakan bahwa:</p>
          <ol style="padding-left: 20px; margin-bottom: 20px; text-align: justify;">
              <li>Saya mendukung sepenuhnya keputusan anak saya untuk menempuh pendidikan di SMK Negeri 7 Batam.</li>
              <li>Saya mendukung, mengarahkan, dan memastikan anak saya untuk mematuhi serta melaksanakan seluruh tata tertib, peraturan, dan kebijakan yang berlaku di SMK Negeri 7 Batam.</li>
              <li>Saya bersedia mengingatkan dan memastikan anak saya untuk tidak membawa telepon genggam (HP) ke sekolah apabila hal tersebut tidak diperkenankan berdasarkan peraturan sekolah.</li>
              <li>Saya tidak mengizinkan anak saya membawa atau mengendarai sepeda motor ke lingkungan sekolah selama belum memiliki Surat Izin Mengemudi (SIM) yang sah sesuai dengan peraturan perundang-undangan yang berlaku.</li>
              <li>Saya bersedia mencukupi segala kebutuhan yang diperlukan oleh anak saya untuk menunjang kegiatan belajar di sekolah.</li>
              <li>Saya peduli terhadap pendidikan anak saya dan akan selalu memantau perkembangan akademik, kepribadian, serta kedisiplinannya selama menempuh pendidikan di SMK Negeri 7 Batam.</li>
              <li>Saya siap menghadiri undangan sekolah apabila diperlukan serta akan bekerja sama secara aktif dengan pihak sekolah demi kebaikan dan keberhasilan pendidikan anak saya.</li>
              <li>Saya mendukung dan mempercayakan sepenuhnya kepada guru dan pihak sekolah dalam mendidik serta membentuk karakter anak saya, termasuk penerapan disiplin yang bersifat mendidik dan tidak bertentangan dengan norma serta peraturan yang berlaku.</li>
              <li>Saya tidak akan mencampuri sistem pembelajaran, tata tertib, maupun kebijakan sekolah yang telah ditetapkan demi kebaikan dan kemajuan peserta didik secara umum.</li>
              <li>Apabila di kemudian hari anak saya melanggar tata tertib sekolah dan diberikan sanksi oleh guru atau pihak sekolah sesuai dengan prosedur serta kaidah pendidikan yang tidak bersifat kekerasan maupun kriminal, maka saya tidak akan melakukan tuntutan dalam bentuk apa pun kepada sekolah maupun guru yang bersangkutan.</li>
              <li>Saya menyatakan bersedia apabila anak saya dikembalikan kepada saya, dan saya siap mengambil alih tanggung jawab pendidikan serta pembinaan anak saya secara langsung di rumah apabila pelanggaran yang dilakukan telah melewati batas kewajaran dan tidak dapat ditoleransi oleh pihak sekolah.</li>
          </ol>
          <p>Demikian surat pernyataan ini saya buat dengan sebenar-benarnya dan dalam keadaan sadar tanpa ada paksaan dari pihak manapun.</p>
          <div class="surat-ttd">
              <div class="surat-ttd-box">Peserta Didik,<br><br><br><br><br>( .......................................... )</div>
              <div class="surat-ttd-box">Batam, .......................... 2026<br>Orang Tua/Wali<br><br><em>Materai 10.000</em><br><br>( .......................................... )</div>
          </div>
      </div>
     </section>

     <!-- ===================================================== -->
     <!-- BAGIAN DAFTAR GAMBAR & INFORMASI (HALAMAN 34 - 43)    -->
     <!-- ===================================================== -->
     
     <section class="pdf-page" data-page="34">
      <span class="anchor" id="gambar"></span>
      <div class="page-head">
       <span>Halaman 34</span>
       <span class="page-label">Daftar Gambar &amp; Informasi</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <h3 style="margin-bottom: 15px; font-family: Arial, sans-serif;">DAFTAR GAMBAR</h3>
          <h4 style="margin-bottom: 10px; font-family: Arial, sans-serif;">1. Seragam Putih Abu-abu</h4>
          <img src="assets/seragam_putih_abu.jpeg" alt="Seragam Putih Abu-abu" style="width:100%; max-width:500px; height:auto; display:block; margin:15px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="35">
      <div class="page-head">
       <span>Halaman 35</span>
       <span class="page-label">Halaman 35</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <h4 style="margin-bottom: 10px; font-family: Arial, sans-serif;">2. Seragam PDH</h4>
          <img src="assets/seragam_pdh.jpeg" alt="Seragam PDH" style="width:100%; max-width:500px; height:auto; display:block; margin:15px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="36">
      <div class="page-head">
       <span>Halaman 36</span>
       <span class="page-label">Halaman 36</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <h4 style="margin-bottom: 10px; font-family: Arial, sans-serif;">3. Seragam Pramuka</h4>
          <img src="assets/seragam_pramuka.jpeg" alt="Seragam Pramuka" style="width:100%; max-width:500px; height:auto; display:block; margin:15px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="37">
      <div class="page-head">
       <span>Halaman 37</span>
       <span class="page-label">Halaman 37</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <h4 style="margin-bottom: 10px; font-family: Arial, sans-serif;">4. Seragam Melayu</h4>
          <img src="assets/seragam_melayu.jpeg" alt="Seragam Melayu" style="width:100%; max-width:500px; height:auto; display:block; margin:15px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="38">
      <div class="page-head">
       <span>Halaman 38</span>
       <span class="page-label">Halaman 38</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <h4 style="margin-bottom: 10px; font-family: Arial, sans-serif;">5. Seragam Olahraga</h4>
          <img src="assets/seragam_olahraga.jpeg" alt="Seragam Olahraga" style="width:100%; max-width:500px; height:auto; display:block; margin:15px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="39">
      <div class="page-head">
       <span>Halaman 39</span>
       <span class="page-label">Halaman 39</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <h4 style="margin-bottom: 15px; font-family: Arial, sans-serif;">6. Atribut Sekolah SMK Negeri 7 Batam</h4>
          <p style="font-weight: bold; margin-bottom: 5px;">i. Dasi dan Topi</p>
          <img src="assets/atribut_dasi_topi.jpeg" alt="Dasi dan Topi" style="width:100%; max-width:500px; height:auto; display:block; margin:10px auto 25px; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
          <p style="font-weight: bold; margin-bottom: 5px;">ii. Logo Merah Putih, Logo Osis Dan Nama</p>
          <img src="assets/atribut_logo_osis.jpeg" alt="Logo Merah Putih dan Osis" style="width:100%; max-width:500px; height:auto; display:block; margin:10px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="40">
      <div class="page-head">
       <span>Halaman 40</span>
       <span class="page-label">Halaman 40</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <p style="font-weight: bold; margin-bottom: 5px;">iii. Logo SMKN 7 Batam (Lengan Kanan) dan Logo Jurusan(Lengan Kiri)</p>
          <img src="assets/atribut_logo_lengan.jpeg" alt="Logo Lengan Kanan dan Kiri" style="width:100%; max-width:600px; height:auto; display:block; margin:15px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="41">
      <div class="page-head">
       <span>Halaman 41</span>
       <span class="page-label">Halaman 41</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <p style="font-weight: bold; margin-bottom: 5px;">iv. Sepatu Siswa Siswi Hitam Putih</p>
          <img src="assets/sepatu_hitam_putih.jpeg" alt="Sepatu Hitam Putih" style="width:100%; max-width:600px; height:auto; display:block; margin:15px auto 25px; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
          <div style="background-color: #f8fafc; border-left: 4px solid #1e3a8a; padding: 15px; margin-top: 20px; font-size: 14px; border-radius: 4px;">
              <strong style="color: #1e3a8a;">Informasi:</strong>
              <ol style="margin-top: 10px; padding-left: 20px; line-height: 1.6;">
                  <li>Peserta didik wajib mengenakan seragam jurusan sesuai dengan model seragam terbaru yang telah ditetapkan.</li>
                  <li>Peserta didik tidak diperbolehkan mengenakan sandal di lingkungan sekolah. Apabila kedapatan mengenakan sandal, sandal tersebut akan disita dan tidak akan dikembalikan.</li>
                  <li>Peserta didik wajib mengenakan sepatu yang sesuai dengan ketentuan yang telah ditetapkan.</li>
              </ol>
          </div>
      </div>
     </section>

     <section class="pdf-page" data-page="42">
      <div class="page-head">
       <span>Halaman 42</span>
       <span class="page-label">Halaman 42</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <p style="font-weight: bold; margin-bottom: 5px;">v. Sepatu Pentofel Siswa (Khusus DKV dll)</p>
          <img src="assets/sepatu_pentofel.jpeg" alt="Sepatu Pentofel" style="width:100%; max-width:600px; height:auto; display:block; margin:15px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

     <section class="pdf-page" data-page="43">
      <div class="page-head">
       <span>Halaman 43</span>
       <span class="page-label">Halaman 43</span>
      </div>
      <div style="padding: 20px 0; color: #18212b;">
          <h4 style="margin-bottom: 20px; font-family: Arial, sans-serif;">Ukuran Rambut &amp; Pemakaian Jilbab</h4>
          <p style="font-weight: bold; margin-bottom: 5px;">Ukuran Rambut LAKI-LAKI (Model 0-1-0)</p>
          <img src="assets/aturan_rambut_putra.jpeg" alt="Aturan Rambut Putra" style="width:100%; max-width:600px; height:auto; display:block; margin:10px auto 30px; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
          <p style="font-weight: bold; margin-bottom: 5px;">Aturan Jilbab untuk PEREMPUAN</p>
          <img src="assets/aturan_jilbab_putri.jpeg" alt="Aturan Jilbab Putri" style="width:100%; max-width:600px; height:auto; display:block; margin:10px auto; border-radius:8px; box-shadow:0 4px 6px rgba(0,0,0,0.1);">
      </div>
     </section>

    </div>
    <section class="source-note">
     <strong>Sumber isi:</strong> FINAL BUKU TATA TERTIB 2026-SMKN 7BATAM REV 10 Agus 2027.pdf. Bagian gambar/lampiran yang berupa scan tidak terbaca sebagai teks oleh ekstraksi PDF; jika file PDF diletakkan di folder yang sama, dokumen asli tetap dapat dibuka melalui tombol di bawah.
    </section>
    <?php if (file_exists(__DIR__ . '/FINAL BUKU TATA TERTIB 2026-SMKN 7BATAM REV 10 Agus 2027.pdf')): ?>
    <a class="pdf-link" href="FINAL BUKU TATA TERTIB 2026-SMKN 7BATAM REV 10 Agus 2027.pdf" rel="noopener" target="_blank">
     Buka PDF asli
    </a>
    <?php endif; ?>
   </main>
  </div>
    <script>
   window.TATIB = <?= json_encode([
       'canEdit' => $canEdit,
       'csrf'    => $_SESSION['tatib_csrf'],
       'edits'   => (object)$tatibEditsOut,
   ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script>
(function () {
  var T = window.TATIB || { canEdit: false, csrf: '', edits: {} };
  var search = document.getElementById('search');
  var pagesWrap = document.getElementById('pages');
  var pages = Array.prototype.slice.call(document.querySelectorAll('.pdf-page'));
  var count = document.getElementById('count');
  var sidebar = document.getElementById('sidebar');
  var menuBtn = document.getElementById('menuBtn');
  var topbar = document.querySelector('.topbar');
pages.forEach(function (page) {
    var head = page.querySelector('.page-head');
    page.__body = head ? head.nextElementSibling : null;
    var no = page.getAttribute('data-page');
    if (page.__body && T.edits && T.edits[no]) {
      page.__body.innerHTML = T.edits[no];
      page.classList.add('is-edited');
    }
  });
function filterPages() {
    var q = search.value.trim().toLowerCase();
    var shown = 0;
    pages.forEach(function (page) {
      var match = true;
      if (q) {
        var txt = '';
        var heads = page.querySelectorAll('.page-head span');
        for (var i = 0; i < heads.length; i++) { txt += heads[i].textContent + ' '; }
        txt += page.__body ? page.__body.textContent : '';
        match = txt.toLowerCase().indexOf(q) !== -1;
      }
      page.hidden = !match;
      if (match) { shown++; }
    });
    count.textContent = q ? shown + ' halaman cocok dengan “' + search.value + '”' : 'Seluruh isi dokumen ditampilkan';
  }
  search.addEventListener('input', filterPages);
  filterPages();
function offsetTop() { return (topbar ? topbar.offsetHeight : 0) + 16; }

  function clearHits(root) {
    (root || document).querySelectorAll('span.nav-hit').forEach(function (s) {
      var p = s.parentNode;
      while (s.firstChild) { p.insertBefore(s.firstChild, s); }
      p.removeChild(s);
      p.normalize();
    });
  }

  function findHeading(re) {
    var walker = document.createTreeWalker(pagesWrap, NodeFilter.SHOW_TEXT, null);
    var n;
    while ((n = walker.nextNode())) {
      var el = n.parentNode;
      if (!el || !el.closest) { continue; }
      var page = el.closest('.pdf-page');
      if (!page || parseInt(page.getAttribute('data-page'), 10) < 6) { continue; }   // lewati daftar isi
      if (el.closest('.page-head') || el.closest('.edit-bar')) { continue; }
      re.lastIndex = 0;
      var m = re.exec(n.nodeValue);
      if (m) {
        var lead = m[0].search(/\S/);
        return { node: n, index: m.index + lead, length: m[0].length - lead };
      }
    }
    return null;
  }

  function scrollToEl(el) {
    el.style.scrollMarginTop = offsetTop() + 'px';
    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function goToText(hit) {
    clearHits();
    var r = document.createRange();
    r.setStart(hit.node, hit.index);
    r.setEnd(hit.node, hit.index + hit.length);
    var span = document.createElement('span');
    span.className = 'nav-hit';
    r.surroundContents(span);
    scrollToEl(span);
    setTimeout(function () {
      if (!document.querySelector('[contenteditable="true"]')) { clearHits(); }
    }, 2600);
  }

  function navigate(link) {
    if (search.value) { search.value = ''; filterPages(); }   // supaya halaman tidak tersembunyi
    var f = link.getAttribute('data-find');
    var p = link.getAttribute('data-page');
    if (f) {
      var hit = null;
      try { hit = findHeading(new RegExp(f, 'mi')); } catch (e) { hit = null; }
      if (hit) { goToText(hit); return; }
    }
    if (p) {
      var pg = document.querySelector('.pdf-page[data-page="' + p + '"]');
      if (pg) { scrollToEl(pg); }
    }
  }

  function closeSidebar() {
    sidebar.classList.remove('open');
    menuBtn.setAttribute('aria-expanded', 'false');
    menuBtn.setAttribute('aria-label', 'Buka daftar isi');
  }

  var links = Array.prototype.slice.call(document.querySelectorAll('.nav-link'));
  links.forEach(function (link) {
    link.addEventListener('click', function (e) {
      e.preventDefault();
      links.forEach(function (l) { l.classList.remove('active'); });
      link.classList.add('active');
      closeSidebar();
      navigate(link);
      if (window.history && history.replaceState) { history.replaceState(null, '', link.getAttribute('href')); }
    });
  });

  if (location.hash) {
    var first = links.filter(function (l) { return l.getAttribute('href') === location.hash; })[0];
    if (first) { setTimeout(function () { first.classList.add('active'); navigate(first); }, 80); }
  }
document.getElementById('printBtn').onclick = function () { window.print(); };

  menuBtn.onclick = function () {
    var open = sidebar.classList.toggle('open');
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    menuBtn.setAttribute('aria-label', open ? 'Tutup daftar isi' : 'Buka daftar isi');
  };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeSidebar(); } });
if (!T.canEdit) { return; }

  function post(action, payload) {
    payload.csrf = T.csrf;
    return fetch(window.location.pathname + '?action=' + action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, msg: 'Respon server tidak valid.' }; });
    });
  }

  var note = document.createElement('div');
  note.className = 'edit-note';
  note.textContent = 'Mode editor aktif: klik “Edit halaman” pada halaman mana pun untuk mengubah teksnya. Gambar tidak dapat diganti dari sini.';
  pagesWrap.parentNode.insertBefore(note, pagesWrap);

  var tg = document.getElementById('editToggle');
  if (tg) {
    tg.addEventListener('click', function () {
      var on = document.body.classList.toggle('edit-on');
      tg.textContent = on ? '✓ Selesai Edit' : '✎ Mode Edit';
    });
  }

  pages.forEach(function (page) {
    var body = page.__body;
    var head = page.querySelector('.page-head');
    if (!body || !head) { return; }
    var no = parseInt(page.getAttribute('data-page'), 10);
    var snapshot = '';
    var bar = document.createElement('div');
    bar.className = 'edit-bar';
    head.parentNode.insertBefore(bar, body);

    function mkBtn(text, cls, fn) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn ' + cls;
      b.textContent = text;
      b.addEventListener('click', fn);
      return b;
    }
    function renderView() {
      bar.innerHTML = '';
      bar.appendChild(mkBtn('✎ Edit halaman', 'secondary', startEdit));
      if (page.classList.contains('is-edited')) {
        var badge = document.createElement('span');
        badge.className = 'edit-badge';
        badge.textContent = 'Sudah diedit';
        bar.appendChild(badge);
        bar.appendChild(mkBtn('Kembalikan ke asli', 'secondary', resetPage));
      }
    }
    function renderEdit() {
      bar.innerHTML = '';
      bar.appendChild(mkBtn('Simpan', 'primary', savePage));
      bar.appendChild(mkBtn('Batal', 'secondary', cancelEdit));
      var h = document.createElement('span');
      h.className = 'edit-hint';
      h.textContent = 'Ketik langsung pada teks di bawah, lalu klik Simpan.';
      bar.appendChild(h);
    }
    function startEdit() {
      clearHits();
      snapshot = body.innerHTML;
      body.setAttribute('contenteditable', 'true');
      body.classList.add('editing');
      renderEdit();
      body.focus();
    }
    function stopEdit() {
      body.removeAttribute('contenteditable');
      body.classList.remove('editing');
    }
    function cancelEdit() { body.innerHTML = snapshot; stopEdit(); renderView(); }
    function savePage() {
      clearHits();
      post('save', { page: no, html: body.innerHTML }).then(function (res) {
        if (res && res.ok) {
          if (typeof res.html === 'string') { body.innerHTML = res.html; }
          page.classList.add('is-edited');
          stopEdit();
          renderView();
        } else {
          alert((res && res.msg) || 'Gagal menyimpan.');
        }
      }).catch(function () { alert('Gagal menyimpan: koneksi bermasalah.'); });
    }
    function resetPage() {
      if (!confirm('Kembalikan halaman ini ke isi asli buku?')) { return; }
      post('reset', { page: no }).then(function (res) {
        if (res && res.ok) { location.reload(); } else { alert((res && res.msg) || 'Gagal mengembalikan.'); }
      }).catch(function () { alert('Gagal: koneksi bermasalah.'); });
    }

    body.addEventListener('paste', function (e) {       // tempel sebagai teks biasa
      if (body.getAttribute('contenteditable') !== 'true') { return; }
      e.preventDefault();
      var t = (e.clipboardData || window.clipboardData).getData('text/plain');
      document.execCommand('insertText', false, t);
    });
    body.addEventListener('keydown', function (e) {     // Enter di dalam <pre> = baris baru
      if (body.getAttribute('contenteditable') !== 'true') { return; }
      if (e.key === 'Enter' && !e.shiftKey) {
        var n = window.getSelection().anchorNode;
        var el = n && (n.nodeType === 1 ? n : n.parentNode);
        if (el && el.closest && el.closest('pre')) {
          e.preventDefault();
          document.execCommand('insertText', false, '\n');
        }
      }
    });

    renderView();
  });
})();
  </script>
 </body>
</html>