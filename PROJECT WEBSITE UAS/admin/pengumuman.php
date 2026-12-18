<?php
error_reporting(0);
session_start();
date_default_timezone_set("Asia/Jakarta");
if (!isset($_SESSION['admin'])) {
  header("location: ../");
  exit;
}
require_once '../config.php';
$db = new Database();

try {
  $db->queryAll("ALTER TABLE pengumuman_wisata ADD COLUMN penerima_ids TEXT NULL AFTER id_wisatawan");
} catch (Throwable $e) {
}

$reservasiMenunggu = 0;
try {
  $rowWait = $db->fetchOne("SELECT COUNT(*) AS total FROM reservasi WHERE status = 'menunggu'");
  $reservasiMenunggu = (int)($rowWait['total'] ?? 0);
} catch (Throwable $e) {
  $reservasiMenunggu = 0;
}

$daftarWisatawan = [];
try {
  $daftarWisatawan = $db->queryAll("SELECT * FROM wisatawan ORDER BY id_wisatawan DESC");
} catch (Throwable $e) {
  $daftarWisatawan = [];
}

$mapNamaWisatawan = [];
foreach ($daftarWisatawan as $wItem) {
  $idWItem = (int)($wItem['id_wisatawan'] ?? 0);
  $namaWItem = trim((string)($wItem['nama_lengkap'] ?? ($wItem['nama'] ?? '')));
  if ($idWItem > 0 && $namaWItem !== '') {
    $mapNamaWisatawan[$idWItem] = $namaWItem;
  }
}

$pesanAlert = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $aksi = $_POST['aksi'] ?? 'kirim';

  if ($aksi === 'hapus_wisatawan') {
    $idWisHapus = (int)($_POST['id_wisatawan'] ?? 0);
    if ($idWisHapus > 0) {
      try {
        $db->del('reservasi', ['id_wisatawan' => $idWisHapus]);
      } catch (Throwable $e) {
      }
      try {
        $db->del('pengumuman_wisata', ['id_wisatawan' => $idWisHapus]);
      } catch (Throwable $e) {
      }
      $okDelW = $db->del('wisatawan', ['id_wisatawan' => $idWisHapus]);
      $_SESSION['flash_pengumuman_admin'] = ($okDelW > 0)
        ? ['type' => 'info', 'text' => 'Data wisatawan berhasil dihapus dari daftar.']
        : ['type' => 'danger', 'text' => 'Gagal menghapus data wisatawan.'];
    }
    header("location: pengumuman.php");
    exit;
  } elseif ($aksi === 'hapus') {
    $idHapus = (int)($_POST['id_pengumuman'] ?? 0);
    if ($idHapus > 0) {
      $okDel = $db->del('pengumuman_wisata', ['id_pengumuman' => $idHapus]);
      $pesanAlert = ($okDel > 0)
        ? ['type' => 'info', 'text' => 'Catatan pengumuman berhasil dihapus.']
        : ['type' => 'danger', 'text' => 'Gagal menghapus catatan pengumuman.'];
    }
  } else {
    $judul       = trim($_POST['judul'] ?? 'Pengumuman Kendala Wisata');
    $catatan     = trim($_POST['catatan_kendala'] ?? '');
    $tujuanArr   = $_POST['id_wisatawan'] ?? [];
    if (!is_array($tujuanArr)) {
      $tujuanArr = [$tujuanArr];
    }
    $tujuanArr = array_values(array_unique(array_filter(array_map('trim', $tujuanArr), fn($v) => $v !== '')));

    $idsTerpilih = [];
    foreach ($tujuanArr as $rawId) {
      $intId = (int)$rawId;
      if ($intId > 0 && isset($mapNamaWisatawan[$intId])) {
        $idsTerpilih[] = $intId;
      }
    }
    $idsTerpilih = array_values(array_unique($idsTerpilih));

    if ($catatan === '') {
      $pesanAlert = ['type' => 'warning', 'text' => 'Catatan kendala wajib diketik terlebih dahulu sebelum dikirim.'];
    } elseif (empty($idsTerpilih)) {
      $pesanAlert = ['type' => 'warning', 'text' => 'Pilih minimal satu nama wisatawan tujuan terlebih dahulu.'];
    } else {
      $waktuKirim = date('Y-m-d H:i:s');
      $idUtama = (int)$idsTerpilih[0];
      $jsonPenerima = json_encode($idsTerpilih);

      $dataInsert = [
        'id_wisatawan'    => $idUtama,
        'penerima_ids'    => $jsonPenerima,
        'judul'           => $judul,
        'catatan_kendala' => $catatan,
        'dibuat_pada'     => $waktuKirim,
      ];

      $okIns = $db->insert('pengumuman_wisata', $dataInsert);

      if ($okIns) {
        $namaTujuanTeks = implode(', ', array_map(fn($idP) => $mapNamaWisatawan[$idP] ?? ('#' . $idP), $idsTerpilih));

        $_SESSION['waktu_kendala_terbaru_admin'] = $waktuKirim;
        $_SESSION['flash_pengumuman_admin'] = [
          'type' => 'success',
          'text' => 'Catatan pengumuman berhasil dikirim ke: ' . $namaTujuanTeks . '.'
        ];
        header("location: pengumuman.php");
        exit;
      } else {
        $pesanAlert = [
          'type' => 'danger',
          'text' => 'Gagal menyimpan pengumuman. Pastikan tabel pengumuman_wisata sudah dibuat di database arum_jeram.'
        ];
      }
    }
  }
}

