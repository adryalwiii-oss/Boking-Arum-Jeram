<?php
error_reporting(0);
session_start();
date_default_timezone_set("Asia/Jakarta");

// Format tanggal dan waktu Indonesia
function formatWaktu($waktu) {
    if (empty($waktu) || $waktu == '0000-00-00 00:00:00') {
        return '-';
    }

    $timestamp = strtotime($waktu);

    if ($timestamp === false) {
        return '-';
    }

    return date('d-m-Y H:i:s', $timestamp);
}

// Helper mendeteksi nama kolom kandidat pertama yang ada di tabel
function deteksiKolom(array $availableCols, array $candidates) {
    foreach ($candidates as $candidate) {
        if (in_array($candidate, $availableCols, true)) {
            return $candidate;
        }
    }
    return null;
}

// Helper memastikan kolom ada di database; jika belum ada, tambahkan dengan ALTER TABLE
function pastikanKolomAda(Database $db, string $table, array &$availableCols, string $colName, string $definition) {
    if (in_array($colName, $availableCols, true)) {
        return $colName;
    }

    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $colName);

    if ($safeTable !== '' && $safeCol !== '') {
        $db->queryAll("ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeCol}` {$definition}");
        $colsInfo = $db->queryAll("SHOW COLUMNS FROM `{$safeTable}`");
        $availableCols = [];
        foreach ($colsInfo as $c) {
            if (isset($c['Field'])) {
                $availableCols[] = $c['Field'];
            }
        }
    }

    return in_array($colName, $availableCols, true) ? $colName : null;
}

if (!isset($_SESSION['admin'])) {
    header("location: ../");
    exit;
}

require_once '../config.php';
$db = new Database();

$pesanAlert = '';
if (!empty($_SESSION['pesan_wisatawan'])) {
    $pesanAlert = (string) $_SESSION['pesan_wisatawan'];
    unset($_SESSION['pesan_wisatawan']);
}

$reservasiMenunggu = 0;
try {
    $rowWait = $db->fetchOne("SELECT COUNT(*) AS total FROM reservasi WHERE status = 'menunggu'");
    $reservasiMenunggu = (int)($rowWait['total'] ?? 0);
} catch (Throwable $e) {
    $reservasiMenunggu = 0;
}

// Ambil daftar kolom aktual dari tabel pendaftaran_wisata
$columnsInfo = $db->queryAll("SHOW COLUMNS FROM pendaftaran_wisata");
$availableCols = [];
foreach ($columnsInfo as $col) {
    if (isset($col['Field'])) {
        $availableCols[] = $col['Field'];
    }
}

// Ambil daftar kolom aktual dari tabel users
$usersColumnsInfo = $db->queryAll("SHOW COLUMNS FROM users");
$availableUsersCols = [];
foreach ($usersColumnsInfo as $uCol) {
    if (isset($uCol['Field'])) {
        $availableUsersCols[] = $uCol['Field'];
    }
}

// Pastikan kolom email, no_telepon, dan jenis_kelamin tersedia di database pada tabel users
$usersEmailCol = deteksiKolom($availableUsersCols, ['email', 'e_mail']);
if ($usersEmailCol === null && !empty($availableUsersCols)) {
    $usersEmailCol = pastikanKolomAda($db, 'users', $availableUsersCols, 'email', 'VARCHAR(150) NULL DEFAULT NULL');
}

$usersPhoneCol = deteksiKolom($availableUsersCols, ['no_telepon', 'no_hp', 'telepon', 'no_telp', 'nomor_telepon', 'hp', 'phone']);
if ($usersPhoneCol === null && !empty($availableUsersCols)) {
    $usersPhoneCol = pastikanKolomAda($db, 'users', $availableUsersCols, 'no_telepon', 'VARCHAR(30) NULL DEFAULT NULL');
}

$usersGenderCol = deteksiKolom($availableUsersCols, ['jenis_kelamin', 'jk', 'gender']);
if ($usersGenderCol === null && !empty($availableUsersCols)) {
    $usersGenderCol = pastikanKolomAda($db, 'users', $availableUsersCols, 'jenis_kelamin', 'VARCHAR(20) NULL DEFAULT NULL');
}

