<?php
session_start();

require_once("config.php");
$db = new Database();

if (isset($_POST['clogin'])) {
    $tuser = $_POST['tuser'];
    $tpass = $_POST['tpass']; // Ambil password mentah dari form

    // Ambil data user berdasarkan username dan password langsung (plaintext)
    $d = $db->get("users", ['user' => $tuser, 'password' => $tpass]);

    if ($d) {
        // Simpan data login ke session
        $_SESSION['username'] = $d['user'];
        $_SESSION['role'] = $d['role'];

        if ($d['role'] == "admin") {
            $_SESSION['admin'] = true;
            header("location: ./admin/index.php");
            exit;
        } elseif ($d['role'] == "wisata") {
            $_SESSION['wisata'] = true;
            // Simpan pemberitahuan ke tabel pendaftaran_wisata
            $pesan = "User '" . $d['user'] . "' berhasil login sebagai wisata pada " . date("d-m-Y H:i:s");
            $conn = $db->conn ?? $db->db ?? $db->koneksi ?? null;
            if ($conn) {
                $stmt = $conn->prepare("INSERT INTO pendaftaran_wisata (username, pemberitahuan) VALUES (?, ?)");
                if ($stmt) {
                    $stmt->bind_param("ss", $d['user'], $pesan);
                    $stmt->execute();
                    $stmt->close();
                }
            }
            header("location: ./wisata/index.php");
            exit;
        }
    } else {
        echo "<script>alert('Username atau Password Salah!');</script>";
    }
}
?>

<!doctype html>
<html lang="id">
<!--begin::Head-->

<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Login WISATA Arug Jeram</title>

  <!--begin::Theme Init-->
  <script>
    (() => {
      'use strict';
      const root = document.documentElement;
      if (root.getAttribute('data-lte-color-mode') === 'off') {
        return;
      }
      const STORAGE_KEY = 'lte-theme';
      let stored = null;
      try {
        stored = localStorage.getItem(STORAGE_KEY);
      } catch {}
      const authored = root.getAttribute('data-bs-theme');
      let resolved = 'light';
      if (stored === 'dark' || stored === 'light') {
        resolved = stored;
      } else if (authored === 'dark' || authored === 'light') {
        resolved = authored;
      } else if (globalThis.matchMedia('(prefers-color-scheme: dark)').matches) {
        resolved = 'dark';
      }
      root.setAttribute('data-bs-theme', resolved);
      root.style.colorScheme = resolved;
      if (resolved !== authored) {
        root.setAttribute('data-lte-theme-resolved', '');
      }
    })();
  </script>
  <!--end::Theme Init-->

  <!--begin::Accessibility Meta Tags-->
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
  <meta name="color-scheme" content="light dark" />
  <meta name="theme-color" content="#007bff" media="(prefers-color-scheme: light)" />
  <meta name="theme-color" content="#1a1a1a" media="(prefers-color-scheme: dark)" />
  <!--end::Accessibility Meta Tags-->

  <!--begin::Primary Meta Tags-->
  <meta name="title" content="AdminLTE 4 | Login Page" />
  <meta name="author" content="ColorlibHQ" />
  <meta name="description"
    content="AdminLTE is a free Bootstrap 5 admin dashboard template with almost 50 example pages, built with vanilla JS and designed with accessibility in mind." />
  <!--end::Primary Meta Tags-->

  <!--begin::Fonts-->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.0/index.css"
    crossorigin="anonymous" media="print" onload="this.media = 'all'" />
  <!--end::Fonts-->

  <!--begin::Third Party Plugin(OverlayScrollbars)-->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.16.0/styles/overlayscrollbars.min.css"
    crossorigin="anonymous" />
  <!--end::Third Party Plugin(OverlayScrollbars)-->

  <!--begin::Third Party Plugin(Bootstrap Icons)-->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
    crossorigin="anonymous" />
  <!--end::Third Party Plugin(Bootstrap Icons)-->

  <!--begin::Required Plugin(AdminLTE)-->
  <link rel="stylesheet" href="./asset/css/adminlte.css" />
  <!--end::Required Plugin(AdminLTE)-->

  <!-- Custom CSS untuk Background Foto Arum Jeram, Ukuran Kotak Login & Transparansi -->
  <style>
    * {
      box-sizing: border-box;
    }

    body.login-page {
      min-height: 100vh;
      margin: 0;
      padding: 20px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: url('arum-jeram.jpg') no-repeat center center fixed !important;
      background-size: cover !important;
      font-family: 'Source Sans 3', system-ui, -apple-system, sans-serif;
    }

    /* Ukuran kotak login standar & rapi */
    .login-box {
      width: 100%;
      max-width: 380px;
      margin: auto;
    }

   .login-logo,
    .login-logo a,
    .login-logo b {
      color: #ffffff !important;
      text-decoration: none;
      text-shadow: 2px 2px 6px rgba(0, 0, 0, 0.85);
      text-align: center;
      margin-top: 0;
      margin-bottom: 18px;
      letter-spacing: 0.5px;
    }

    .login-logo a {
      color: #fff !important;
      text-decoration: none;
      text-shadow: 2px 2px 6px rgba(0, 0, 0, 0.85);
    }

    .login-page .card {
      width: 100%;
      border-radius: 10px;
      overflow: hidden;
      background: rgba(255, 255, 255, 0.35) !important;
      backdrop-filter: blur(3px) !important;
      -webkit-backdrop-filter: blur(3px) !important;
      border: 1px solid rgba(255, 255, 255, 0.45);
      box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.37);
    }

    .login-card-body {
      padding: 20px 24px;
      background: transparent !important;
    }

    .login-box-msg {
      text-align: center;
      margin: 0 0 16px;
      font-size: 0.95rem;
      color: #111;
      font-weight: 500;
    }

    .input-group {
      display: flex;
      align-items: stretch;
      width: 100%;
      margin-bottom: 14px;
    }

    .input-group .form-control {
      flex: 1 1 auto;
      height: 40px;
      padding: 8px 12px;
      font-size: 0.95rem;
      color: #212529;
      border: 1px solid rgba(0, 0, 0, 0.2);
      border-right: none;
      border-radius: 6px 0 0 6px;
      background: rgba(255, 255, 255, 0.88);
      outline: none;
    }

    .input-group-text {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 42px;
      height: 40px;
      padding: 0 10px;
      border: 1px solid rgba(0, 0, 0, 0.2);
      border-left: none;
      border-radius: 0 6px 6px 0;
      background: rgba(255, 255, 255, 0.88);
      color: #495057;
    }

    .form-row-action {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 16px;
    }

    .form-check {
      display: flex;
      align-items: center;
      gap: 6px;
      margin: 0;
    }

    .form-check-input {
      width: 16px;
      height: 16px;
      margin: 0;
      cursor: pointer;
    }

    .form-check-label {
      font-size: 0.9rem;
      color: #111;
      cursor: pointer;
    }

    .btn-signin {
      height: 38px;
      padding: 0 18px;
      font-size: 0.9rem;
      font-weight: 600;
      border: none;
      border-radius: 6px;
      background-color: #0d6efd;
      color: #fff;
      cursor: pointer;
      white-space: nowrap;
    }

    .btn-signin:hover {
      background-color: #0b5ed7;
    }

    .social-auth-links {
      display: flex;
      flex-direction: column;
      gap: 8px;
      margin-bottom: 14px;
      text-align: center;
    }

    .social-auth-links p {
      margin: 2px 0;
      font-size: 0.85rem;
      color: #222;
    }

    .social-auth-links .btn {
      width: 100%;
      height: 38px;
      padding: 8px 12px;
      font-size: 0.9rem;
      border-radius: 6px;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #fff;
    }

    .social-auth-links .btn-primary {
      background-color: #0d6efd;
    }

    .social-auth-links .btn-danger {
      background-color: #dc3545;
    }

    .login-links {
      font-size: 0.88rem;
      line-height: 1.6;
    }

    .login-links p {
      margin: 0;
    }

    .login-links a {
      color: #0d47a1;
      text-decoration: none;
      font-weight: 500;
    }

    .login-links a:hover {
      text-decoration: underline;
    }
  </style>