if (empty($pesanAlert) && !empty($_SESSION['flash_pengumuman_admin'])) {
  $pesanAlert = $_SESSION['flash_pengumuman_admin'];
  unset($_SESSION['flash_pengumuman_admin']);
}

$daftarPengumumanAdmin = [];
try {
  $daftarPengumumanAdmin = $db->queryAll(
    "SELECT p.*, w.nama_lengkap, w.email
     FROM pengumuman_wisata p
     LEFT JOIN wisatawan w ON p.id_wisatawan = w.id_wisatawan
     ORDER BY p.id_pengumuman DESC"
  );
} catch (Throwable $e) {
  $daftarPengumumanAdmin = [];
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Wisata | Pengumuman</title>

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
      href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.0/index.css"
      crossorigin="anonymous"
    />
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.16.0/styles/overlayscrollbars.min.css"
      crossorigin="anonymous"
    />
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

      .penerima-picker-box {
        border: 1px solid var(--bs-border-color);
        border-radius: 0.375rem;
        background-color: var(--bs-body-bg);
        overflow: hidden;
      }
      .penerima-trigger-btn {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0.5rem 0.75rem;
        background-color: var(--bs-body-bg);
        color: var(--bs-body-color);
        border: 0;
        text-align: left;
      }
      .penerima-list-panel {
        border-top: 1px solid var(--bs-border-color);
        max-height: 280px;
        overflow-y: auto;
      }
      .penerima-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.45rem 0.85rem;
        border-bottom: 1px solid var(--bs-border-color-translucent);
        background-color: var(--bs-body-bg);
      }
      .penerima-row:last-child {
        border-bottom: 0;
      }
      .penerima-row.is-selected {
        background-color: var(--bs-primary-bg-subtle);
      }
      .btn-x-hapus-nama {
        background: transparent;
        border: 0;
        padding: 0 0.2rem;
        color: #212529;
        font-size: 1.05rem;
        font-weight: 300;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        cursor: pointer;
        opacity: 0.75;
      }
      .btn-x-hapus-nama:hover {
        opacity: 1;
        color: #000000;
      }
      [data-bs-theme="dark"] .btn-x-hapus-nama {
        color: #e9ecef;
      }
      [data-bs-theme="dark"] .btn-x-hapus-nama:hover {
        color: #ffffff;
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
            <li class="nav-item">
              <a href="../logout.php" class="nav-link text-danger fw-semibold">
                <i class="bi bi-box-arrow-right me-1"></i>Log Out
              </a>
            </li>
          </ul>
        </div>
      </nav>

      <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
        <div class="sidebar-brand">
          <a href="index.php" class="brand-link">
            <i class="bi bi-water brand-image opacity-75 fs-4 me-2" aria-hidden="true"></i>
            <span class="brand-text fw-semibold">Admin Wisata</span>
          </a>
        </div>
        <div class="sidebar-wrapper">
          <nav class="mt-2" aria-label="Main navigation">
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
                <a href="data_wisatawan.php" class="nav-link">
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
                <a href="pengumuman.php" class="nav-link active">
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
            <div class="row">
              <div class="col-sm-6">
                <h1 class="mb-0 fs-3">Pengumuman Wisata</h1>
              </div>
            </div>
          </div>
        </div>

        <div class="app-content">
          <div class="container-fluid">
            <?php if (!empty($pesanAlert)) : ?>
              <div class="alert alert-<?php echo htmlspecialchars($pesanAlert['type']); ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($pesanAlert['text']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
              </div>
            <?php endif; ?>

            <div class="card shadow-sm mb-4">
              <div class="card-header bg-warning text-dark">
                <h5 class="card-title mb-0">
                  <i class="bi bi-exclamation-triangle-fill me-2"></i>Kirim Catatan Kendala 
                </h5>
              </div>
              <div class="card-body">
                <form method="POST" action="">
                  <input type="hidden" name="aksi" value="kirim">

                  <div class="mb-3">
                    <div class="penerima-picker-box">
                      <button
                        type="button"
                        id="penerimaTriggerBtn"
                        class="penerima-trigger-btn"
                        aria-expanded="true"
                        aria-controls="penerimaListPanel"
                      >
                        <b><span id="penerimaLabelAktif">Tujuan Penerima</span></b>
                        <i class="bi bi-chevron-down"></i>
                      </button>

                      <div id="penerimaListPanel" class="penerima-list-panel">
                        <?php
                        foreach ($daftarWisatawan as $w) :
                          $idW = (int)($w['id_wisatawan'] ?? 0);
                          if ($idW <= 0) continue;
                          $namaW = trim((string)($w['nama_lengkap'] ?? ($w['nama'] ?? '')));
                          if ($namaW === '') continue;
                        ?>
                          <div class="penerima-row" data-value="<?php echo $idW; ?>">
                            <label class="d-flex align-items-center gap-2 mb-0 flex-grow-1" style="cursor:pointer;">
                              <input
                                type="checkbox"
                                class="form-check-input mt-0 penerima-checkbox"
                                name="id_wisatawan[]"
                                value="<?php echo $idW; ?>"
                                data-label="<?php echo htmlspecialchars($namaW, ENT_QUOTES, 'UTF-8'); ?>"
                              />
                              <span><?php echo htmlspecialchars($namaW); ?></span>
                            </label>
                            <button
                              type="button"
                              class="btn-x-hapus-nama"
                              title="Hapus <?php echo htmlspecialchars($namaW, ENT_QUOTES, 'UTF-8'); ?>"
                              aria-label="Hapus <?php echo htmlspecialchars($namaW, ENT_QUOTES, 'UTF-8'); ?>"
                              data-hapus-id="<?php echo $idW; ?>"
                              data-hapus-nama="<?php echo htmlspecialchars($namaW, ENT_QUOTES, 'UTF-8'); ?>"
                            >&#10005;</button>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  </div>

                  <div class="mb-3">
                    <label for="judulPengumuman" class="form-label fw-semibold">Judul Kendala</label>
                    <input
                      type="text"
                      class="form-control"
                      id="judulPengumuman"
                      name="judul"
                    />
                  </div>

                  <div class="mb-3">
                    <label for="catatanKendala" class="form-label fw-semibold">Catatan Kendala </label>
                    <textarea
                      class="form-control"
                      id="catatanKendala"
                      name="catatan_kendala"
                      rows="4"
                      placeholder=" catatan kendala atau informasi penting untuk wisatawan "
                      required
                    ></textarea>
                  </div>

                  <button type="submit" class="btn btn-primary">
                    <i class="bi bi-send-fill me-1"></i>Kirim Pengumuman ke Wisata
                  </button>
                </form>

                <form id="formHapusWisatawan" method="POST" action="" class="d-none">
                  <input type="hidden" name="aksi" value="hapus_wisatawan">
                  <input type="hidden" id="hapusIdWisatawanInput" name="id_wisatawan" value="">
                </form>
              </div>
            </div>

            <div class="card shadow-sm">
              <div class="card-header">
                <h5 class="card-title mb-0">Daftar Catatan Kendala Terkirim</h5>
              </div>
              <div class="card-body">
                <?php if (empty($daftarPengumumanAdmin)) : ?>
                  <div class="alert alert-secondary mb-0">Belum ada catatan.</div>
                <?php else : ?>
                  <div class="list-group">
                    <?php foreach ($daftarPengumumanAdmin as $pg) :
                      $idsDecoded = [];
                      if (!empty($pg['penerima_ids'])) {
                        $tmpDec = json_decode((string)$pg['penerima_ids'], true);
                        if (is_array($tmpDec)) {
                          $idsDecoded = array_values(array_unique(array_filter(array_map('intval', $tmpDec), fn($v) => $v > 0)));
                        }
                      }
                      if (empty($idsDecoded) && !empty($pg['id_wisatawan'])) {
                        $idsDecoded = [(int)$pg['id_wisatawan']];
                      }

                      if (!empty($idsDecoded)) {
                        $namaList = [];
                        foreach ($idsDecoded as $idP) {
                          $namaList[] = $mapNamaWisatawan[$idP] ?? ($pg['nama_lengkap'] ?? ('Wisatawan #' . $idP));
                        }
                        $penerimaLabel = 'Tujuan: ' . implode(', ', array_unique($namaList));
                      } else {
                        $penerimaLabel = 'Semua Wisatawan';
                      }
                    ?>
                      <div class="list-group-item d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 py-3">
                        <div>
                          <div class="mb-1">
                            <span class="badge <?php echo !empty($idsDecoded) ? 'bg-info text-dark' : 'bg-secondary'; ?> me-2">
                              <?php echo htmlspecialchars($penerimaLabel); ?>
                            </span>
                            <span class="fw-bold text-danger">
                              <i class="bi bi-megaphone-fill me-1"></i>
                              <?php echo htmlspecialchars($pg['judul']); ?>
                            </span>
                          </div>
                          <p class="mb-1"><?php echo nl2br(htmlspecialchars($pg['catatan_kendala'])); ?></p>
                          <small class="text-secondary">
                            <i class="bi bi-clock me-1"></i><?php echo htmlspecialchars($pg['dibuat_pada']); ?>
                          </small>
                        </div>
                        <form method="POST" class="m-0" onsubmit="return confirm('Hapus pengumuman ini?');">
                          <input type="hidden" name="aksi" value="hapus">
                          <input type="hidden" name="id_pengumuman" value="<?php echo (int)$pg['id_pengumuman']; ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-trash me-1"></i>Hapus
                          </button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </main>
    </div>

    <script
      src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.16.0/browser/overlayscrollbars.browser.es6.min.js"
      crossorigin="anonymous"
    ></script>
    <script
      src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
      crossorigin="anonymous"
    ></script>
    <script
      src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.min.js"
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

        const triggerBtn = document.getElementById('penerimaTriggerBtn');
        const listPanel = document.getElementById('penerimaListPanel');
        const labelAktif = document.getElementById('penerimaLabelAktif');
        const formHapusW = document.getElementById('formHapusWisatawan');
        const hapusIdInput = document.getElementById('hapusIdWisatawanInput');
        const placeholderDefault = 'Tujuan Penerima';

        function sinkronLabelPenerima() {
          if (!listPanel || !labelAktif) return;

          const checkedItems = Array.from(listPanel.querySelectorAll('.penerima-checkbox:checked'));
          if (checkedItems.length === 0) {
            labelAktif.textContent = placeholderDefault;
          } else {
            const names = checkedItems.map((cb) => cb.getAttribute('data-label') || '').filter(Boolean);
            labelAktif.textContent = names.length > 0 ? names.join(', ') : placeholderDefault;
          }

          listPanel.querySelectorAll('.penerima-row').forEach((row) => {
            const cb = row.querySelector('.penerima-checkbox');
            row.classList.toggle('is-selected', Boolean(cb && cb.checked));
          });
        }

        if (triggerBtn && listPanel) {
          triggerBtn.addEventListener('click', function () {
            const isOpen = !listPanel.classList.toggle('d-none');
            triggerBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
          });
        }

        if (listPanel) {
          listPanel.addEventListener('change', function (e) {
            const cb = e.target.closest('.penerima-checkbox');
            if (!cb) return;
            sinkronLabelPenerima();
          });

          listPanel.addEventListener('click', function (e) {
            const btnX = e.target.closest('.btn-x-hapus-nama');
            if (!btnX) return;

            e.preventDefault();
            e.stopPropagation();
            const idW = btnX.getAttribute('data-hapus-id') || '';
            const namaW = btnX.getAttribute('data-hapus-nama') || 'wisatawan ini';
            if (idW && confirm('Hapus "' + namaW + '" dari daftar wisatawan?')) {
              if (hapusIdInput && formHapusW) {
                hapusIdInput.value = idW;
                formHapusW.submit();
              }
            }
          });
        }

        sinkronLabelPenerima();
      });
    </script>
  </body>
</html>