// Primary Key & kolom tabel users
$usersPkCol = in_array('id', $availableUsersCols, true)
    ? 'id'
    : ($availableUsersCols[0] ?? 'id');

$usersNameCol = deteksiKolom($availableUsersCols, ['user', 'username', 'nama', 'nama_wisatawan']) ?? 'user';
$usersMsgCol = deteksiKolom($availableUsersCols, ['pemberitahuan', 'pesan', 'keterangan', 'catatan', 'info']);
$usersTimeCol = deteksiKolom($availableUsersCols, ['created_at', 'tanggal', 'waktu', 'tgl_daftar']);

// Pastikan kolom email, no_telepon, dan jenis_kelamin tersedia di database pada tabel pendaftaran_wisata
$emailCol = deteksiKolom($availableCols, ['email', 'e_mail']);
if ($emailCol === null && !empty($availableCols)) {
    $emailCol = pastikanKolomAda($db, 'pendaftaran_wisata', $availableCols, 'email', 'VARCHAR(150) NULL DEFAULT NULL');
}

$phoneCol = deteksiKolom($availableCols, ['no_telepon', 'no_hp', 'telepon', 'no_telp', 'nomor_telepon', 'hp', 'phone']);
if ($phoneCol === null && !empty($availableCols)) {
    $phoneCol = pastikanKolomAda($db, 'pendaftaran_wisata', $availableCols, 'no_telepon', 'VARCHAR(30) NULL DEFAULT NULL');
}

$genderCol = deteksiKolom($availableCols, ['jenis_kelamin', 'jk', 'gender']);
if ($genderCol === null && !empty($availableCols)) {
    $genderCol = pastikanKolomAda($db, 'pendaftaran_wisata', $availableCols, 'jenis_kelamin', 'VARCHAR(20) NULL DEFAULT NULL');
}

// Primary Key & kolom tabel pendaftaran_wisata
$pkCol = in_array('id', $availableCols, true)
    ? 'id'
    : ($availableCols[0] ?? 'id');

$userCol = deteksiKolom($availableCols, ['username', 'user', 'nama', 'nama_wisatawan']);
$msgCol = deteksiKolom($availableCols, ['pemberitahuan', 'pesan', 'keterangan', 'catatan', 'info']);
$timeCol = deteksiKolom($availableCols, ['created_at', 'tanggal', 'waktu', 'tgl_daftar']);


// ==========================================
// HAPUS DATA WISATAWAN
// ==========================================

if (isset($_GET['hapus'])) {

    $idHapus = (int) $_GET['hapus'];
    $sumberHapus = (isset($_GET['sumber']) && $_GET['sumber'] === 'users')
        ? 'users'
        : 'pendaftaran_wisata';

    if ($sumberHapus === 'users' && in_array($usersPkCol, $availableUsersCols, true)) {
        $deleted = $db->del(
            "users",
            [$usersPkCol => $idHapus]
        );
    } elseif ($sumberHapus === 'pendaftaran_wisata' && in_array($pkCol, $availableCols, true)) {
        $deleted = $db->del(
            "pendaftaran_wisata",
            [$pkCol => $idHapus]
        );
    } else {
        $deleted = 0;
    }

    if ($deleted > 0) {
        $pesanAlert = "
        <div class='alert alert-success'>
            Data wisatawan berhasil dihapus dari database.
        </div>";
    } else {
        $pesanAlert = "
        <div class='alert alert-warning'>
            Data tidak ditemukan atau gagal dihapus.
        </div>";
    }
}


// ==========================================
// AMBIL DATA WISATAWAN
// ==========================================

$orderBy = in_array($pkCol, $availableCols, true)
    ? " ORDER BY {$pkCol} DESC"
    : "";

$rawRows = !empty($availableCols)
    ? $db->queryAll("SELECT * FROM pendaftaran_wisata{$orderBy}")
    : [];

$rows = [];


// ==========================================
// DATA DARI TABEL PENDAFTARAN_WISATA
// ==========================================

