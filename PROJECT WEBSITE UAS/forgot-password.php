<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
date_default_timezone_set("Asia/Jakarta");

require_once 'config.php';
$db = new Database();

$pesan = "";
$usernameInput = "";

if (isset($_POST['reset_password'])) {
    $usernameInput = trim($_POST['username'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($usernameInput === '' || $newPassword === '' || $confirmPassword === '') {
        $pesan = "<div class='alert alert-danger py-2 small mb-3'>Username, password baru, dan konfirmasi password wajib diisi.</div>";
    } elseif ($newPassword !== $confirmPassword) {
        $pesan = "<div class='alert alert-danger py-2 small mb-3'>Konfirmasi password tidak cocok dengan password baru.</div>";
    } else {
        $userData = $db->fetchOne("SELECT id, `user` FROM `users` WHERE `user` = ? LIMIT 1", [$usernameInput]);

        if (!$userData) {
            $pesan = "<div class='alert alert-warning py-2 small mb-3'>Username tidak ditemukan.</div>";
        } else {
            // Mengikuti pola penyimpanan password pada login.php dan register.php
            $update = $db->save(
                "users",
                ['password' => $newPassword],
                ['user' => $userData['user']]
            );

            if ($update > 0) {
                $pesan = "<div class='alert alert-success py-2 small mb-3'>Password berhasil diperbarui! Silakan <a href='index.php' class='alert-link fw-semibold'>login kembali</a>.</div>";
                $usernameInput = "";
            } else {
                $pesan = "<div class='alert alert-danger py-2 small mb-3'>Gagal memperbarui password. Silakan coba lagi.</div>";
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
  <meta name="color-scheme" content="light dark" />
  <title>Lupa Password | Wisata Arung Jeram</title>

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

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.0/index.css"
    crossorigin="anonymous" media="print" onload="this.media = 'all'" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
    crossorigin="anonymous" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
    crossorigin="anonymous" />
  <link rel="stylesheet" href="./asset/css/adminlte.css" />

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

    .login-box {
      width: 100%;
      max-width: 380px;
      margin: auto;
    }

    .login-logo {
      text-align: center;
      font-size: 2rem;
      line-height: 1.2;
      margin-bottom: 14px;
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

    .btn-reset {
      width: 100%;
      height: 38px;
      padding: 0 18px;
      font-size: 0.92rem;
      font-weight: 600;
      border: none;
      border-radius: 6px;
      background-color: #0d6efd;
      color: #fff;
      cursor: pointer;
    }

    .btn-reset:hover {
      background-color: #0b5ed7;
    }

    .login-links {
      font-size: 0.88rem;
      line-height: 1.6;
      margin-top: 14px;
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
<body class="login-page bg-body-secondary">
  <main class="login-box">
    <h1 class="login-logo">
      <a href="index.php"><b>WISATA</b> Arung Jeram</a>
    </h1>

    <div class="card">
      <div class="card-body login-card-body">
        <p class="login-box-msg">Lupa password? Masukkan username dan password baru Anda.</p>

        <?php echo $pesan; ?>

        <form action="forgot-password.php" method="post">
          <label class="visually-hidden" for="forgotUsername">Username</label>
          <div class="input-group">
            <input
              id="forgotUsername"
              name="username"
              type="text"
              class="form-control"
              placeholder="Username"
              value="<?php echo htmlspecialchars($usernameInput, ENT_QUOTES, 'UTF-8'); ?>"
              required
            />
            <div class="input-group-text">
              <span class="bi bi-person"></span>
            </div>
          </div>

          <label class="visually-hidden" for="newPassword">Password Baru</label>
          <div class="input-group">
            <input
              id="newPassword"
              name="new_password"
              type="password"
              class="form-control"
              placeholder="Password Baru"
              required
            />
            <div class="input-group-text">
              <span class="bi bi-lock-fill"></span>
            </div>
          </div>

          <label class="visually-hidden" for="confirmPassword">Konfirmasi Password Baru</label>
          <div class="input-group">
            <input
              id="confirmPassword"
              name="confirm_password"
              type="password"
              class="form-control"
              placeholder="Konfirmasi Password Baru"
              required
            />
            <div class="input-group-text">
              <span class="bi bi-shield-lock-fill"></span>
            </div>
          </div>

          <button type="submit" name="reset_password" value="1" class="btn-reset">
            Simpan Password Baru
          </button>
        </form>

        <div class="login-links">
          <p class="mb-1">
            <a href="index.php">Kembali ke Login</a>
          </p>
          <p class="mb-0">
            <a href="register.php">Register a new membership</a>
          </p>
        </div>
      </div>
    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
    crossorigin="anonymous"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.min.js"
    crossorigin="anonymous"></script>
  <script src="./asset/js/adminlte.js"></script>
</body>
</html>