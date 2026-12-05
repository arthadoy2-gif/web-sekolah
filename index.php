<?php
session_start();
require 'koneksi.php';

$login_error = '';
$login_open = false;

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['login'])) {
    $input_nisn = $_POST['NISN'] ?? '';
    $password = $_POST['password'] ?? '';
    $nisn = mysqli_real_escape_string($conn, $input_nisn);

    if (!empty($nisn) && !empty($password)) {
        $result = mysqli_query($conn, "SELECT * FROM users WHERE NISN = '$nisn'");
        if ($result && mysqli_num_rows($result) === 1) {
            $row = mysqli_fetch_assoc($result);
            if (password_verify($password, $row['password']) || $password === $row['password']) {
                if ($row['status'] !== 'aktif') {
                    $login_error = 'Akun Anda tidak aktif. Hubungi administrator untuk mengaktifkan kembali.';
                } else {
                    session_regenerate_id(true);
                    unset($_SESSION['semester'], $_SESSION['semester_aktif_saat_pilih']);

                    $token_login = bin2hex(random_bytes(32));
                    mysqli_query($conn, "UPDATE users SET session_token = '$token_login' WHERE id = " . (int)$row['id']);

                    $_SESSION['user_id'] = $row['id'];
                    $_SESSION['NISN'] = $row['NISN'];
                    $_SESSION['login_token'] = $token_login;
                    header("Location: dashboard.php");
                    exit;
                }
            } else {
                $login_error = 'Password yang Anda masukkan salah!';
            }
        } else {
            $login_error = 'NISN tidak ditemukan!';
        }
    } else {
        $login_error = 'NISN dan Password wajib diisi!';
    }
    $login_open = true;
}