if (!empty($rawRows)) {

    foreach ($rawRows as $r) {

        $rows[] = [
            'id' => $r[$pkCol] ?? 0,
            'username' => $userCol ? ($r[$userCol] ?? '-') : '-',
            'email' => ($emailCol && !empty($r[$emailCol])) ? $r[$emailCol] : '-',
            'no_telepon' => ($phoneCol && !empty($r[$phoneCol])) ? $r[$phoneCol] : '-',
            'jenis_kelamin' => ($genderCol && !empty($r[$genderCol])) ? $r[$genderCol] : '-',
            'pemberitahuan' => $msgCol ? ($r[$msgCol] ?? json_encode($r)) : json_encode($r),
            'waktu' => $timeCol ? formatWaktu($r[$timeCol] ?? '') : '-',
            'sumber' => 'pendaftaran_wisata',
        ];
    }

} else {

    // ==========================================
    // FALLBACK DARI TABEL USERS
    // ==========================================

    $usersOrderBy = in_array($usersPkCol, $availableUsersCols, true)
        ? " ORDER BY {$usersPkCol} DESC"
        : "";

    $wisataUsers = $db->queryAll(
        "SELECT * FROM users WHERE role = ?{$usersOrderBy}",
        ['wisata']
    );

    foreach ($wisataUsers as $u) {

        $namaUser = $u[$usersNameCol] ?? '-';
        $pesanUser = ($usersMsgCol && isset($u[$usersMsgCol]))
            ? $u[$usersMsgCol]
            : ("Akun wisatawan terdaftar: " . $namaUser);
        $waktuUser = ($usersTimeCol && isset($u[$usersTimeCol]))
            ? formatWaktu($u[$usersTimeCol])
            : '-';

        $rows[] = [
            'id' => $u[$usersPkCol] ?? 0,
            'username' => $namaUser,
            'email' => ($usersEmailCol && !empty($u[$usersEmailCol])) ? $u[$usersEmailCol] : '-',
            'no_telepon' => ($usersPhoneCol && !empty($u[$usersPhoneCol])) ? $u[$usersPhoneCol] : '-',
            'jenis_kelamin' => ($usersGenderCol && !empty($u[$usersGenderCol])) ? $u[$usersGenderCol] : '-',
            'pemberitahuan' => $pesanUser,
            'waktu' => $waktuUser,
            'sumber' => 'users',
        ];
    }
}
?>

<!doctype html>
<html lang="id">

<head>

    <meta charset="utf-8" />

    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <title>Admin Wisata | Data Wisatawan</title>

    <!-- Sinkronkan tema Light / Dark / Auto dengan halaman HOME -->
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
        const mode = (stored === 'light' || stored === 'dark' || stored === 'auto') ? stored : 'auto';
        const resolved = (mode === 'dark' || mode === 'light')
          ? mode
          : (globalThis.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        root.setAttribute('data-bs-theme', resolved);
        root.style.colorScheme = resolved;
      })();
    </script>

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
        crossorigin="anonymous"
    />

    <link rel="stylesheet" href="../assets/css/adminlte.css" />

    <style>
        /* Transisi geser halus saat sidebar dibuka / ditutup */
        .app-sidebar,
        .app-main,
        .app-header,
        .app-footer {
            transition: margin-left 0.25s ease, width 0.25s ease, transform 0.25s ease;
        }

        body.sidebar-collapsed .app-sidebar {
            margin-left: -250px;
            transform: translateX(-100%);
        }

        body.sidebar-collapsed .app-main,
        body.sidebar-collapsed .app-header,
        body.sidebar-collapsed .app-footer {
            margin-left: 0 !important;
        }

        /* Tombol EDIT berwarna hijau */
        .btn-edit-wisatawan {
            background-color: #198754 !important;
            border: 1px solid #198754 !important;
            color: #ffffff !important;
        }

        .btn-edit-wisatawan:hover {
            background-color: #146c43 !important;
            border-color: #146c43 !important;
            color: #ffffff !important;
        }

        /* Tombol HAPUS berwarna merah */
        .btn-hapus-wisatawan {
            background-color: #dc3545 !important;
            border: 1px solid #dc3545 !important;
            color: #ffffff !important;
        }

        .btn-hapus-wisatawan:hover {
            background-color: #bb2d3b !important;
            border-color: #bb2d3b !important;
            color: #ffffff !important;
        }
    </style>

</head>