</head>
<!--end::Head-->
<!--begin::Body-->

<body class="login-page bg-body-secondary">
  <main class="login-box">
    <h1 class="login-logo">
     <b>WISATA</b> Arung Jeram</a>
    </h1>
    <!-- /.login-logo -->
    <div class="card">
      <div class="card-body login-card-body">
        

        <form action="" method="post">
          <div class="input-group">
            <input id="login" name="tuser" type="text" class="form-control" placeholder="Masukan Username" required />
            <div class="input-group-text">
              <span class="bi bi-envelope"></span>
            </div>
          </div>

          
          <div class="input-group">
            <input id="loginPassword" type="password" name="tpass" class="form-control" placeholder="Masukan Password" required />
            <div class="input-group-text">
              <span class="bi bi-lock-fill"></span>
            </div>
          </div>

          <div class="form-row-action">
            <div class="form-check">
            </div>

            <button type="submit" name="clogin" value="1" class="btn-signin">Sign In</button>
          </div>
        </form>

        <div class="social-auth-links">
          <p>- OR -</p>
          
        </div>
        <!-- /.social-auth-links -->

        <div class="login-links">
          <p class="mb-1">
            <a href="forgot-password.php">I forgot my password</a>
          </p>
          <p class="mb-0">
            <a href="register.php">Register a new membership</a>
          </p>
        </div>
      </div>
      <!-- /.login-card-body -->
    </div>
  </main>
  <!-- /.login-box -->

  <!--begin::Third Party Plugin(OverlayScrollbars)-->
  <script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.16.0/browser/overlayscrollbars.browser.es6.min.js"
    crossorigin="anonymous"></script>
  <!--end::Third Party Plugin(OverlayScrollbars)--><!--begin::Required Plugin(popperjs for Bootstrap 5)-->
  <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
    crossorigin="anonymous"></script>
  <!--end::Required Plugin(popperjs for Bootstrap 5)--><!--begin::Required Plugin(Bootstrap 5)-->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.min.js" crossorigin="anonymous"></script>
  <!--end::Required Plugin(Bootstrap 5)--><!--begin::Required Plugin(AdminLTE)-->
  <script src="./asset/js/adminlte.js"></script>
  <!--end::Required Plugin(AdminLTE)-->
  <!--begin::OverlayScrollbars Configure-->
  <script>
    const SELECTOR_SIDEBAR_WRAPPER = '.sidebar-wrapper';
    const Default = {
      scrollbarTheme: 'os-theme-light',
      scrollbarAutoHide: 'leave',
      scrollbarClickScroll: true,
    };
    document.addEventListener('DOMContentLoaded', function () {
      const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);
      const isMobile = window.innerWidth <= 992;

      if (
        sidebarWrapper &&
        globalThis.OverlayScrollbarsGlobal?.OverlayScrollbars !== undefined &&
        !isMobile
      ) {
        OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
          scrollbars: {
            theme: Default.scrollbarTheme,
            autoHide: Default.scrollbarAutoHide,
            clickScroll: Default.scrollbarClickScroll,
          },
        });
      }
    });
  </script>
  <!--end::OverlayScrollbars Configure-->
</body>

</html>