function e_login($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Buku Tatib (Tata Tertib), Sistem Pemantauan Disiplin Siswa SMK Negeri 7 Batam</title>
  <meta name="description" content="Catat pelanggaran dan prestasi saat kejadian, pantau tindak lanjut, dan bagikan perkembangan siswa kepada wali kelas dan orang tua dari satu data terpusat.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    html { scroll-behavior: smooth; scroll-padding-top: 108px; }
    body {
      font-family: 'Inter', system-ui, sans-serif;
      background: #F6FBFD;
      color: #15324A;
      -webkit-font-smoothing: antialiased;
      line-height: 1.6;
    }
    :root {
      --navy: #083B61;
      --blue: #0B4F7C;
      --orange: #FF8A34;
      --orange-soft: #FFF0E4;
      --green: #22A772;
      --green-ink: #14663D;
      --green-soft: #E8FAF7;
      --ink: #15324A;
      --muted: #546E80;
      --bg: #F6FBFD;
      --blue-soft: #EAF6FF;
      --line: #D5E5EE;
      --white: #ffffff;
      --focus: #0B4F7C;
    }
    :focus-visible {
      outline: 3px solid var(--focus);
      outline-offset: 2px;
      border-radius: 4px;
    }
    .skip-link {
      position: absolute; left: 16px; top: -60px; z-index: 100;
      background: var(--navy); color: #fff; padding: 12px 18px;
      border-radius: 12px; text-decoration: none; font-weight: 700; font-size: 14px;
      transition: top .2s;
    }
    .skip-link:focus { top: 12px; }
    .page { max-width: 1440px; margin: 0 auto; overflow-x: hidden; overflow-x: clip; }
    .wrap { padding-left: 88px; padding-right: 88px; }
    .eyebrow {
      display: inline-block; font-size: 12px; font-weight: 800;
      letter-spacing: .12em; text-transform: uppercase; color: var(--blue);
      border-left: 4px solid var(--orange); padding-left: 10px; line-height: 1.4;
    }
    .eyebrow--light { color: var(--orange); }
    h1, h2, h3 { line-height: 1.15; letter-spacing: -0.01em; }
    .section-title { font-size: clamp(28px, 3.4vw, 40px); font-weight: 800; color: var(--ink); }
    .section-desc { color: var(--muted); font-size: 16px; max-width: 640px; }
    .btn {
      display: inline-flex; align-items: center; justify-content: center; gap: 10px;
      min-height: 48px; padding: 12px 24px; border-radius: 12px;
      font-size: 15px; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid transparent;
    }
    .btn--primary { background: var(--navy); color: #fff; }
    .btn--primary:hover { background: var(--blue); }
    .btn--ghost { background: var(--white); color: var(--blue); border-color: var(--line); }
    .btn--ghost:hover { border-color: var(--blue); }
    .btn svg { width: 17px; height: 17px; flex-shrink: 0; }

    /* Header */
    .site-header {
      position: sticky; top: 12px; z-index: 50; margin: 12px 24px 0;
      background: var(--white); border: 1px solid var(--line); border-radius: 16px;
      display: flex; align-items: center; justify-content: space-between;
      min-height: 85px;
      padding: 10px 12px 10px 18px; gap: 16px;
    }
    .brand { display: flex; align-items: center; gap: 12px; text-decoration: none; flex-shrink: 0; }
    .brand img { width: 52px; height: 42px; object-fit: contain; flex-shrink: 0; }
    .brand-name { color: var(--navy); font-size: 17px; font-weight: 800; line-height: 1.1; }
    .brand-sub { color: var(--blue); font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }
    .nav-list { display: flex; align-items: center; gap: 26px; list-style: none; }
    .nav-list a:not(.btn) { font-size: 14px; color: var(--muted); text-decoration: none; padding: 12px 4px; }
    .nav-list a:not(.btn):hover { color: var(--blue); }
    .nav-cta { display: none; }
    .header-actions { display: flex; align-items: center; gap: 10px; }
    .menu-btn {
      display: none; min-width: 48px; min-height: 48px; border-radius: 12px;
      border: 1px solid var(--line); background: var(--white); cursor: pointer;
      align-items: center; justify-content: center; gap: 8px;
      font-size: 14px; font-weight: 700; color: var(--blue); padding: 0 16px;
    }
    .menu-btn svg { width: 22px; height: 22px; }

    /* Hero */
    .hero {
      display: grid; grid-template-columns: 1.05fr .95fr; gap: 56px; align-items: center;
      padding-top: 72px; padding-bottom: 72px;
      background: linear-gradient(140deg, #DDFBF7 0%, #DDF4FF 56%, #C9E9FF 100%);
      border-radius: 0 0 16px 16px;
    }
    .hero-copy { display: flex; flex-direction: column; gap: 20px; }
    .hero h1 { font-size: clamp(34px, 4.4vw, 58px); font-weight: 800; color: var(--navy); line-height: 1.08; }
    .hero p.lead { color: var(--muted); font-size: clamp(16px, 1.4vw, 19px); max-width: 560px; }
    .hero-cta { display: flex; gap: 12px; flex-wrap: wrap; }
    .hero-note { display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--blue); }
    .hero-note svg { width: 18px; height: 18px; flex-shrink: 0; }
    .hero-visual {
      background: var(--white); border: 1px solid var(--line); border-radius: 16px;
      box-shadow: 0px 18px 44px rgba(8, 59, 97, 0.14);
      overflow: hidden;
    }
    .hero-visual-head {
      display: flex; align-items: center; justify-content: space-between;
      padding: 16px 20px; border-bottom: 1px solid var(--line);
    }
    .hero-visual-head strong { font-size: 15px; }
    .hero-visual-head span { font-size: 12px; color: var(--muted); }
    .chip {
      display: inline-flex; align-items: center; font-size: 11px; font-weight: 800;
      text-transform: uppercase; letter-spacing: .06em;
      background: var(--blue-soft); color: var(--blue);
      border-radius: 8px; padding: 6px 10px;
    }
    .hero-form { padding: 20px; display: flex; flex-direction: column; gap: 14px; }
    .field label { display: block; font-size: 12px; font-weight: 700; color: var(--ink); margin-bottom: 6px; }
    .field .fake-input {
      border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px;
      font-size: 14px; color: var(--ink); background: var(--bg);
      display: flex; justify-content: space-between; align-items: center; gap: 8px;
    }
    .field .fake-input em { font-style: normal; color: var(--muted); font-size: 13px; }
    .point-row { display: flex; gap: 10px; }
    .point-opt {
      flex: 1; border: 1px solid var(--line); border-radius: 12px; padding: 10px;
      font-size: 13px; font-weight: 700; text-align: center;
    }
    .point-opt.is-neg { background: var(--orange-soft); border-color: #f3c79b; color: var(--ink); }
    .point-opt.is-pos { background: var(--green-soft); border-color: #a9dfc9; color: var(--green-ink); }
    .hero-activity { border-top: 1px solid var(--line); padding: 16px 20px; display: flex; flex-direction: column; gap: 10px; background: #FBFEFF; }
    .hero-activity li { list-style: none; display: flex; align-items: center; gap: 10px; font-size: 13px; }
    .avatar { width: 32px; height: 32px; border-radius: 50%; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; }
    .avatar--a { background: var(--orange-soft); color: var(--ink); }
    .avatar--b { background: var(--green-soft); color: var(--green-ink); }
    .pts { margin-left: auto; font-weight: 800; font-size: 14px; }
    .pts--neg { color: #9A4A00; }
    .pts--pos { color: var(--green-ink); }
    .caption { font-size: 12px; color: var(--muted); }

    /* Strip */
    .strip { background: var(--navy); padding-top: 36px; padding-bottom: 36px; display: grid; grid-template-columns: 280px 1fr; gap: 32px; align-items: start; }
    .strip h2 { color: #fff; font-size: 19px; font-weight: 700; }
    .strip .kicker { color: var(--orange); font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .1em; display: block; margin-bottom: 8px; }
    .strip-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0; }
    .strip-item { padding: 4px 24px; border-left: 1px solid rgba(255,255,255,.16); }
    .strip-item strong { display: block; color: #fff; font-size: 15px; margin-bottom: 4px; }
    .strip-item span { color: #CDEAF5; font-size: 13px; }

    /* Sections */
    section.block { padding-top: 88px; padding-bottom: 88px; }
    .sec-head { display: flex; flex-direction: column; gap: 14px; margin-bottom: 40px; max-width: 760px; }
    .sec-head--center { align-items: center; text-align: center; margin-left: auto; margin-right: auto; }
    .sec-head--center .section-desc { text-align: center; }

    /* Manfaat: lead + 3 */
    .role-lead {
      display: grid; grid-template-columns: 64px 1fr 1fr; gap: 24px; align-items: start;
      background: var(--white); border: 1px solid var(--line); border-radius: 16px; padding: 28px; margin-bottom: 18px;
    }
    .icon-tile { width: 56px; height: 56px; border-radius: 16px; display: flex; align-items: center; justify-content: center; }
    .icon-tile svg { width: 26px; height: 26px; }
    .icon-tile--blue { background: var(--blue-soft); color: var(--blue); }
    .icon-tile--green { background: var(--green-soft); color: var(--green-ink); }
    .icon-tile--orange { background: var(--orange-soft); color: #9A4A00; }
    .role-tag { font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; }
    .role-tag--blue { color: var(--blue); }
    .role-tag--green { color: var(--green-ink); }
    .role-tag--orange { color: #9A4A00; }
    .role-lead h3, .role-card h3 { font-size: 21px; font-weight: 700; margin: 6px 0 8px; }
    .role-lead p, .role-card p { font-size: 14px; color: var(--muted); }
    .check-list { list-style: none; display: flex; flex-direction: column; gap: 10px; margin-top: 14px; }
    .check-list li { display: flex; gap: 10px; align-items: flex-start; font-size: 13px; }
    .check-list svg { width: 18px; height: 18px; color: var(--green-ink); flex-shrink: 0; margin-top: 2px; }
    .role-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; }
    .role-card { background: var(--white); border: 1px solid var(--line); border-radius: 16px; padding: 24px; display: flex; flex-direction: column; gap: 4px; }

    /* Cara kerja */
    .steps { background: var(--green-soft); border-radius: 16px; padding-top: 72px; padding-bottom: 72px; }
    .steps-head { display: flex; justify-content: space-between; align-items: end; gap: 32px; margin-bottom: 36px; flex-wrap: wrap; }
    .step-list { list-style: none; display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; counter-reset: step; }
    .step {
      background: var(--white); border: 1px solid var(--line); border-radius: 16px; padding: 24px;
      display: flex; flex-direction: column; gap: 10px; position: relative;
    }
    .step-num {
      width: 36px; height: 36px; border-radius: 12px; background: var(--navy); color: #fff;
      display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 15px;
    }
    .step h3 { font-size: 18px; }
    .step p { font-size: 14px; color: var(--muted); }
    .step .meta { font-size: 12px; font-weight: 700; color: var(--blue); background: var(--blue-soft); border-radius: 8px; padding: 8px 10px; margin-top: 4px; }

    /* Fitur split */
    .fit-split { display: grid; grid-template-columns: 380px 1fr; gap: 48px; align-items: start; }
    .fit-sticky { position: sticky; top: 100px; display: flex; flex-direction: column; gap: 16px; }
    .fit-list { list-style: none; display: flex; flex-direction: column; gap: 14px; }
    .fit-item { background: var(--white); border: 1px solid var(--line); border-radius: 16px; padding: 22px; display: grid; grid-template-columns: 56px 1fr; gap: 18px; }
    .fit-item h3 { font-size: 18px; margin-bottom: 6px; }
    .fit-item p { font-size: 14px; color: var(--muted); }
    .fit-item .meta { display: block; margin-top: 10px; font-size: 12px; font-weight: 700; color: var(--blue); }
    .fit-item--lead { border-color: var(--navy); background: #FBFEFF; }
    .fit-item--lead h3 { font-size: 20px; }

    /* Dashboard */
    .dash { background: var(--navy); border-radius: 16px; margin: 0 24px; padding: 72px 88px; display: flex; flex-direction: column; gap: 32px; align-items: center; }
    .dash h2 { color: #fff; font-size: clamp(26px, 3vw, 38px); font-weight: 800; text-align: center; max-width: 720px; }
    .dash .sub { color: #CDEAF5; text-align: center; max-width: 640px; font-size: 15px; }
    .mock {
      width: 100%; background: #F5F9FB; border-radius: 16px; overflow: hidden;
      box-shadow: 0px 18px 44px rgba(0, 0, 0, 0.28);
    }
    .mock-bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 14px 20px; background: #fff; border-bottom: 1px solid var(--line); }
    .mock-bar strong { font-size: 13px; }
    .mock-menu-btn {
      display: none; align-items: center; gap: 8px; min-height: 44px; padding: 0 14px;
      border-radius: 12px; border: 1px solid var(--line); background: var(--white); cursor: pointer;
      font-size: 13px; font-weight: 700; color: var(--blue); font-family: inherit;
    }
    .mock-menu-btn svg { width: 18px; height: 18px; }
    .mock-user { display: flex; align-items: center; gap: 10px; font-size: 12px; }
    .mock-user .avatar { background: var(--blue-soft); color: var(--blue); }
    .mock-body { display: grid; grid-template-columns: 190px 1fr; }
    .mock-side { background: #fff; padding: 18px 14px; display: flex; flex-direction: column; gap: 6px; border-right: 1px solid var(--line); }
    .mock-side span { font-size: 12px; padding: 10px 12px; border-radius: 8px; color: var(--muted); }
    .mock-side span.on { background: var(--blue-soft); color: var(--blue); font-weight: 700; }
    .mock-side .sem { margin-top: auto; background: var(--green-soft); border-radius: 12px; padding: 12px; font-size: 11px; color: var(--green-ink); }
    .mock-main { padding: 22px; display: flex; flex-direction: column; gap: 14px; }
    .mock-cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
    .mock-cards div { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 14px; }
    .mock-cards small { color: var(--muted); font-size: 11px; display: block; }
    .mock-cards b { font-size: 22px; display: block; margin: 2px 0; }
    .mock-cards i { font-style: normal; font-size: 11px; font-weight: 700; }
    .i-green { color: var(--green-ink); } .i-orange { color: #9A4A00; } .i-blue { color: var(--blue); }
    .mock-rows { display: flex; flex-direction: column; gap: 8px; }
    .mock-rows div { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 10px 12px; display: flex; align-items: center; gap: 10px; font-size: 12px; }
    .mock-foot { padding: 10px 20px; font-size: 12px; color: var(--muted); background: #fff; border-top: 1px solid var(--line); }

    /* FAQ */
    .faq { max-width: 760px; margin: 0 auto; }
    .faq details { background: var(--white); border: 1px solid var(--line); border-radius: 12px; padding: 18px 20px; margin-bottom: 12px; }
    .faq summary { font-weight: 700; font-size: 15px; cursor: pointer; min-height: 44px; display: flex; align-items: center; }
    .faq details p { font-size: 14px; color: var(--muted); margin-top: 8px; }

    /* Demo */
    .demo { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; align-items: start; background: var(--blue-soft); border-radius: 16px; padding: 56px; }
    .demo form { background: var(--white); border: 1px solid var(--line); border-radius: 16px; padding: 28px; display: flex; flex-direction: column; gap: 14px; }
    .demo label { font-size: 13px; font-weight: 700; display: block; margin-bottom: 6px; }
    .demo input, .demo textarea {
      width: 100%; border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px;
      font-size: 14px; font-family: inherit; background: var(--bg); color: var(--ink); min-height: 48px;
    }
    .form-ok { display: none; background: var(--green-soft); border: 1px solid #a9dfc9; color: var(--green-ink); border-radius: 12px; padding: 14px 16px; font-size: 14px; font-weight: 600; }
    .form-ok.show { display: block; }
    .form-err { display: none; background: #FDECEC; border: 1px solid #F5C6C2; color: #9A1C14; border-radius: 12px; padding: 14px 16px; font-size: 14px; font-weight: 600; }
    .form-err.show { display: block; }

    footer.site-footer { background: var(--navy); color: #CDEAF5; margin-top: 0; }
    .footer-grid { display: grid; grid-template-columns: 1.3fr 0.7fr 1fr; gap: 40px; padding: 56px 88px 40px; max-width: 1440px; margin: 0 auto; }
    .footer-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; }
    .footer-brand img { width: 52px; height: 52px; object-fit: contain; }
    .footer-brand-name { color: #fff; font-size: 17px; font-weight: 800; line-height: 1.2; }
    .footer-brand-sub { color: #CDEAF5; font-size: 12px; }
    .footer-desc { font-size: 14px; line-height: 1.8; margin-top: 14px; max-width: 380px; }
    .footer-title { color: #fff; font-size: 16px; font-weight: 800; margin-bottom: 14px; }
    .footer-links { list-style: none; display: flex; flex-direction: column; gap: 4px; }
    .footer-links a { color: #CDEAF5; font-size: 14px; text-decoration: none; padding: 7px 0; display: flex; align-items: center; min-height: 44px; }
    .footer-links a:hover { color: #fff; }
    .footer-contact { list-style: none; display: flex; flex-direction: column; gap: 12px; font-size: 14px; }
    .footer-contact li { display: flex; gap: 10px; align-items: flex-start; line-height: 1.6; }
    .footer-contact svg { width: 18px; height: 18px; flex-shrink: 0; color: var(--orange); margin-top: 2px; }
    .footer-contact li:first-child { align-items: flex-start; }
    .footer-contact li:not(:first-child) { align-items: center; }
    .footer-contact li:not(:first-child) svg { margin-top: 0; }
    .footer-contact a { color: #CDEAF5; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; min-height: 44px; }
    .footer-contact a:hover { color: #fff; }
    .site-footer a:focus-visible { outline-color: var(--orange); }
    .footer-bottom { border-top: 1px solid rgba(255,255,255,.14); padding: 20px 88px; text-align: center; font-size: 13px; color: #CDEAF5; max-width: 1440px; margin: 0 auto; }
    .footer-team { margin: 12px auto 0; font-size: 12px; line-height: 1.8; color: #CDEAF5; max-width: 760px; }
    .footer-team a {
      display: inline-flex; align-items: center; min-height: 44px; padding: 0 8px;
      color: #CDEAF5; font-weight: 600; text-decoration: underline; text-underline-offset: 4px;
    }
    .footer-team a:hover { color: #fff; }

    /* ========================================= */
    /* GAYA KHUSUS MODAL LOGIN MELAYANG          */
    /* ========================================= */
    .modal-overlay {
      position: fixed; top: 0; left: 0; width: 100%; height: 100%;
      background: rgba(8, 59, 97, 0.5); backdrop-filter: blur(4px);
      z-index: 9999; display: flex; align-items: center; justify-content: center;
      opacity: 0; pointer-events: none; transition: opacity 0.3s ease; padding: 20px;
    }
    .modal-overlay.show { opacity: 1; pointer-events: auto; }
    .modal-content {
      background: var(--white); border-radius: 24px; padding: 40px; width: 100%; max-width: 420px;
      position: relative; transform: scale(0.95); transition: transform 0.3s ease;
      box-shadow: 0 25px 50px -12px rgba(8, 59, 97, 0.25);
    }
    .modal-overlay.show .modal-content { transform: scale(1); }
    .modal-close {
      position: absolute; top: 24px; right: 24px; background: transparent; border: none;
      color: var(--muted); cursor: pointer; transition: color 0.2s; padding: 4px;
    }
    .modal-close:hover { color: #dc2626; }
    .modal-close svg { width: 24px; height: 24px; }
    
    .modal-header { text-align: center; margin-bottom: 24px; }
    .modal-header h2 { font-size: 28px; font-weight: 800; color: var(--navy); margin-bottom: 4px; }
    .modal-header p.sub { color: var(--blue); font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; }
    .modal-header img { height: 80px; margin: 20px auto 12px; object-fit: contain; filter: drop-shadow(0 4px 6px rgba(0,0,0,0.1)); }
    .modal-header p.desc { color: var(--muted); font-size: 14px; }
    
    .modal-form .field { margin-bottom: 20px; text-align: left; }
    .modal-form .field label { display: block; font-size: 13px; font-weight: 700; color: var(--ink); margin-bottom: 8px; }
    .modal-form .input-wrapper { position: relative; }
    .modal-form input {
      width: 100%; padding: 14px 16px; border-radius: 12px; border: 1px solid var(--line);
      background: var(--bg); font-family: inherit; font-size: 14px; color: var(--ink); transition: all 0.2s;
    }
    .modal-form input:focus { outline: none; border-color: var(--blue); background: var(--white); box-shadow: 0 0 0 3px var(--blue-soft); }
    .modal-form .input-wrapper input { padding-right: 48px; }
    
    .modal-form .toggle-pw {
      position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
      background: none; border: none; color: var(--muted); cursor: pointer; padding: 4px;
    }
    .modal-form .toggle-pw:hover { color: var(--blue); }
    .modal-form .toggle-pw svg { width: 20px; height: 20px; }
    
    .modal-form .btn-submit {
      width: 100%; background: var(--navy); color: var(--white); font-weight: 700; font-size: 15px;
      padding: 14px; border: none; border-radius: 12px; cursor: pointer; transition: background 0.2s, transform 0.2s;
      margin-top: 8px; font-family: inherit; box-shadow: 0 10px 15px -3px rgba(8, 59, 97, 0.2);
    }
    .modal-form .btn-submit:hover { background: var(--blue); transform: translateY(-1px); }

    @media (max-width: 1100px) {
      .wrap { padding-left: 5%; padding-right: 5%; }
      .hero { grid-template-columns: 1fr; gap: 36px; padding-top: 48px; }
      .strip { grid-template-columns: 1fr; }
      .strip-grid { grid-template-columns: 1fr 1fr; gap: 20px; }
      .strip-item { padding: 0 0 0 16px; }
      .role-lead { grid-template-columns: 56px 1fr; }
      .role-lead .check-list { grid-column: 1 / -1; }
      .role-grid { grid-template-columns: 1fr 1fr; }
      .step-list { grid-template-columns: 1fr; }
      .fit-split { grid-template-columns: 1fr; }
      .fit-sticky { position: static; }
      .dash { margin: 0 12px; padding: 48px 5%; }
      .demo { grid-template-columns: 1fr; padding: 32px 5%; }
      /* Header mobile: bar ringkas + menu dropdown melayang */
      .site-header { top: 10px; margin: 10px 12px 0; padding: 8px 8px 8px 14px; gap: 12px; box-shadow: 0 8px 24px -10px rgba(8, 59, 97, .25); }
      .brand img { width: auto; height: 46px; }
      .header-actions .btn { display: none; }
      .menu-btn { display: inline-flex; }
      .site-header nav {
        position: absolute; top: calc(100% + 8px); left: 0; right: 0;
        background: var(--white); border: 1px solid var(--line); border-radius: 16px;
        box-shadow: 0 20px 44px -14px rgba(8, 59, 97, .35);
        padding: 8px;
        opacity: 0; visibility: hidden; transform: translateY(-8px);
        transition: opacity .18s ease, transform .18s ease, visibility 0s linear .18s;
      }
      .site-header.nav-open nav { opacity: 1; visibility: visible; transform: none; transition-delay: 0s; }
      .nav-list { flex-direction: column; align-items: stretch; gap: 2px; }
      .nav-list a:not(.btn) { display: flex; align-items: center; min-height: 48px; padding: 12px 14px; border-radius: 10px; font-size: 15px; }
      .nav-list a:not(.btn):hover { background: var(--blue-soft); }
      .nav-cta { display: block; margin-top: 6px; padding-top: 8px; border-top: 1px solid var(--line); }
      .nav-cta .btn { width: 100%; }
    }
    @media (max-width: 700px) {
      section.block { padding-top: 56px; padding-bottom: 56px; }
      .hero-cta .btn { width: 100%; }
      .strip-grid { grid-template-columns: 1fr; }
      .role-grid { grid-template-columns: 1fr; }
      .fit-item { grid-template-columns: 1fr; }
      .mock-body { grid-template-columns: 1fr; }
      .mock-side { display: none; }
      .mock.open .mock-side { display: flex; }
      .mock-menu-btn { display: inline-flex; }
      .mock-cards { grid-template-columns: 1fr; }
      .footer-grid { grid-template-columns: 1fr; gap: 32px; padding: 40px 5% 32px; }
      .footer-bottom { padding: 18px 5%; }
      .modal-content { padding: 30px 20px; }
    }
    @media (prefers-reduced-motion: reduce) {
      html { scroll-behavior: auto; }
      * { transition: none !important; }
    }
  </style>
</head>
<body>
  <a class="skip-link" href="#konten">Lewati ke konten utama</a>
  <div class="page">

    <header class="site-header" id="header">
      <a class="brand" href="#beranda" aria-label="Buku Tatib SMK Negeri 7 Batam, kembali ke beranda">
        <img src="assets/logo_skaju.jpeg" alt="Logo SMK Negeri 7 Batam" onerror="this.style.display='none'">
        <span><span class="brand-name">Buku Tatib

        </span><br><span class="brand-sub">SMK Negeri 7 Batam</span></span>
      </a>
      <nav aria-label="Navigasi utama">
        <ul class="nav-list" id="navList">
          <li><a href="#beranda">Beranda</a></li>
          <li><a href="#manfaat">Manfaat</a></li>
          <li><a href="#cara-kerja">Cara Kerja</a></li>
          <li><a href="#fitur">Fitur</a></li>
          <li><a href="#faq">FAQ</a></li>
          <li class="nav-cta"><a class="btn btn--primary" href="#loginModal">Masuk Portal Sekolah</a></li>
        </ul>
      </nav>
      <div class="header-actions">
        <a class="btn btn--primary" href="#loginModal">Masuk Portal Sekolah</a>
        <button class="menu-btn" id="menuBtn" aria-expanded="false" aria-controls="navList" aria-label="Buka menu navigasi">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>Menu
        </button>
      </div>
    </header>

    <main id="konten">
      <section class="hero wrap" id="beranda" aria-labelledby="heroTitle">
        <div class="hero-copy">
          <span class="eyebrow">Untuk tim kesiswaan SMK Negeri 7 Batam</span>
          <h1 id="heroTitle">Catat point hari ini, pantau pembinaan sampai tuntas.</h1>
          <p class="lead">Pilih siswa, pilih kategori sesuai tata tertib, tulis kronologi singkat. Nilai terisi otomatis, riwayat tersimpan rapi, dan wali kelas serta orang tua membaca data yang sama.</p>
          <div class="hero-cta">
            <a class="btn btn--primary" href="#loginModal">Masuk Portal Sekolah
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
            <a class="btn btn--ghost" href="#cara-kerja">Lihat Cara Mencatat Point</a>
          </div>
          <p class="hero-note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg>
            Hak akses per peran. Data tersimpan di server sekolah.
          </p>
        </div>
        <div class="hero-visual" role="img" aria-label="Contoh tampilan formulir pencatatan poin Buku Tatib">
          <div class="hero-visual-head">
            <div><strong>Catat Point</strong><br><span>Formulir ringkas untuk guru piket dan BK</span></div>
            <span class="chip">Contoh</span>
          </div>
          <div class="hero-form" aria-hidden="true">
            <div class="field">
              <label>Siswa</label>
              <div class="fake-input">[Nama siswa], [kelas] <em>Cari nama atau NIS</em></div>
            </div>
            <div class="field">
              <label>Jenis catatan</label>
              <div class="point-row">
                <div class="point-opt is-neg">Pelanggaran, -5</div>
                <div class="point-opt is-pos">Prestasi, +10</div>
              </div>
            </div>
            <div class="field">
              <label>Kronologi singkat</label>
              <div class="fake-input"><em>Membantu menengahi konflik saat istirahat</em></div>
            </div>
          </div>
          <ul class="hero-activity" aria-hidden="true">
            <li><span class="avatar avatar--a">S</span> [Nama siswa], X TKJ 2 <span class="pts pts--neg">-5</span></li>
            <li><span class="avatar avatar--b">S</span> [Nama siswa], XI RPL 1 <span class="pts pts--pos">+25</span></li>
          </ul>
          <p class="caption" style="padding: 12px 20px;">Contoh tampilan dengan data ilustrasi, bukan data siswa sebenarnya.</p>
        </div>
      </section>

      <div class="strip wrap" aria-label="Hal yang dibantu sistem">
        <div><span class="kicker">Dari catatan menjadi tindak lanjut</span><h2>Satu alur untuk mencatat, memantau, dan melaporkan.</h2></div>
        <div class="strip-grid">
          <div class="strip-item"><strong>Dicatat saat kejadian</strong><span>Kategori dan bobot mengikuti tata tertib sekolah.</span></div>
          <div class="strip-item"><strong>Dibaca peran masing-masing</strong><span>Guru, wali kelas, dan orang tua melihat ringkasan yang sesuai.</span></div>
          <div class="strip-item"><strong>Tindak lanjut terdokumentasi</strong><span>Konseling dan pembinaan tercatat dalam satu alur.</span></div>
          <div class="strip-item"><strong>Rekap siap dibuka</strong><span>Catatan tersusun per tanggal untuk rapat.</span></div>
        </div>
      </div>

      <section class="block wrap" id="manfaat" aria-labelledby="manfaatTitle">
        <div class="sec-head">
          <span class="eyebrow">Manfaat untuk semua peran</span>
          <h2 class="section-title" id="manfaatTitle">Satu data, setiap peran bergerak selaras.</h2>
          <p class="section-desc">Informasi yang sama tampil sesuai kebutuhan masing-masing, agar tindak lanjut terasa konsisten dan bisa dipertanggungjawabkan.</p>
        </div>
        <article class="role-lead">
          <div class="icon-tile icon-tile--blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4a3 3 0 0 1 6 0M9 13l2 2 4-4"/></svg>
          </div>
          <div>
            <span class="role-tag role-tag--blue">Guru Piket dan BK, pengguna utama</span>
            <h3>Catat dalam hitungan detik, lengkap dengan konteks.</h3>
            <p>Selesaikan pencatatan di tempat kejadian. Pilih kategori, nilai terisi otomatis, tambahkan kronologi dan tindak lanjut awal.</p>
          </div>
          <ul class="check-list">
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Point positif dan pelanggaran dalam satu formulir</li>
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Riwayat konseling tersambung ke catatan point</li>
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Revisi tercatat, data lama tidak hilang</li>
          </ul>
        </article>
        <div class="role-grid">
          <article class="role-card">
            <div class="icon-tile icon-tile--green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg></div>
            <span class="role-tag role-tag--green">Wali Kelas</span>
            <h3>Lihat kelas secara utuh.</h3>
            <p>Kenali pola lebih dini dan beri dukungan sebelum masalah membesar.</p>
            <ul class="check-list">
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Ringkasan per siswa dan per kelas</li>
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Penanda siswa yang perlu perhatian</li>
            </ul>
          </article>
          <article class="role-card">
            <div class="icon-tile icon-tile--orange"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 11h-6"/></svg></div>
            <span class="role-tag role-tag--orange">Orang Tua</span>
            <h3>Terhubung tanpa menebak.</h3>
            <p>Terima informasi perkembangan yang jelas dan proporsional.</p>
            <ul class="check-list">
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Pantau prestasi dan pelanggaran anak</li>
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Lihat tindak lanjut yang dilakukan sekolah</li>
            </ul>
          </article>
          <article class="role-card">
            <div class="icon-tile icon-tile--blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.2a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.2a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3h0a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.2a1.7 1.7 0 0 0 1 1.5h0a1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9v0a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.2a1.7 1.7 0 0 0-1.5 1z"/></svg></div>
            <span class="role-tag role-tag--blue">Admin Sekolah</span>
            <h3>Atur sistem tanpa repot.</h3>
            <p>Kelola data master, hak akses, kategori point, dan laporan.</p>
            <ul class="check-list">
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Impor data siswa dan rombel</li>
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Rekap siap dibuka kapan saja</li>
            </ul>
          </article>
        </div>
      </section>

      <section class="steps wrap" id="cara-kerja" aria-labelledby="caraTitle">
        <div class="steps-head">
          <div class="sec-head" style="margin-bottom:0;">
            <span class="eyebrow">Cara kerja</span>
            <h2 class="section-title" id="caraTitle">Tiga langkah dari kejadian sampai laporan.</h2>
            <p class="section-desc">Alur ini mengikuti ritme kerja sekolah. Cepat saat mencatat, jelas saat membaca, rapi saat melapor.</p>
          </div>
          <a class="btn btn--primary" href="#loginModal">Coba Alur Ini di Portal</a>
        </div>
        <ol class="step-list">
          <li class="step"><span class="step-num">1</span><h3>Catat kejadian</h3><p>Guru memilih siswa dan kategori, menulis kronologi singkat. Bobot point terisi otomatis sesuai tata tertib.</p><span class="meta">Contoh: terlambat, -5. Membantu teman, +10.</span></li>
          <li class="step"><span class="step-num">2</span><h3>Pantau dan tindak lanjuti</h3><p>Wali kelas dan BK melihat tren per siswa dan per kelas, mencatat konseling, dan menandai kasus yang perlu follow-up.</p><span class="meta">Urut: per tanggal pencatatan.</span></li>
          <li class="step"><span class="step-num">3</span><h3>Bagikan dan laporkan</h3><p>Orang tua menerima ringkasan yang proporsional. Admin menyusun rekap untuk rapat dan evaluasi tata tertib.</p><span class="meta">Arsip: rekap per tanggal untuk rapat.</span></li>
        </ol>
      </section>

      <section class="block wrap" id="fitur" aria-labelledby="fiturTitle">
        <div class="fit-split">
          <div class="fit-sticky">
            <span class="eyebrow">Fitur inti</span>
            <h2 class="section-title" id="fiturTitle">Lengkap tanpa membuat guru belajar sistem yang rumit.</h2>
            <p class="section-desc">Empat kemampuan yang saling terhubung. Mulai dari formulir tercepat, sisanya mengikuti.</p>
            <a class="btn btn--ghost" href="#demo">Minta Demo untuk Sekolah Anda</a>
          </div>
          <ul class="fit-list">
            <li class="fit-item fit-item--lead">
              <div class="icon-tile icon-tile--blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4a3 3 0 0 1 6 0M9 13l2 2 4-4"/></svg></div>
              <div><h3>Pencatatan point</h3><p>Pilih siswa, kategori, dan kronologi dalam alur ringkas. Nilai terisi otomatis sesuai aturan sekolah, untuk pelanggaran maupun prestasi.</p><span class="meta">Langkah pertama pada alur kerja, untuk guru piket dan BK</span></div>
            </li>
            <li class="fit-item">
              <div class="icon-tile icon-tile--green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/></svg></div>
              <div><h3>Monitoring progres</h3><p>Pantau tren individu maupun kelas, lengkap dengan penanda siswa yang perlu perhatian dan status tindak lanjut yang sudah dilakukan.</p><span class="meta">Untuk: wali kelas, BK</span></div>
            </li>
            <li class="fit-item">
              <div class="icon-tile icon-tile--blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 11h-6"/></svg></div>
              <div><h3>Data siswa terpadu</h3><p>Profil siswa menyatukan identitas, rombel, wali kelas, riwayat point, prestasi, dan catatan pendampingan dalam jejak kronologis.</p><span class="meta">Untuk: admin, wali kelas</span></div>
            </li>
            <li class="fit-item">
              <div class="icon-tile icon-tile--orange"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h4"/></svg></div>
              <div><h3>Laporan berkala</h3><p>Susun rekap yang konsisten untuk rapat, evaluasi tata tertib, dan komunikasi orang tua. Buka saat dibutuhkan.</p><span class="meta">Untuk: admin, pimpinan sekolah</span></div>
            </li>
          </ul>
        </div>
      </section>

      <section class="dash" aria-labelledby="dashTitle">
        <span class="eyebrow eyebrow--light">Pratinjau dasbor</span>
        <h2 id="dashTitle">Bukan sekadar total point. Lihat konteks di balik setiap angka.</h2>
        <p class="sub">Semua pihak membaca data yang sama, dengan riwayat dan tindak lanjut yang membuat pembinaan lebih transparan.</p>
        <div class="mock" id="mockDash">
          <div class="mock-bar">
            <strong aria-hidden="true">Buku Tatib</strong>
            <button class="mock-menu-btn" id="mockMenuBtn" aria-expanded="false" aria-controls="mockSide" aria-label="Buka navigasi dasbor contoh">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>Menu
            </button>
            <div class="mock-user" aria-hidden="true"><span class="avatar">G</span><span>Akun Guru BK<br><span class="caption">Semester Ganjil 2026/2027</span></span></div>
          </div>
          <div class="mock-body">
            <div class="mock-side" id="mockSide" aria-hidden="true"><span class="on">Ringkasan</span><span>Catat Point</span><span>Data Siswa</span><span>Monitoring</span><span>Laporan</span><span class="sem">Data ilustrasi untuk pratinjau</span></div>
            <div class="mock-main" aria-hidden="true">
              <div class="mock-cards">
                <div><small>Catatan minggu ini</small><b>24</b><i class="i-green">12 selesai ditindaklanjuti</i></div>
                <div><small>Perlu follow-up</small><b>3</b><i class="i-orange">2 konseling terjadwal</i></div>
                <div><small>Siswa perlu perhatian</small><b>3</b><i class="i-blue">Ambang pembinaan tercapai</i></div>
              </div>
              <div class="mock-rows">
                <div><span class="avatar avatar--a">S</span> [Nama siswa], X TKJ 2, terlambat masuk kelas <span class="pts pts--neg">-5</span></div>
                <div><span class="avatar avatar--b">S</span> [Nama siswa], XI RPL 1, juara olimpiade <span class="pts pts--pos">+25</span></div>
                <div><span class="avatar avatar--a">S</span> [Nama siswa], X MM 1, menengahi konflik <span class="pts pts--pos">+10</span></div>
              </div>
            </div>
            <div class="mock-foot">Contoh tampilan dengan data ilustrasi.</div>
          </div>
        </div>
        <p class="sub" style="font-size:13px;">Contoh tampilan dengan data ilustrasi. Tampilan asli mengikuti hak akses masing-masing peran.</p>
      </section>

      <section class="block wrap" id="faq" aria-labelledby="faqTitle">
        <div class="sec-head sec-head--center">
          <span class="eyebrow">Pertanyaan yang sering ditanyakan</span>
          <h2 class="section-title" id="faqTitle">Jawaban singkat sebelum Anda masuk portal.</h2>
        </div>
        <div class="faq">
          <details><summary>Siapa saja yang bisa mencatat point?</summary><p>Guru piket, guru BK, dan wali kelas sesuai hak akses yang diatur admin. Setiap catatan menyimpan nama pencatat dan waktu pencatatan.</p></details>
          <details><summary>Bagaimana nilai point ditentukan?</summary><p>Admin mengatur kategori dan bobot sesuai tata tertib sekolah. Guru cukup memilih kategori, nilai terisi otomatis agar konsisten antar pencatat.</p></details>
          <details><summary>Apa yang bisa dilihat orang tua?</summary><p>Ringkasan prestasi dan pelanggaran anak beserta tindak lanjut sekolah. Detail yang tidak perlu tidak ditampilkan.</p></details>
          <details><summary>Bagaimana jika ada catatan yang keliru?</summary><p>Guru BK atau admin dapat merevisi. Perubahan tercatat sebagai revisi, sehingga riwayat awal tetap tersimpan untuk audit.</p></details>
          <details><summary>Apakah data semester lalu tetap tersimpan?</summary><p>Ya. Setiap catatan menyimpan tanggal pencatatan, dan label semester aktif tampil di portal. Format rekap untuk rapat disiapkan mengikuti tata tertib sekolah.</p></details>
        </div>
      </section>

      <section class="block wrap" id="demo" aria-labelledby="demoTitle">
        <div class="demo">
          <div>
            <span class="eyebrow">Siap dimulai</span>
            <h2 class="section-title" id="demoTitle" style="margin-top:12px;">Mulai dari satu kelas minggu ini.</h2>
            <p class="section-desc" style="margin-top:12px;">Isi formulir singkat. Tim kesiswaan akan menghubungi Anda untuk menjadwalkan demo memakai data contoh, tanpa mengganggu data asli.</p>
            <ul class="check-list" style="margin-top:20px;">
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Demo 30 menit bersama admin dan satu wali kelas</li>
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>Template kategori point sesuai tata tertib Anda</li>
            </ul>
          </div>
          <form id="demoForm" novalidate>
            <div><label for="fNama">Nama Anda</label><input id="fNama" name="nama" type="text" placeholder="Contoh: Nama lengkap Anda" autocomplete="name" required></div>
            <div><label for="fWa">Nomor WhatsApp sekolah</label><input id="fWa" name="whatsapp" type="tel" placeholder="Contoh: 0812xxxxxxx" autocomplete="tel" required></div>
            <div><label for="fPesan">Kebutuhan sekolah</label><textarea id="fPesan" name="pesan" rows="3" placeholder="Contoh: ingin merapikan pencatatan pelanggaran kelas X"></textarea></div>
            <p class="form-err" id="formErr" role="alert">Isi nama dan nomor WhatsApp dulu sebelum mengirim.</p>
            <p class="form-ok" id="formOk" role="status">Terima kasih. Permintaan demo tercatat di browser ini. Tim kesiswaan akan menindaklanjuti melalui portal.</p>
            <button class="btn btn--primary" type="submit">Kirim Permintaan Demo</button>
            <p class="caption">Sudah punya akun? <a href="#loginModal">Masuk portal sekolah</a> langsung.</p>
          </form>
        </div>
      </section>
    </main>

    <footer class="site-footer">
      <div class="footer-grid">
        <div>
          <a class="footer-brand" href="#beranda" aria-label="SMK Negeri 7 Batam, Sekolah Menengah Kejuruan Negeri, kembali ke beranda">
            <img src="assets/logo_skaju.jpeg" alt="Logo SMK Negeri 7 Batam" onerror="this.style.display='none'">
            <span><span class="footer-brand-name">SMK NEGERI 7 BATAM</span><br><span class="footer-brand-sub">Sekolah Menengah Kejuruan Negeri</span></span>
          </a>
          <p class="footer-desc">Buku Tatib, sistem informasi tata tertib untuk mencatat, memantau, dan melaporkan pembinaan siswa.</p>
        </div>
        <nav aria-label="Menu utama footer">
          <h2 class="footer-title">Menu Utama</h2>
          <ul class="footer-links">
            <li><a href="#beranda">Beranda</a></li>
            <li><a href="#manfaat">Manfaat</a></li>
            <li><a href="#cara-kerja">Cara Kerja</a></li>
            <li><a href="#fitur">Fitur</a></li>
            <li><a href="#faq">FAQ</a></li>
            <li><a href="#loginModal">Masuk Portal</a></li>
          </ul>
        </nav>
        <div>
          <h2 class="footer-title">Kontak Sekolah</h2>
          <ul class="footer-contact">
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
              <span>Perumahan Sekawan Pemko, Kelurahan Belian, Kecamatan Batam Kota, Kota Batam, Provinsi Kepulauan Riau, kode pos: 29463</span>
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
              <span>Kode Pos 29464</span>
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              <a href="tel:+627784805790">(0778) 4805790</a>
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
              <a href="mailto:smknegeri7batam@gmail.com">smknegeri7batam@gmail.com</a>
            </li>
          </ul>
        </div>
      </div>
      <div class="footer-bottom">
        <div>&copy; 2026 SMK NEGERI 7 BATAM<br>Dibimbing Debby Fransurya</div>
        <p class="footer-team"><a href="tentang.php">#about</a></p>
      </div>
    </footer>
  </div>

  <!-- MODAL LOGIN MELAYANG -->
  <div id="loginModal" class="modal-overlay" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="loginModalTitle" inert>
    <div class="modal-content">
      
      <button id="closeModalBtn" class="modal-close" aria-label="Tutup form login">
        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path></svg>
      </button>

      <div class="modal-header">
        <h2 id="loginModalTitle">Buku Tatib</h2>
        <p class="sub">SMK Negeri 7 Batam</p>
        <img src="assets/logo_skaju.jpeg" alt="Logo SMKN 7 Batam" onerror="this.style.display='none'">
        <p class="desc">Silakan masuk ke sistem tata tertib.</p>
      </div>

      <!-- Form diproses oleh halaman ini sendiri -->
      <form class="modal-form" method="POST" action="index.php">
        <?php if ($login_error): ?>
        <p role="alert" style="display:block;background:#FDECEC;border:1px solid #F5C6C2;color:#9A1C14;border-radius:12px;padding:12px 14px;font-size:14px;font-weight:600;margin:0 0 14px;"><?= e_login($login_error) ?></p>
        <?php endif; ?>
        <div class="field">
          <label for="modalNISN">NISN / Username</label>
          <input type="text" id="modalNISN" name="NISN" required placeholder="Masukkan NISN Anda">
        </div>
        <div class="field">
          <label for="modalPassword">Password</label>
          <div class="input-wrapper">
            <input type="password" id="modalPassword" name="password" required placeholder="••••••••">
            <button type="button" id="modalTogglePw" class="toggle-pw" aria-label="Tampilkan password">
              <svg id="modalEyeIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
              </svg>
            </button>
          </div>
        </div>
        <button type="submit" name="login" class="btn-submit">Masuk ke Portal</button>
      </form>
      
    </div>
  </div>

  <script>
    (function () {
      // 1. Logika Toggle Menu Mobile Header (dropdown melayang)
      var btn = document.getElementById('menuBtn');
      var header = document.getElementById('header');
      var navList = document.getElementById('navList');
      function setMenu(open) {
        header.classList.toggle('nav-open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
      }
      btn.addEventListener('click', function () {
        setMenu(!header.classList.contains('nav-open'));
      });
      // Tutup menu setelah pilih link
      navList.addEventListener('click', function (e) {
        if (e.target.closest('a')) setMenu(false);
      });
      // Tutup menu kalau tap di luar header
      document.addEventListener('click', function (e) {
        if (header.classList.contains('nav-open') && !header.contains(e.target)) setMenu(false);
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && header.classList.contains('nav-open')) {
          setMenu(false);
          btn.focus();
        }
      });

      // 2. Logika Dashboard Mockup
      var mockBtn = document.getElementById('mockMenuBtn');
      var mock = document.getElementById('mockDash');
      mockBtn.addEventListener('click', function () {
        var open = mock.classList.toggle('open');
        mockBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        mockBtn.setAttribute('aria-label', open ? 'Tutup navigasi dasbor contoh' : 'Buka navigasi dasbor contoh');
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && mock.classList.contains('open')) {
          mock.classList.remove('open');
          mockBtn.setAttribute('aria-expanded', 'false');
          mockBtn.setAttribute('aria-label', 'Buka navigasi dasbor contoh');
          mockBtn.focus();
        }
      });

      // 3. Logika Form Demo
      var form = document.getElementById('demoForm');
      var err = document.getElementById('formErr');
      var ok = document.getElementById('formOk');
      ['fNama', 'fWa'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function () { err.classList.remove('show'); });
      });
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var nama = document.getElementById('fNama');
        var wa = document.getElementById('fWa');
        if (!nama.value.trim() || !wa.value.trim()) {
          err.classList.add('show');
          ok.classList.remove('show');
          (!nama.value.trim() ? nama : wa).focus();
          return;
        }
        err.classList.remove('show');
        ok.classList.add('show');
        form.querySelector('button[type="submit"]').textContent = 'Permintaan Terkirim';
      });

      // ==========================================
      // 4. LOGIKA MODAL LOGIN MELAYANG
      // ==========================================
      
      // Ambil semua tombol yang membuka modal login
      var loginLinks = document.querySelectorAll('a[href="#loginModal"]');
      var loginModal = document.getElementById('loginModal');
      var closeBtn = document.getElementById('closeModalBtn');
      var modalReturnFocus = null;

      function openModal(e) {
        e.preventDefault(); // Mencegah pindah halaman
        modalReturnFocus = document.activeElement;
        loginModal.removeAttribute('inert');
        loginModal.classList.add('show');
        loginModal.setAttribute('aria-hidden', 'false');
        // Otomatis fokus ke kolom input
        setTimeout(function() { document.getElementById('modalNISN').focus(); }, 100);
      }

      function closeModal() {
        loginModal.classList.remove('show');
        loginModal.setAttribute('aria-hidden', 'true');
        loginModal.setAttribute('inert', '');
        var target = modalReturnFocus;
        if (!target || !target.isConnected || !target.offsetParent) {
          target = document.querySelector('main a[href="#loginModal"]');
        }
        if (target) target.focus();
      }

      // Pasang trigger open modal ke semua link login
      loginLinks.forEach(function(link) {
        link.addEventListener('click', openModal);
      });

      // Pasang tombol close
      closeBtn.addEventListener('click', closeModal);

      // Tutup jika klik area gelap (background) di luar kotak modal
      loginModal.addEventListener('click', function(e) {
        if (e.target === loginModal) {
          closeModal();
        }
      });

      // Tutup pakai tombol ESC di keyboard
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && loginModal.classList.contains('show')) {
          closeModal();
        }
      });

      // Logika Toggle (Show/Hide) Password di dalam Modal
      var modalTogglePw = document.getElementById('modalTogglePw');
      var modalPassword = document.getElementById('modalPassword');
      var modalEyeIcon = document.getElementById('modalEyeIcon');

      modalTogglePw.addEventListener('click', function () {
        var isPassword = modalPassword.getAttribute('type') === 'password';
        modalPassword.setAttribute('type', isPassword ? 'text' : 'password');
        
        // Ganti ikon mata 
        if (isPassword) {
          modalEyeIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />';
        } else {
          modalEyeIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />';
        }
      });

      if (window.location.hash === '#loginModal') {
        loginModal.removeAttribute('inert');
        loginModal.classList.add('show');
        loginModal.setAttribute('aria-hidden', 'false');
        setTimeout(function () { document.getElementById('modalNISN').focus(); }, 100);
      }
    })();
  </script>
  <?php if ($login_open): ?>
  <script>
    document.getElementById('loginModal').removeAttribute('inert');
    document.getElementById('loginModal').classList.add('show');
    document.getElementById('loginModal').setAttribute('aria-hidden', 'false');
  </script>
  <?php endif; ?>

  <?php if (!empty($_SESSION['_flash'])): ?>
  <?php $notif = array_values($_SESSION['_flash'])[0]; ?>
  <div id="notifPublik" role="alert"
       style="display:none;position:fixed;right:20px;bottom:20px;z-index:9999;max-width:360px;padding:14px 18px;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,.18);font:600 14px/1.5 Inter,Arial,sans-serif;color:#fff;background:<?= $notif['type'] === 'error' ? '#b91c1c' : '#0f766e' ?>;">
    <?= htmlspecialchars($notif['msg'], ENT_QUOTES, 'UTF-8') ?>
  </div>
  <script>
    (function () {
      var box = document.getElementById('notifPublik');
      if (!box) return;
      box.style.display = 'block';
      setTimeout(function () { box.style.display = 'none'; }, 6000);
    })();
  </script>
  <?php unset($_SESSION['_flash']); ?>
  <?php endif; ?>
</body>
</html>