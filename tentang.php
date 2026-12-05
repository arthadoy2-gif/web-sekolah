<?php
session_start();
$isLoggedIn = isset($_SESSION['user_id']);
$e = static function ($value) {
  return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};
$tim = [
  ['nama' => 'Artha Dwi Kurniawan', 'peran' => 'Backend', 'foto' => 'artha-dwi-kurniawan.jpeg', 'w' => 960, 'h' => 1280, 'portofolio' => '../portofolio_artha_dwi_kurniawan'],
  ['nama' => 'Dava Aldri Yan', 'peran' => 'Tester Bug, Asisten Frontend', 'foto' => 'dava-aldri-yan.jpeg', 'w' => 1280, 'h' => 720, 'portofolio' => ''],
  ['nama' => 'Muhamad Alfarizi', 'peran' => 'Database, Asisten Backend', 'foto' => 'muhamad-alfarizi.jpeg', 'w' => 429, 'h' => 499, 'portofolio' => '../portofolio_muhamad_alfarizi'],
  ['nama' => 'Shireen Maharrani', 'peran' => 'Desainer, Frontend', 'foto' => 'shireen-maharrani.jpeg', 'w' => 750, 'h' => 981, 'portofolio' => '../portofolio_shireen_maharrani'],
  ['nama' => 'Lishan Nafhat Wafira Efendi', 'peran' => 'Desainer, Frontend', 'foto' => 'lishan-nafhat-wafira-efendi.jpeg', 'w' => 960, 'h' => 1280, 'portofolio' => ''],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tentang Buku Tatib - SMK Negeri 7 Batam</title>
  <meta name="description" content="Informasi publik tentang Buku Tatib: pemilik situs, alasan sistem dibuat, nilai yang dijaga, kontak sekolah, dan tim pengembang.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    html { scroll-behavior: smooth; scroll-padding-top: 24px; }
    body {
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      background: #F6FBFD;
      color: #15324A;
      line-height: 1.65;
      -webkit-font-smoothing: antialiased;
    }
    :root {
      --navy: #0B4F7C;
      --deep: #083B61;
      --orange: #FF8A34;
      --ink: #15324A;
      --muted: #3F5A6D;
      --line: #DDECF2;
      --paper: #FFFFFF;
      --tint: #EAF6FF;
    }
    img { display: block; max-width: 100%; }
    a { color: inherit; }
    :focus-visible { outline: 3px solid var(--navy); outline-offset: 3px; border-radius: 4px; }
    .skip-link {
      position: absolute; left: 16px; top: -64px; z-index: 20;
      background: var(--deep); color: #fff; padding: 12px 18px;
      border-radius: 8px; font-size: 14px; font-weight: 700; text-decoration: none;
    }
    .skip-link:focus { top: 12px; }
    .skip-link:focus-visible { outline-color: var(--orange); }

    .sheet { width: min(100% - 40px, 1080px); margin-inline: auto; }
    .rule-top { border-top: 4px solid var(--orange); }

    .topbar { background: var(--paper); border-bottom: 1px solid var(--line); }
    .topbar-inner { min-height: 68px; display: flex; align-items: center; justify-content: space-between; gap: 20px; }
    .wordmark { display: flex; align-items: center; gap: 12px; min-height: 44px; text-decoration: none; }
    .wordmark img { width: 38px; height: 38px; object-fit: contain; }
    .wordmark-name { display: block; font-size: 17px; font-weight: 800; color: var(--navy); line-height: 1.15; }
    .wordmark-sub { display: block; font-size: 11px; font-weight: 600; color: var(--muted); }
    .topbar-links { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; justify-content: flex-end; }
    .text-link {
      display: inline-flex; align-items: center; min-height: 44px; padding: 8px 12px;
      border-radius: 8px; font-size: 13px; font-weight: 700; color: var(--navy); text-decoration: none;
    }
    .text-link:hover { background: var(--tint); }
    .text-link--muted { color: var(--muted); }

    .masthead { padding: 64px 0 48px; border-bottom: 2px solid var(--navy); }
    .masthead-grid { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, .65fr); gap: 56px; align-items: start; }
    .masthead h1 {
      font-size: clamp(34px, 4.6vw, 58px); line-height: 1.08;
      letter-spacing: -0.02em; color: var(--navy); max-width: 16ch; text-wrap: balance;
    }
    .standfirst { margin-top: 22px; font-size: clamp(16px, 1.5vw, 19px); color: var(--muted); max-width: 62ch; }
    .doc-meta { margin-top: 24px; display: flex; flex-wrap: wrap; gap: 8px 20px; font-size: 13px; font-weight: 600; color: var(--muted); }
    .doc-nav { margin-top: 24px; display: flex; flex-wrap: wrap; gap: 8px; }
    .doc-nav a {
      display: inline-flex; align-items: center; min-height: 44px; padding: 8px 12px;
      border: 1px solid var(--line); border-radius: 8px; background: var(--paper);
      font-size: 13px; font-weight: 700; color: var(--navy); text-decoration: none;
    }
    .doc-nav a:hover { background: var(--tint); border-color: #C9E3F2; text-decoration: underline; text-underline-offset: 4px; }
    .identity { border-top: 1px solid var(--line); }
    .identity h2 { font-size: 13px; font-weight: 800; color: var(--navy); padding: 14px 0 10px; }
    .identity dl { margin: 0; }
    .identity-row {
      display: grid; grid-template-columns: 96px minmax(0, 1fr); gap: 12px;
      padding: 12px 0; border-top: 1px solid var(--line); font-size: 13px;
    }
    .identity dt { font-weight: 700; color: var(--muted); }
    .identity dd { color: var(--ink); min-width: 0; overflow-wrap: anywhere; }

    .section { padding: 56px 0; border-bottom: 1px solid var(--line); }
    .section-head { display: flex; align-items: baseline; gap: 16px; margin-bottom: 28px; }
    .section-no { font-size: 13px; font-weight: 800; color: var(--navy); font-variant-numeric: tabular-nums; }
    .section h2 { font-size: clamp(24px, 2.6vw, 32px); line-height: 1.2; color: var(--ink); text-wrap: balance; }
    .summary-grid { display: grid; grid-template-columns: minmax(0, .9fr) minmax(0, 1.1fr); gap: 56px; }
    .summary-lead { font-size: clamp(20px, 2.2vw, 26px); font-weight: 700; line-height: 1.35; color: var(--navy); }
    .fact-list > div {
      display: grid; grid-template-columns: 120px minmax(0, 1fr); gap: 16px;
      padding: 14px 0; border-top: 1px solid var(--line); font-size: 14px;
    }
    .fact-list dt { font-weight: 700; color: var(--muted); }
    .fact-list dd { color: var(--ink); min-width: 0; overflow-wrap: anywhere; }

    .prose-grid { display: grid; grid-template-columns: minmax(0, .55fr) minmax(0, 1.45fr); gap: 56px; }
    .prose-grid .section-head { flex-direction: column; gap: 6px; margin: 0; }
    .prose { max-width: 68ch; display: grid; gap: 16px; font-size: 15px; color: var(--muted); }
    .pull { margin-top: 12px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 17px; font-weight: 600; color: var(--navy); }

    .values { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 360px), 1fr)); column-gap: 56px; }
    .value { display: grid; grid-template-columns: 44px minmax(0, 1fr); gap: 14px; padding: 20px 0; border-top: 1px solid var(--line); }
    .value-no { font-size: 13px; font-weight: 800; color: var(--navy); font-variant-numeric: tabular-nums; padding-top: 3px; }
    .value h3 { font-size: 17px; color: var(--ink); margin-bottom: 6px; }
    .value p { font-size: 14px; color: var(--muted); }

    .contact-band { background: var(--tint); border-bottom: 1px solid var(--line); padding: 56px 0; }
    .contact-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 56px; align-items: start; }
    .contact-grid h2 { font-size: clamp(24px, 2.6vw, 32px); color: var(--navy); }
    .contact-grid > div > p { margin-top: 14px; font-size: 15px; color: var(--muted); max-width: 52ch; }
    .contact-rows { list-style: none; }
    .contact-rows li {
      display: grid; grid-template-columns: 88px minmax(0, 1fr); gap: 14px;
      padding: 12px 0; border-top: 1px solid #C9E3F2; font-size: 14px;
    }
    .contact-rows li > span:first-child { font-weight: 700; color: var(--muted); }
    .contact-rows a {
      min-height: 44px; display: inline-flex; align-items: center;
      color: var(--navy); font-weight: 600; text-decoration: underline;
      text-underline-offset: 4px; overflow-wrap: anywhere;
    }
    .contact-rows a:hover { color: var(--deep); }

    .roster-section { padding: 56px 0 64px; }
    .section-lead { margin: -12px 0 28px; font-size: 15px; color: var(--muted); max-width: 62ch; }
    .roster { list-style: none; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); column-gap: 48px; }
    .person { display: flex; align-items: center; gap: 16px; padding: 16px 0; border-top: 1px solid var(--line); }
    .person img {
      width: 72px; height: 90px; object-fit: cover; object-position: center top;
      border-radius: 8px; background: var(--tint); flex-shrink: 0;
    }
    .person-body { min-width: 0; }
    .person h3 { font-size: 15px; color: var(--ink); line-height: 1.3; overflow-wrap: anywhere; }
    .person p { font-size: 13px; color: var(--muted); margin-top: 3px; }
    .person-link {
      display: inline-flex; align-items: center; min-height: 44px; margin-top: 4px;
      font-size: 13px; font-weight: 700; color: var(--navy);
      text-decoration: underline; text-underline-offset: 4px;
    }
    .person-link:hover { color: var(--deep); }
    .person-link--pending { color: var(--muted); text-decoration: none; cursor: default; }
    .advisor { margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 14px; font-weight: 600; color: var(--muted); }

    .site-footer { background: var(--deep); color: #CDEAF5; }
    .footer-inner {
      min-height: 96px; display: flex; align-items: center; justify-content: space-between;
      gap: 24px; flex-wrap: wrap; padding: 24px 0; font-size: 13px;
    }
    .footer-links { display: flex; flex-wrap: wrap; gap: 4px 20px; }
    .footer-links a {
      display: inline-flex; align-items: center; min-height: 44px;
      color: #CDEAF5; font-weight: 600; font-size: 13px; text-decoration: none;
    }
    .footer-links a:hover { color: #FFFFFF; text-decoration: underline; text-underline-offset: 4px; }
    .footer-links a:focus-visible { outline-color: #CDEAF5; }

    @media (max-width: 860px) {
      .masthead-grid, .summary-grid, .prose-grid { grid-template-columns: 1fr; gap: 32px; }
      .masthead h1 { max-width: none; }
      .identity-row, .fact-list > div, .contact-rows li { grid-template-columns: 1fr; gap: 2px; }
    }
    @media (max-width: 720px) {
      .contact-grid { grid-template-columns: 1fr; gap: 32px; }
    }
    @media (max-width: 560px) {
      .sheet { width: min(100% - 32px, 1080px); }
      .topbar-inner { flex-wrap: wrap; gap: 8px; padding: 10px 0; }
      .topbar-links { width: 100%; justify-content: flex-start; gap: 4px; }
      .wordmark-sub { display: none; }
      .masthead { padding: 44px 0 36px; }
      .section, .contact-band { padding: 40px 0; }
      .roster-section { padding: 40px 0 48px; }
      .person img { width: 64px; height: 80px; }
      .doc-nav a { font-size: 12px; padding: 8px 10px; }
    }
    @media (prefers-reduced-motion: reduce) {
      html { scroll-behavior: auto; }
      * { transition: none !important; }
    }
  </style>
</head>
<body>
  <a class="skip-link" href="#konten">Lewati ke konten utama</a>
  <div class="rule-top">
    <header class="topbar">
      <div class="sheet topbar-inner">
        <a class="wordmark" href="<?= $isLoggedIn ? 'dashboard.php' : 'index.php' ?>" aria-label="Buku Tatib SMK Negeri 7 Batam, <?= $isLoggedIn ? 'kembali ke dashboard' : 'kembali ke beranda' ?>">
          <img src="assets/logo_skaju.jpeg" alt="Logo SMK Negeri 7 Batam" onerror="this.style.display='none'">
          <span><span class="wordmark-name">Buku Tatib</span> <span class="wordmark-sub">SMK Negeri 7 Batam</span></span>
        </a>
        <div class="topbar-links">
<?php if ($isLoggedIn): ?>
          <a class="text-link" href="dashboard.php">Dashboard</a>
<?php else: ?>
          <a class="text-link text-link--muted" href="index.php#faq">FAQ</a>
          <a class="text-link" href="index.php#loginModal">Masuk portal</a>
          <a class="text-link text-link--muted" href="index.php">Beranda</a>
<?php endif; ?>
        </div>
      </div>
    </header>

    <main id="konten">
      <section class="masthead" aria-labelledby="judulAbout">
        <div class="sheet masthead-grid">
          <div>
            <h1 id="judulAbout">Tentang Buku Tatib</h1>
            <p class="standfirst">Sistem informasi tata tertib SMK Negeri 7 Batam. Halaman ini menjelaskan pemilik situs, alasan sistem dibuat, nilai yang dijaga, dan orang yang menyusunnya.</p>
            <p class="doc-meta"><span>Dokumen publik</span><span>Dikelola SMK Negeri 7 Batam</span></p>
            <nav class="doc-nav" aria-label="Daftar isi halaman">
              <a href="#ringkasan">Ringkasan</a>
              <a href="#tujuan">Kenapa dibuat</a>
              <a href="#nilai">Nilai yang dijaga</a>
              <a href="#kontak">Kontak</a>
              <a href="#tim">Tim pengembang</a>
            </nav>
          </div>
          <aside class="identity" aria-labelledby="identitasSitus">
            <h2 id="identitasSitus">Identitas situs</h2>
            <dl>
              <div class="identity-row"><dt>Pemilik</dt><dd>SMK Negeri 7 Batam</dd></div>
              <div class="identity-row"><dt>Dipakai oleh</dt><dd>Guru piket, guru BK, wali kelas, admin sekolah, dan siswa berakun.</dd></div>
              <div class="identity-row"><dt>Arsip</dt><dd>Catatan tersimpan per tanggal dan per semester.</dd></div>
            </dl>
          </aside>
        </div>
      </section>

      <section class="section" id="ringkasan" aria-labelledby="ringkasanTitle">
        <div class="sheet">
          <div class="section-head"><span class="section-no">01</span><h2 id="ringkasanTitle">Ringkasan</h2></div>
          <div class="summary-grid">
            <p class="summary-lead">Catatan kejadian dan tindak lanjutnya tersimpan dalam satu sistem.</p>
            <dl class="fact-list">
              <div><dt>Apa</dt><dd>Buku Tatib mencatat pelanggaran, prestasi, kronologi kejadian, dan tindak lanjut pembinaan siswa.</dd></div>
              <div><dt>Untuk siapa</dt><dd>Guru dan wali kelas mencatat serta memantau. Siswa membuka catatan pembinaan yang terkait dengan dirinya.</dd></div>
              <div><dt>Hasilnya</dt><dd>Admin menyusun rekap dari data yang sama, tanpa mencocokkan catatan dari beberapa sumber.</dd></div>
            </dl>
          </div>
        </div>
      </section>

      <section class="section" id="tujuan" aria-labelledby="tujuanTitle">
        <div class="sheet prose-grid">
          <div class="section-head"><span class="section-no">02</span><h2 id="tujuanTitle">Kenapa dibuat</h2></div>
          <div class="prose">
            <p>Pencatatan tata tertib melibatkan guru piket yang melihat kejadian, wali kelas yang mendampingi siswa, dan admin yang menyusun rekap. Saat catatan berpindah lewat buku atau pesan singkat, konteksnya mudah hilang.</p>
            <p>Buku Tatib menyimpan catatan saat kejadian. Admin mengatur kategori dan bobot point. Guru memilih kategori, lalu nilai terisi otomatis. Kronologi dan tindak lanjut ditulis oleh guru yang menangani.</p>
            <p>Wali kelas dan admin membaca data yang sama untuk melihat pola per siswa dan per kelas. Siswa dapat membuka catatan pembinaan melalui portal dengan akun sekolah.</p>
            <p class="pull">Setiap catatan menyimpan nama pencatat dan waktu pencatatan.</p>
          </div>
        </div>
      </section>

      <section class="section" id="nilai" aria-labelledby="nilaiTitle">
        <div class="sheet">
          <div class="section-head"><span class="section-no">03</span><h2 id="nilaiTitle">Nilai yang dijaga</h2></div>
          <div class="values">
            <article class="value"><span class="value-no">01</span><div><h3>Satu data, banyak pembaca.</h3><p>Guru, wali kelas, admin, dan siswa membaca catatan yang sama sesuai hak aksesnya.</p></div></article>
            <article class="value"><span class="value-no">02</span><div><h3>Konsisten dengan tata tertib.</h3><p>Kategori dan bobot point diatur admin, sehingga pencatatan tidak bergantung pada ingatan pencatat.</p></div></article>
            <article class="value"><span class="value-no">03</span><div><h3>Tindak lanjut tidak terputus.</h3><p>Konseling dan pembinaan tersimpan di alur yang sama dengan catatan awalnya.</p></div></article>
            <article class="value"><span class="value-no">04</span><div><h3>Arsip tetap bisa dibuka.</h3><p>Catatan menyimpan tanggal dan semester, sehingga rekap lama tetap tersedia saat dibutuhkan.</p></div></article>
          </div>
        </div>
      </section>

      <section class="contact-band" id="kontak" aria-labelledby="kontakTitle">
        <div class="sheet contact-grid">
          <div>
            <h2 id="kontakTitle">Pemilik dan kontak</h2>
            <p>Buku Tatib dikelola oleh SMK Negeri 7 Batam. Untuk pertanyaan tentang data siswa, akun portal, atau penggunaan sistem, hubungi sekolah melalui kanal berikut.</p>
          </div>
          <ul class="contact-rows">
            <li><span>Alamat</span><span>Perumahan Sekawan Pemko, Kelurahan Belian, Kecamatan Batam Kota, Kota Batam, Kepulauan Riau 29463</span></li>
            <li><span>Telepon</span><a href="tel:+627784805790">(0778) 4805790</a></li>
            <li><span>Email</span><a href="mailto:smknegeri7batam@gmail.com">smknegeri7batam@gmail.com</a></li>
          </ul>
        </div>
      </section>

      <section class="roster-section" id="tim" aria-labelledby="timTitle">
        <div class="sheet">
          <div class="section-head"><span class="section-no">04</span><h2 id="timTitle">Tim pengembang</h2></div>
          <p class="section-lead">Sistem ini disusun oleh tim berikut. Peran tercantum di samping nama masing-masing.</p>
          <ul class="roster">
<?php foreach ($tim as $anggota): ?>
            <li class="person">
              <img src="assets/tim/<?= $e($anggota['foto']) ?>" alt="Foto <?= $e($anggota['nama']) ?>" width="<?= $anggota['w'] ?>" height="<?= $anggota['h'] ?>" loading="lazy">
              <div class="person-body">
                <h3><?= $e($anggota['nama']) ?></h3>
                <p><?= $e($anggota['peran']) ?></p>
<?php if ($anggota['portofolio'] !== ''): ?>
                <a class="person-link" href="<?= $e($anggota['portofolio']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Lihat portofolio <?= $e($anggota['nama']) ?>, dibuka di tab baru">Lihat portofolio</a>
<?php else: ?>
                <span class="person-link person-link--pending">Portofolio belum tersedia</span>
<?php endif; ?>
              </div>
            </li>
<?php endforeach; ?>
          </ul>
          <p class="advisor">Pembimbing: Debby Fransurya</p>
        </div>
      </section>
    </main>

    <footer class="site-footer">
      <div class="sheet footer-inner">
        <p>&copy; 2026 SMK NEGERI 7 BATAM<br>Dibimbing Debby Fransurya</p>
        <nav class="footer-links" aria-label="Navigasi bawah">
          <a href="<?= $isLoggedIn ? 'dashboard.php' : 'index.php' ?>">Beranda</a>
          <a href="index.php#faq">FAQ</a>
          <a href="#tim">Tim pengembang</a>
        </nav>
      </div>
    </footer>
  </div>
</body>
</html>
