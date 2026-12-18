<?php
error_reporting(0);
session_start();
date_default_timezone_set("Asia/Jakarta");

function deteksiKolom(array $availableCols, array $candidates) {
    foreach ($candidates as $candidate) {
        if (in_array($candidate, $availableCols, true)) {
            return $candidate;
        }
    }
    return null;
}

function pastikanKolomAda(Database $db, string $table, array &$availableCols, string $colName, string $definition) {
    if (in_array($colName, $availableCols, true)) {
        return $colName;
    }

    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $colName);

    if ($safeTable !== '' && $safeCol !== '') {
        try {
            $db->queryAll("ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeCol}` {$definition}");
            $colsInfo = $db->queryAll("SHOW COLUMNS FROM `{$safeTable}`");
            $availableCols = [];
            foreach ($colsInfo as $c) {
                if (isset($c['Field'])) {
                    $availableCols[] = $c['Field'];
                }
            }
        } catch (Throwable $e) {
            // Abaikan jika gagal menambah kolom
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

$reservasiMenunggu = 0;
try {
    $rowWait = $db->fetchOne("SELECT COUNT(*) AS total FROM reservasi WHERE status = 'menunggu'");
    $reservasiMenunggu = (int)($rowWait['total'] ?? 0);
} catch (Throwable $e) {
    $reservasiMenunggu = 0;
}

$columnsInfo = [];
try {
    $columnsInfo = $db->queryAll("SHOW COLUMNS FROM pendaftaran_wisata");
} catch (Throwable $e) {
    $columnsInfo = [];
}
$availableCols = [];
foreach ($columnsInfo as $col) {
    if (isset($col['Field'])) {
        $availableCols[] = $col['Field'];
    }
}

$usersColumnsInfo = [];
try {
    $usersColumnsInfo = $db->queryAll("SHOW COLUMNS FROM users");
} catch (Throwable $e) {
    $usersColumnsInfo = [];
}
$availableUsersCols = [];
foreach ($usersColumnsInfo as $uCol) {
    if (isset($uCol['Field'])) {
        $availableUsersCols[] = $uCol['Field'];
    }
}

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

$usersPkCol = in_array('id', $availableUsersCols, true)
    ? 'id'
    : ($availableUsersCols[0] ?? 'id');

$usersNameCol = deteksiKolom($availableUsersCols, ['user', 'username', 'nama', 'nama_wisatawan']) ?? 'user';
$usersMsgCol = deteksiKolom($availableUsersCols, ['pemberitahuan', 'pesan', 'keterangan', 'catatan', 'info']);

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

$pkCol = in_array('id', $availableCols, true)
    ? 'id'
    : ($availableCols[0] ?? 'id');

$userCol = deteksiKolom($availableCols, ['username', 'user', 'nama', 'nama_wisatawan']);
$msgCol = deteksiKolom($availableCols, ['pemberitahuan', 'pesan', 'keterangan', 'catatan', 'info']);

if (isset($_POST['update_wisatawan'])) {
    $idEdit = (int) $_POST['id'];
    $sumberEdit = (isset($_POST['sumber']) && $_POST['sumber'] === 'users')
        ? 'users'
        : 'pendaftaran_wisata';

    $inputUsername = isset($_POST['username']) ? trim($_POST['username']) : '';
    $inputEmail = isset($_POST['email']) ? trim($_POST['email']) : '';
    $inputTelepon = isset($_POST['no_telepon']) ? trim($_POST['no_telepon']) : '';
    $inputJenisKelamin = isset($_POST['jenis_kelamin']) ? trim($_POST['jenis_kelamin']) : '';
    $inputPesan = isset($_POST['pemberitahuan']) ? trim($_POST['pemberitahuan']) : '';

    $updateFields = [];
    $updated = 0;

    if ($sumberEdit === 'users' && in_array($usersPkCol, $availableUsersCols, true)) {
        if (isset($_POST['username']) && in_array($usersNameCol, $availableUsersCols, true)) {
            $updateFields[$usersNameCol] = $inputUsername;
        }
        if ($usersEmailCol !== null && isset($_POST['email'])) {
            $updateFields[$usersEmailCol] = $inputEmail;
        }
        if ($usersPhoneCol !== null && isset($_POST['no_telepon'])) {
            $updateFields[$usersPhoneCol] = $inputTelepon;
        }
        if ($usersGenderCol !== null && isset($_POST['jenis_kelamin'])) {
            $updateFields[$usersGenderCol] = $inputJenisKelamin;
        }
        if ($usersMsgCol !== null && isset($_POST['pemberitahuan'])) {
            $updateFields[$usersMsgCol] = $inputPesan;
        }

        if (!empty($updateFields)) {
            $updated = $db->save(
                "users",
                $updateFields,
                [$usersPkCol => $idEdit]
            );
        }
    } elseif ($sumberEdit === 'pendaftaran_wisata' && in_array($pkCol, $availableCols, true)) {
        if ($userCol !== null && isset($_POST['username'])) {
            $updateFields[$userCol] = $inputUsername;
        }
        if ($emailCol !== null && isset($_POST['email'])) {
            $updateFields[$emailCol] = $inputEmail;
        }
        if ($phoneCol !== null && isset($_POST['no_telepon'])) {
            $updateFields[$phoneCol] = $inputTelepon;
        }
        if ($genderCol !== null && isset($_POST['jenis_kelamin'])) {
            $updateFields[$genderCol] = $inputJenisKelamin;
        }
        if ($msgCol !== null && isset($_POST['pemberitahuan'])) {
            $updateFields[$msgCol] = $inputPesan;
        }

        if (!empty($updateFields)) {
            $updated = $db->save(
                "pendaftaran_wisata",
                $updateFields,
                [$pkCol => $idEdit]
            );
        }
    }

    if (!empty($updateFields)) {
        if ($updated > 0) {
            $_SESSION['pesan_wisatawan'] = "
            <div class='alert alert-success'>
                Data wisatawan berhasil diperbarui ke database.
            </div>";
        } else {
            $_SESSION['pesan_wisatawan'] = "
            <div class='alert alert-info'>
                Tidak ada perubahan data atau gagal memperbarui.
            </div>";
        }
    }

    header("location: data_wisatawan.php");
    exit;
}

$idFormEdit = (int) ($_GET['id'] ?? 0);
$sumberFormEdit = (isset($_GET['sumber']) && $_GET['sumber'] === 'users')
    ? 'users'
    : 'pendaftaran_wisata';

$dataEdit = null;

if ($idFormEdit > 0) {
    if ($sumberFormEdit === 'users' && in_array($usersPkCol, $availableUsersCols, true)) {
        $rawEdit = $db->fetchOne(
            "SELECT * FROM users WHERE {$usersPkCol} = ? LIMIT 1",
            [$idFormEdit]
        );

        if ($rawEdit) {
            $namaUserEdit = $rawEdit[$usersNameCol] ?? '';
            $pesanUserEdit = ($usersMsgCol && isset($rawEdit[$usersMsgCol]))
                ? $rawEdit[$usersMsgCol]
                : ("Akun wisatawan terdaftar: " . $namaUserEdit);

            $dataEdit = [
                'id' => $rawEdit[$usersPkCol] ?? $idFormEdit,
                'username' => $namaUserEdit,
                'email' => ($usersEmailCol && isset($rawEdit[$usersEmailCol])) ? $rawEdit[$usersEmailCol] : '',
                'no_telepon' => ($usersPhoneCol && isset($rawEdit[$usersPhoneCol])) ? $rawEdit[$usersPhoneCol] : '',
                'jenis_kelamin' => ($usersGenderCol && isset($rawEdit[$usersGenderCol])) ? $rawEdit[$usersGenderCol] : '',
                'pemberitahuan' => $pesanUserEdit,
                'sumber' => 'users',
            ];
        }
    } elseif ($sumberFormEdit === 'pendaftaran_wisata' && in_array($pkCol, $availableCols, true)) {
        $rawEdit = $db->fetchOne(
            "SELECT * FROM pendaftaran_wisata WHERE {$pkCol} = ? LIMIT 1",
            [$idFormEdit]
        );

        if ($rawEdit) {
            $dataEdit = [
                'id' => $rawEdit[$pkCol] ?? $idFormEdit,
                'username' => $userCol ? ($rawEdit[$userCol] ?? '') : '',
                'email' => ($emailCol && isset($rawEdit[$emailCol])) ? $rawEdit[$emailCol] : '',
                'no_telepon' => ($phoneCol && isset($rawEdit[$phoneCol])) ? $rawEdit[$phoneCol] : '',
                'jenis_kelamin' => ($genderCol && isset($rawEdit[$genderCol])) ? $rawEdit[$genderCol] : '',
                'pemberitahuan' => $msgCol ? ($rawEdit[$msgCol] ?? '') : '',
                'sumber' => 'pendaftaran_wisata',
            ];
        }
    }
}

if (!$dataEdit) {
    $_SESSION['pesan_wisatawan'] = "
    <div class='alert alert-warning'>
        Data wisatawan tidak ditemukan.
    </div>";
    header("location: data_wisatawan.php");
    exit;
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Wisata | Edit Data Wisatawan</title>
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

        /* Header kotak berwarna gelap/hitam */
        .card-header-gelap {
            background-color: #212529 !important;
            color: #ffffff !important;
            border-bottom: 1px solid #212529 !important;
        }

        .btn-simpan-hijau {
            background-color: #198754 !important;
            border-color: #198754 !important;
            color: #ffffff !important;
        }

        .btn-simpan-hijau:hover {
            background-color: #146c43 !important;
            border-color: #146c43 !important;
            color: #ffffff !important;
        }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
<div class="app-wrapper">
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

                <!--begin::Color Mode Toggle-->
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
                <!--end::Color Mode Toggle-->
            </ul>
        </div>
    </nav>

    <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
        <div class="sidebar-brand">
            <a href="index.php" class="brand-link">
                <i class="bi bi-water brand-image opacity-75 fs-4 me-2"></i>
                <span class="brand-text fw-semibold">Admin Wisata</span>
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

    <main class="app-main">
        <div class="app-content-header">
            <div class="container-fluid">
                <div class="row align-items-center">
                    <div class="col-sm-6">
                        <h1 class="mb-0 fs-3">Edit Data Wisatawan</h1>
                    </div>
                    <div class="col-sm-6 text-sm-end mt-2 mt-sm-0">
                        <a href="data_wisatawan.php" class="btn btn-sm btn-secondary">
                            <i class="bi bi-arrow-left me-1"></i>
                            Kembali ke Data Wisatawan
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">
                <div class="card">
                    <div class="card-header card-header-gelap">
                        <h3 class="card-title mb-0">Edit Data Wisatawan</h3>
                    </div>

                    <form method="post" action="edit_wisatawan.php?id=<?php echo (int) $dataEdit['id']; ?>&amp;sumber=<?php echo urlencode((string) $dataEdit['sumber']); ?>">
                        <div class="card-body">
                            <input
                                type="hidden"
                                name="id"
                                value="<?php echo (int) $dataEdit['id']; ?>"
                            />
                            <input
                                type="hidden"
                                name="sumber"
                                value="<?php echo htmlspecialchars((string) $dataEdit['sumber'], ENT_QUOTES, 'UTF-8'); ?>"
                            />

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Username / Nama</label>
                                    <input
                                        type="text"
                                        name="username"
                                        class="form-control"
                                        value="<?php echo htmlspecialchars((string) $dataEdit['username'], ENT_QUOTES, 'UTF-8'); ?>"
                                        required
                                    />
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email</label>
                                    <input
                                        type="email"
                                        name="email"
                                        class="form-control"
                                        placeholder="contoh@email.com"
                                        value="<?php echo htmlspecialchars((string) $dataEdit['email'], ENT_QUOTES, 'UTF-8'); ?>"
                                    />
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">No. Telp</label>
                                    <input
                                        type="text"
                                        name="no_telepon"
                                        class="form-control"
                                        placeholder="08xxxxxxxxxx"
                                        value="<?php echo htmlspecialchars((string) $dataEdit['no_telepon'], ENT_QUOTES, 'UTF-8'); ?>"
                                    />
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Jenis Kelamin</label>
                                    <?php $jkVal = (string) $dataEdit['jenis_kelamin']; ?>
                                    <select name="jenis_kelamin" class="form-select">
                                        <option value="" <?php echo $jkVal === '' ? 'selected' : ''; ?>>
                                            -- Pilih Jenis Kelamin --
                                        </option>
                                        <option value="Laki-laki" <?php echo ($jkVal === 'Laki-laki' || $jkVal === 'L') ? 'selected' : ''; ?>>
                                            Laki-laki
                                        </option>
                                        <option value="Perempuan" <?php echo ($jkVal === 'Perempuan' || $jkVal === 'P') ? 'selected' : ''; ?>>
                                            Perempuan
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <?php
                            $tampilkanFieldPesan = ($dataEdit['sumber'] === 'pendaftaran_wisata')
                                || ($usersMsgCol !== null);
                            ?>
                            <?php if ($tampilkanFieldPesan) { ?>
                                <div class="mb-3">
                                    <label class="form-label">Pemberitahuan / Catatan Wisatawan</label>
                                    <textarea
                                        name="pemberitahuan"
                                        class="form-control"
                                        rows="3"
                                        required
                                    ><?php echo htmlspecialchars((string) $dataEdit['pemberitahuan'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                            <?php } ?>
                        </div>

                        <div class="card-footer">
                            <button
                                type="submit"
                                name="update_wisatawan"
                                class="btn btn-simpan-hijau"
                            >
                                Simpan Perubahan
                            </button>
                            <a
                                href="data_wisatawan.php"
                                class="btn btn-secondary"
                            >
                                Batal
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</div>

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

    // Tombol Fullscreen (seperti di index.php)
    const fullscreenBtn = document.getElementById('btn-fullscreen-toggle');
    const fullscreenIcon = document.getElementById('fullscreen-icon');
    if (fullscreenBtn) {
      const syncFullscreenIcon = () => {
        const isFull = Boolean(
          document.fullscreenElement ||
          document.webkitFullscreenElement ||
          document.msFullscreenElement
        );
        fullscreenBtn.setAttribute('aria-pressed', isFull ? 'true' : 'false');
        if (fullscreenIcon) {
          fullscreenIcon.classList.toggle('bi-arrows-fullscreen', !isFull);
          fullscreenIcon.classList.toggle('bi-fullscreen-exit', isFull);
        }
      };

      fullscreenBtn.addEventListener('click', function () {
        if (!document.fullscreenElement && !document.webkitFullscreenElement && !document.msFullscreenElement) {
          const req =
            document.documentElement.requestFullscreen ||
            document.documentElement.webkitRequestFullscreen ||
            document.documentElement.msRequestFullscreen;
          req?.call(document.documentElement).catch?.(() => {});
        } else {
          const exit =
            document.exitFullscreen ||
            document.webkitExitFullscreen ||
            document.msExitFullscreen;
          exit?.call(document).catch?.(() => {});
        }
      });

      document.addEventListener('fullscreenchange', syncFullscreenIcon);
      document.addEventListener('webkitfullscreenchange', syncFullscreenIcon);
      document.addEventListener('MSFullscreenChange', syncFullscreenIcon);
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