<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">


    <!-- NAVBAR -->

    <nav class="app-header navbar navbar-expand bg-body">

        <div class="container-fluid">

            <ul class="navbar-nav">

                <li class="nav-item">

                    <button
                        type="button"
                        id="sidebar-toggle-btn"
                        class="nav-link btn btn-link border-0"
                        aria-label="Toggle sidebar"
                    >
                        <i class="bi bi-list fs-5"></i>
                    </button>

                </li>

            </ul>

            <ul class="navbar-nav ms-auto">
                <!--begin::Fullscreen Toggle-->
                <li class="nav-item">
                    <button
                        type="button"
                        id="btn-fullscreen-toggle"
                        class="nav-link btn btn-link border-0"
                        aria-label="Layar penuh"
                        title="Layar penuh"
                    >
                        <i id="fullscreen-icon" class="bi bi-arrows-fullscreen"></i>
                    </button>
                </li>
                <!--end::Fullscreen Toggle-->

                <li class="nav-item dropdown">
                    <a
                        class="nav-link"
                        href="#"
                        id="bd-theme"
                        aria-label="Toggle color scheme"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <i class="bi bi-sun-fill" data-lte-theme-icon="light"></i>
                        <i class="bi bi-moon-fill d-none" data-lte-theme-icon="dark"></i>
                        <i class="bi bi-circle-half d-none" data-lte-theme-icon="auto"></i>
                    </a>
                    <ul
                        class="dropdown-menu dropdown-menu-end"
                        aria-labelledby="bd-theme"
                        style="--bs-dropdown-min-width: 8rem"
                    >
                        <li>
                            <button
                                type="button"
                                class="dropdown-item d-flex align-items-center"
                                data-bs-theme-value="light"
                                aria-pressed="false"
                            >
                                <i class="bi bi-sun-fill me-2"></i>
                                Light
                                <i class="bi bi-check-lg ms-auto d-none"></i>
                            </button>
                        </li>
                        <li>
                            <button
                                type="button"
                                class="dropdown-item d-flex align-items-center"
                                data-bs-theme-value="dark"
                                aria-pressed="false"
                            >
                                <i class="bi bi-moon-fill me-2"></i>
                                Dark
                                <i class="bi bi-check-lg ms-auto d-none"></i>
                            </button>
                        </li>
                        <li>
                            <button
                                type="button"
                                class="dropdown-item d-flex align-items-center active"
                                data-bs-theme-value="auto"
                                aria-pressed="true"
                            >
                                <i class="bi bi-circle-half me-2"></i>
                                Auto
                                <i class="bi bi-check-lg ms-auto d-none"></i>
                            </button>
                        </li>
                    </ul>
                </li>
            </ul>

        </div>

    </nav>



    <!-- SIDEBAR -->

    <aside
        class="app-sidebar bg-body-secondary shadow"
        data-bs-theme="dark"
    >

        <div class="sidebar-brand">

            <a href="index.php" class="brand-link">

                <i class="bi bi-water brand-image opacity-75 fs-4 me-2"></i>

                <span class="brand-text fw-semibold">
                    Admin Wisata
                </span>

            </a>

        </div>


        <div class="sidebar-wrapper">

            <nav class="mt-2">

                <ul
                    class="nav sidebar-menu flex-column"
                    data-lte-toggle="treeview"
                    data-accordion="false"
                    id="navigation"
                >

                    <li class="nav-item">

                        <a href="index.php" class="nav-link">

                            <i class="nav-icon bi bi-house-door"></i>

                            <p>HOME</p>

                        </a>

                    </li>


                    <li class="nav-item">

                        <a href="data_wisatawan.php" class="nav-link active">

                            <i class="nav-icon bi bi-people"></i>

                            <p>Data Wisatawan</p>

                        </a>

                    </li>


                    <li class="nav-item">

                        <a href="data_reservasi.php" class="nav-link">

                            <i class="nav-icon bi bi-journal-check"></i>

                            <p>
                                Data Reservasi
                                <?php if ($reservasiMenunggu > 0) : ?>
                                    <span class="badge text-bg-danger float-end"><?php echo $reservasiMenunggu; ?></span>
                                <?php endif; ?>
                            </p>

                        </a>

                    </li>


                    <li class="nav-item">

                        <a href="pengumuman.php" class="nav-link">

                            <i class="nav-icon bi bi-megaphone"></i>

                            <p>Pengumuman</p>

                        </a>

                    </li>


                    <li class="nav-item mt-2">

                        <a href="../logout.php" class="nav-link text-danger">

                            <i class="nav-icon bi bi-box-arrow-right"></i>

                            <p>Log Out</p>

                        </a>

                    </li>

                </ul>

            </nav>

        </div>

    </aside>



    <!-- MAIN CONTENT -->

    <main class="app-main">


        <!-- HEADER HALAMAN -->

        <div class="app-content-header">

            <div class="container-fluid">

                <div class="row">

                    <div class="col-sm-6">

                        <h1 class="mb-0 fs-3">
                            Data Wisatawan
                        </h1>

                    </div>

                </div>

            </div>

        </div>



        <!-- ISI HALAMAN -->

        <div class="app-content">

            <div class="container-fluid">


                <!-- PESAN ALERT -->

                <?php echo $pesanAlert; ?>


                <!-- TABEL DATA WISATAWAN -->

                <div class="card">

                    <div class="card-header bg-black text-white">

                        <h3 class="card-title">
                            Daftar Pemberitahuan &amp; Data Wisatawan
                        </h3>

                    </div>


                    <div class="card-body table-responsive">

                        <table class="table table-bordered table-striped align-middle">

                            <thead>

                                <tr>

                                    <th style="width: 55px;">
                                        No
                                    </th>

                                    <th style="width: 130px;">
                                        Username
                                    </th>

                                    <th style="width: 200px;">
                                        Email
                                    </th>

                                    <th style="width: 145px;">
                                        No. Telp
                                    </th>

                                    <th style="width: 130px;">
                                        Jenis Kelamin
                                    </th>

                                    <th>
                                        Pemberitahuan
                                    </th>

                                    <th style="width: 185px;">
                                        Tanggal &amp; Waktu
                                    </th>

                                    <th style="width: 155px;">
                                        Aksi
                                    </th>

                                </tr>

                            </thead>


                            <tbody>

                                <?php if (count($rows) > 0) { ?>

                                    <?php
                                    $no = 1;

                                    foreach ($rows as $row) {
                                        $idRow = (int) $row['id'];
                                        $sumberRow = urlencode((string) $row['sumber']);
                                    ?>

                                        <tr>

                                            <td>
                                                <?php echo $no++; ?>
                                            </td>


                                            <td>
                                                <?php
                                                echo htmlspecialchars(
                                                    (string) $row['username'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );
                                                ?>
                                            </td>


                                            <td>
                                                <?php
                                                echo htmlspecialchars(
                                                    (string) $row['email'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );
                                                ?>
                                            </td>


                                            <td>
                                                <?php
                                                echo htmlspecialchars(
                                                    (string) $row['no_telepon'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );
                                                ?>
                                            </td>


                                            <td>
                                                <?php
                                                echo htmlspecialchars(
                                                    (string) $row['jenis_kelamin'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );
                                                ?>
                                            </td>


                                            <td>
                                                <?php
                                                echo htmlspecialchars(
                                                    (string) $row['pemberitahuan'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );
                                                ?>
                                            </td>


                                            <!-- TANGGAL DAN WAKTU -->

                                            <td>
                                                <i class="bi bi-calendar-event text-primary me-1"></i>

                                                <?php
                                                echo htmlspecialchars(
                                                    (string) $row['waktu'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );
                                                ?>
                                            </td>


                                            <!-- AKSI -->

                                            <td>

                                                <div class="d-flex flex-wrap gap-1">

                                                    <a
                                                        href="edit_wisatawan.php?id=<?php echo $idRow; ?>&amp;sumber=<?php echo $sumberRow; ?>"
                                                        class="btn btn-sm btn-edit-wisatawan"
                                                    >

                                                        <i class="bi bi-pencil-square"></i>
                                                        Edit

                                                    </a>


                                                    <a
                                                        href="data_wisatawan.php?hapus=<?php echo $idRow; ?>&amp;sumber=<?php echo $sumberRow; ?>"
                                                        class="btn btn-sm btn-hapus-wisatawan"
                                                        onclick="return confirm('Yakin ingin menghapus data ini?');"
                                                    >

                                                        <i class="bi bi-trash"></i>
                                                        Hapus

                                                    </a>

                                                </div>

                                            </td>

                                        </tr>


                                    <?php } ?>


                                <?php } else { ?>

                                    <tr>

                                        <td colspan="8" class="text-center text-muted">

                                            <i class="bi bi-inbox fs-3 d-block mb-2"></i>

                                            Belum ada data wisatawan.

                                        </td>

                                    </tr>

                                <?php } ?>

                            </tbody>

                        </table>

                    </div>

                </div>


            </div>

        </div>

    </main>

</div>



<!-- JAVASCRIPT -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
    crossorigin="anonymous"
></script>

<script src="./js/adminlte.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    const sidebarToggleBtn = document.getElementById('sidebar-toggle-btn');
    if (sidebarToggleBtn) {
      sidebarToggleBtn.addEventListener('click', function (e) {
        e.preventDefault();
        document.body.classList.toggle('sidebar-collapsed');
      });
    }

    // Tombol Fullscreen
    const fullscreenBtn = document.getElementById('btn-fullscreen-toggle');
    const fullscreenIcon = document.getElementById('fullscreen-icon');
    if (fullscreenBtn) {
      const syncFullscreenIcon = () => {
        const isFull = Boolean(document.fullscreenElement);
        fullscreenBtn.setAttribute('aria-pressed', isFull ? 'true' : 'false');
        if (fullscreenIcon) {
          fullscreenIcon.classList.toggle('bi-arrows-fullscreen', !isFull);
          fullscreenIcon.classList.toggle('bi-fullscreen-exit', isFull);
        }
      };

      fullscreenBtn.addEventListener('click', function () {
        if (!document.fullscreenElement) {
          document.documentElement.requestFullscreen?.().catch(() => {});
        } else {
          document.exitFullscreen?.().catch(() => {});
        }
      });

      document.addEventListener('fullscreenchange', syncFullscreenIcon);
      syncFullscreenIcon();
    }

    const THEME_STORAGE_KEY = 'lte-theme';
    const rootEl = document.documentElement;
    const themeButtons = document.querySelectorAll('[data-bs-theme-value]');
    const themeIcons = {
      light: document.querySelector('[data-lte-theme-icon="light"]'),
      dark: document.querySelector('[data-lte-theme-icon="dark"]'),
      auto: document.querySelector('[data-lte-theme-icon="auto"]'),
    };

    const resolveTheme = (mode) => {
      if (mode === 'dark' || mode === 'light') {
        return mode;
      }
      return globalThis.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    };

    const applyThemeMode = (mode, saveToStorage = true) => {
      const validMode = (mode === 'light' || mode === 'dark' || mode === 'auto') ? mode : 'auto';
      const effectiveTheme = resolveTheme(validMode);

      rootEl.setAttribute('data-bs-theme', effectiveTheme);
      rootEl.style.colorScheme = effectiveTheme;

      if (saveToStorage) {
        try {
          localStorage.setItem(THEME_STORAGE_KEY, validMode);
        } catch {}
      }

      Object.entries(themeIcons).forEach(([key, iconEl]) => {
        if (!iconEl) return;
        iconEl.classList.toggle('d-none', key !== validMode);
      });

      themeButtons.forEach((btn) => {
        const isSelected = btn.getAttribute('data-bs-theme-value') === validMode;
        btn.classList.toggle('active', isSelected);
        btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        const checkIcon = btn.querySelector('.bi-check-lg');
        if (checkIcon) {
          checkIcon.classList.toggle('d-none', !isSelected);
        }
      });
    };

    const readSavedMode = () => {
      try {
        const val = localStorage.getItem(THEME_STORAGE_KEY);
        if (val === 'light' || val === 'dark' || val === 'auto') {
          return val;
        }
      } catch {}
      return 'auto';
    };

    applyThemeMode(readSavedMode(), false);

    themeButtons.forEach((btn) => {
      btn.addEventListener('click', function () {
        applyThemeMode(this.getAttribute('data-bs-theme-value'), true);
      });
    });

    globalThis.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
      if (readSavedMode() === 'auto') {
        applyThemeMode('auto', false);
      }
    });

    window.addEventListener('storage', (e) => {
      if (e.key === THEME_STORAGE_KEY) {
        applyThemeMode(readSavedMode(), false);
      }
    });
  });
</script>

</body>
</html>