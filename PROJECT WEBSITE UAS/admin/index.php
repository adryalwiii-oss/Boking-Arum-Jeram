<?php
error_reporting(0);
session_start();
date_default_timezone_set("asia/jakarta");
if (!isset($_SESSION['admin'])) {
  header("location: ../");
  exit;
}
require_once '../config.php';
$db = new Database();

$totalReservasi    = 0;
$reservasiMenunggu = 0;
$totalPendaftaran  = 0;

try {
  $rowRes = $db->fetchOne("SELECT COUNT(*) AS total FROM reservasi");
  $totalReservasi = (int)($rowRes['total'] ?? 0);

  $rowWait = $db->fetchOne("SELECT COUNT(*) AS total FROM reservasi WHERE LOWER(TRIM(status)) = 'menunggu'");
  $reservasiMenunggu = (int)($rowWait['total'] ?? 0);

  $rowPendaftar = $db->fetchOne("SELECT COUNT(*) AS total FROM pendaftaran_wisata");
  $jumlahPendaftaran = (int)($rowPendaftar['total'] ?? 0);

  if ($jumlahPendaftaran > 0) {
    $totalPendaftaran = $jumlahPendaftaran;
  } else {
    $rowWisataUsers = $db->fetchOne("SELECT COUNT(*) AS total FROM users WHERE role = 'wisata'");
    $totalPendaftaran = (int)($rowWisataUsers['total'] ?? 0);
  }
} catch (Exception $e) {
  $totalReservasi    = 0;
  $reservasiMenunggu = 0;
  $totalPendaftaran  = 0;
}

// Koordinat Purbalingga, Jawa Tengah
$pbgLat = -7.3892;
$pbgLon = 109.3636;
$weatherUrl = "https://api.open-meteo.com/v1/forecast?latitude={$pbgLat}&longitude={$pbgLon}&current=temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max&timezone=Asia%2FJakarta";

// Tampilan menyesuaikan kondisi cuaca (gaya BMKG)
$cuacaData = [
  'suhu'          => 28,
  'terasa'        => 30,
  'kelembapan'    => 78,
  'angin'         => 11,
  'suhu_max'      => 31,
  'suhu_min'      => 23,
  'peluang_hujan' => 40,
  'kondisi'       => 'Berawan',
  'ikon'          => 'bi-clouds-fill',
  'tema'          => 'bmkg-cloudy',
  'badge_text'    => 'text-primary',
  'saran'         => 'Prakiraan BMKG Purbalingga: berawan, perhatikan potensi perubahan cuaca mendadak.'
];

$mapWeatherCode = function (int $code): array {
  if ($code === 0) {
    return [
      'Cerah',
      'bi-sun-fill',
      'bmkg-clear',
      'text-warning',
      'Prakiraan BMKG Purbalingga: cerah, aktivitas luar ruang & wisata berjalan lancar.'
    ];
  }
  if (in_array($code, [1, 2], true)) {
    return [
      'Cerah Berawan',
      'bi-cloud-sun-fill',
      'bmkg-partly-cloudy',
      'text-info',
      'Prakiraan BMKG Purbalingga: cerah berawan, kondisi cukup bersahabat untuk wisata.'
    ];
  }
  if ($code === 3) {
    return [
      'Berawan',
      'bi-clouds-fill',
      'bmkg-cloudy',
      'text-primary',
      'Prakiraan BMKG Purbalingga: berawan, perhatikan potensi perubahan cuaca mendadak.'
    ];
  }
  if (in_array($code, [45, 48], true)) {
    return [
      'Udara Kabur / Berkabut',
      'bi-cloud-fog2-fill',
      'bmkg-fog',
      'text-secondary',
      'Prakiraan BMKG Purbalingga: jarak pandang berkurang akibat kabut, utamakan keselamatan.'
    ];
  }
  if (in_array($code, [51, 53, 55, 56, 57], true)) {
    return [
      'Hujan Ringan / Gerimis',
      'bi-cloud-drizzle-fill',
      'bmkg-drizzle',
      'text-info',
      'Prakiraan BMKG Purbalingga: hujan ringan terpantau, siapkan perlengkapan pelindung hujan.'
    ];
  }
  if (in_array($code, [61, 63, 65, 66, 67, 80, 81, 82], true)) {
    return [
      'Hujan Sedang - Lebat',
      'bi-cloud-rain-heavy-fill',
      'bmkg-rain',
      'text-primary',
      'Prakiraan BMKG Purbalingga: hujan terpantau, koordinasikan keamanan peserta & pemandu.'
    ];
  }
  if (in_array($code, [95, 96, 99], true)) {
    return [
      'Hujan disertai Petir',
      'bi-cloud-lightning-rain-fill',
      'bmkg-storm',
      'text-danger',
      'Peringatan Cuaca BMKG Purbalingga: waspada hujan petir, tunda aktivitas sungai/luar ruang bila perlu.'
    ];
  }
  return [
    'Berawan',
    'bi-clouds-fill',
    'bmkg-cloudy',
    'text-primary',
    'Prakiraan BMKG Purbalingga: berawan, perhatikan potensi perubahan cuaca mendadak.'
  ];
};

$jsonCuaca = null;
if (function_exists('curl_init')) {
  $ch = curl_init();
  curl_setopt_array($ch, [
    CURLOPT_URL            => $weatherUrl,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 4,
    CURLOPT_SSL_VERIFYPEER => false,
  ]);
  $resp = curl_exec($ch);
  curl_close($ch);
  if (is_string($resp) && $resp !== '') {
    $jsonCuaca = json_decode($resp, true);
  }
} elseif (ini_get('allow_url_fopen')) {
  $ctx = stream_context_create(['http' => ['timeout' => 4]]);
  $resp = @file_get_contents($weatherUrl, false, $ctx);
  if (is_string($resp) && $resp !== '') {
    $jsonCuaca = json_decode($resp, true);
  }
}

if (is_array($jsonCuaca) && isset($jsonCuaca['current'])) {
  $curr = $jsonCuaca['current'];
  $daily = $jsonCuaca['daily'] ?? [];
  $codeCurr = (int)($curr['weather_code'] ?? 3);
  [$kondisiLabel, $ikonClass, $temaClass, $badgeTextClass, $saranText] = $mapWeatherCode($codeCurr);

  $cuacaData = [
    'suhu'          => round((float)($curr['temperature_2m'] ?? 28)),
    'terasa'        => round((float)($curr['apparent_temperature'] ?? 30)),
    'kelembapan'    => round((float)($curr['relative_humidity_2m'] ?? 78)),
    'angin'         => round((float)($curr['wind_speed_10m'] ?? 11)),
    'suhu_max'      => isset($daily['temperature_2m_max'][0]) ? round((float)$daily['temperature_2m_max'][0]) : 31,
    'suhu_min'      => isset($daily['temperature_2m_min'][0]) ? round((float)$daily['temperature_2m_min'][0]) : 23,
    'peluang_hujan' => isset($daily['precipitation_probability_max'][0]) ? round((float)$daily['precipitation_probability_max'][0]) : 40,
    'kondisi'       => $kondisiLabel,
    'ikon'          => $ikonClass,
    'tema'          => $temaClass,
    'badge_text'    => $badgeTextClass,
    'saran'         => $saranText,
  ];
}

// Halaman prakiraan cuaca BMKG
$weatherPageUrl = "https://www.bmkg.go.id/cuaca/prakiraan-cuaca.bmkg";
?>
<!doctype html>
<html lang="en">
  <!--begin::Head-->
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Admin Wisata | HOME</title>

    <!--begin::Theme Init (prevents flash of incorrect theme on load, #6043)-->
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
        } catch {
          // localStorage may be unavailable (private mode, sandboxed iframe).
        }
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
    <meta name="title" content="Admin Wisata | HOME" />
    <meta name="author" content="ColorlibHQ" />
    <meta
      name="description"
      content="AdminLTE is a free Bootstrap 5 admin dashboard template with almost 50 example pages, built with vanilla JS and designed with accessibility in mind."
    />
    <meta
      name="keywords"
      content="bootstrap 5, bootstrap, bootstrap 5 admin dashboard, bootstrap 5 dashboard, bootstrap 5 charts, bootstrap 5 calendar, bootstrap 5 datepicker, bootstrap 5 tables, bootstrap 5 datatable, vanilla js datatable, colorlibhq, colorlibhq dashboard, colorlibhq admin dashboard, accessible admin panel"
    />
    <!--end::Primary Meta Tags-->

    <!--begin::Accessibility Features-->
    <meta name="supported-color-schemes" content="light dark" />
    <link rel="preload" href="./css/adminlte.css" as="style" />
    <!--end::Accessibility Features-->

    <!--begin::Fonts-->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.0/index.css"
      integrity="sha256-5UwXtC6TaPHCAbVQ59waEAqOssHyhn/twyuLRRWszzo="
      crossorigin="anonymous"
      media="print"
      onload="this.media = 'all'"
    />
    <!--end::Fonts-->

    <!--begin::Third Party Plugin(OverlayScrollbars)-->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.16.0/styles/overlayscrollbars.min.css"
      crossorigin="anonymous"
    />
    <!--end::Third Party Plugin(OverlayScrollbars)-->

    <!--begin::Third Party Plugin(Bootstrap Icons)-->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
      crossorigin="anonymous"
    />
    <!--end::Third Party Plugin(Bootstrap Icons)-->

    <!--begin::Required Plugin(AdminLTE)-->
    <link rel="stylesheet" href="../assets/css/adminlte.css" />
    <!--end::Required Plugin(AdminLTE)-->

    <!-- jsvectormap -->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/jsvectormap@1.7.0/dist/jsvectormap.min.css"
      integrity="sha256-Zshqz6X+Rs2Rf5sPtiSba+rwLBL1ZTyLBppbYOstR9M="
      crossorigin="anonymous"
    />
    <style>
      .sidebar-menu .nav-link.home-disabled {
        pointer-events: none;
        cursor: default;
      }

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

      .weather-banner-link {
        text-decoration: none;
        display: block;
      }

      .weather-banner-card {
        position: relative;
        overflow: hidden;
        border: 0;
        border-radius: 0.75rem;
        color: #ffffff;
        transition: transform 0.22s ease, box-shadow 0.22s ease;
      }

      .weather-banner-card::before {
        content: "";
        position: absolute;
        width: 240px;
        height: 240px;
        right: -65px;
        top: -85px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.14);
        pointer-events: none;
      }

      .weather-banner-link:hover .weather-banner-card {
        transform: translateY(-3px);
      }

      /* Variasi warna menyesuaikan kondisi cuaca (gaya BMKG) */
      .weather-banner-card.bmkg-clear {
        background: linear-gradient(120deg, #0284c7 0%, #0ea5e9 55%, #f59e0b 145%);
        box-shadow: 0 0.5rem 1.25rem rgba(2, 132, 199, 0.25);
      }

      .weather-banner-card.bmkg-partly-cloudy {
        background: linear-gradient(120deg, #0369a1 0%, #0284c7 55%, #38bdf8 100%);
        box-shadow: 0 0.5rem 1.25rem rgba(3, 105, 161, 0.25);
      }

      .weather-banner-card.bmkg-cloudy {
        background: linear-gradient(120deg, #1e3a8a 0%, #2563eb 55%, #475569 100%);
        box-shadow: 0 0.5rem 1.25rem rgba(30, 58, 138, 0.25);
      }

      .weather-banner-card.bmkg-fog {
        background: linear-gradient(120deg, #475569 0%, #64748b 55%, #334155 100%);
        box-shadow: 0 0.5rem 1.25rem rgba(71, 85, 105, 0.25);
      }

      .weather-banner-card.bmkg-drizzle {
        background: linear-gradient(120deg, #0f766e 0%, #0284c7 55%, #1d4ed8 100%);
        box-shadow: 0 0.5rem 1.25rem rgba(15, 118, 110, 0.25);
      }

      .weather-banner-card.bmkg-rain {
        background: linear-gradient(120deg, #1e40af 0%, #1d4ed8 55%, #0f172a 120%);
        box-shadow: 0 0.5rem 1.25rem rgba(30, 64, 175, 0.28);
      }

      .weather-banner-card.bmkg-storm {
        background: linear-gradient(120deg, #312e81 0%, #4338ca 50%, #991b1b 130%);
        box-shadow: 0 0.5rem 1.25rem rgba(49, 46, 129, 0.3);
      }

      .weather-pill {
        background: rgba(255, 255, 255, 0.16);
        border: 1px solid rgba(255, 255, 255, 0.25);
        border-radius: 999px;
        padding: 0.32rem 0.8rem;
        font-size: 0.82rem;
        color: #ffffff;
        backdrop-filter: blur(4px);
      }
    </style>
  </head>
  <!--end::Head-->
  <!--begin::Body-->
  <body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <!--begin::App Wrapper-->
    <div class="app-wrapper">
      <!--begin::Header-->
      <nav class="app-header navbar navbar-expand bg-body">
        <!--begin::Container-->
        <div class="container-fluid">
          <!--begin::Start Navbar Links-->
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
          <!--end::Start Navbar Links-->

          <!--begin::End Navbar Links-->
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
          <!--end::End Navbar Links-->
        </div>
        <!--end::Container-->
      </nav>
      <!--end::Header-->
      <!--begin::Sidebar-->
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
                <a
                  href="index.php"
                  id="sidebar-home-link"
                  class="nav-link active home-disabled"
                  aria-current="page"
                  aria-disabled="true"
                  tabindex="-1"
                  onclick="event.preventDefault(); return false;"
                >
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
      <!--end::Sidebar-->
      <!--begin::App Main-->
      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6">
              </div>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php if ($reservasiMenunggu > 0) : ?>
              <div class="alert alert-warning d-flex align-items-center justify-content-between" role="alert">
                <div>
                  <i class="bi bi-bell-fill me-2"></i>
                  Ada <strong><?php echo $reservasiMenunggu; ?> reservasi baru</strong> menunggu persetujuan atau penolakan.
                </div>
                <a href="data_reservasi.php" class="btn btn-sm btn-dark">Cek Data Reservasi</a>
              </div>
            <?php endif; ?>

            <div class="row">
              <div class="col-lg-6 col-6">
                <!--begin::Small Box Widget 2-->
                <div class="small-box text-bg-success">
                  <div class="inner">
                    <h3><?php echo $reservasiMenunggu; ?></h3>

                    <p>Total Reservasi (<?php echo $reservasiMenunggu; ?> Menunggu)</p>
                  </div>
                  <svg
                    class="small-box-icon"
                    fill="currentColor"
                    viewBox="0 0 24 24"
                    xmlns="http://www.w3.org/2000/svg"
                    aria-hidden="true"
                  >
                    <path
                      d="M18.375 2.25c-1.035 0-1.875.84-1.875 1.875v15.75c0 1.035.84 1.875 1.875 1.875h.75c1.035 0 1.875-.84 1.875-1.875V4.125c0-1.036-.84-1.875-1.875-1.875h-.75zM9.75 8.625c0-1.036.84-1.875 1.875-1.875h.75c1.036 0 1.875.84 1.875 1.875v11.25c0 1.035-.84 1.875-1.875 1.875h-.75a1.875 1.875 0 01-1.875-1.875V8.625zM3 13.125c0-1.036.84-1.875 1.875-1.875h.75c1.036 0 1.875.84 1.875 1.875v6.75c0 1.035-.84 1.875-1.875 1.875h-.75A1.875 1.875 0 013 19.875v-6.75z"
                    ></path>
                  </svg>
                  <a
                    href="data_reservasi.php"
                    class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover"
                  >
                    More info <i class="bi bi-link-45deg"></i>
                  </a>
                </div>
                <!--end::Small Box Widget 2-->
              </div>
              <div class="col-lg-6 col-6">
                <!--begin::Small Box Widget 3-->
                <div class="small-box text-bg-warning">
                  <div class="inner">
                    <h3><?php echo $totalPendaftaran; ?></h3>

                    <p>Total Data Wisatawan</p>
                  </div>
                  <svg
                    class="small-box-icon"
                    fill="currentColor"
                    viewBox="0 0 24 24"
                    xmlns="http://www.w3.org/2000/svg"
                    aria-hidden="true"
                  >
                    <path
                      d="M6.25 6.375a4.125 4.125 0 118.25 0 4.125 4.125 0 01-8.25 0zM3.25 19.125a7.125 7.125 0 0114.25 0v.003l-.001.119a.75.75 0 01-.363.63 13.067 13.067 0 01-6.761 1.873c-2.472 0-4.786-.684-6.76-1.873a.75.75 0 01-.364-.63l-.001-.122zM19.75 7.5a.75.75 0 00-1.5 0v2.25H16a.75.75 0 000 1.5h2.25v2.25a.75.75 0 001.5 0v-2.25H22a.75.75 0 000-1.5h-2.25V7.5z"
                    ></path>
                  </svg>
                  <a
                    href="data_wisatawan.php"
                    class="small-box-footer link-dark link-underline-opacity-0 link-underline-opacity-50-hover"
                  >
                    More info <i class="bi bi-link-45deg"></i>
                  </a>
                </div>
                <!--end::Small Box Widget 3-->
              </div>
            </div>

            <!--begin::Weather Notification Banner (BMKG Style - Purbalingga)-->
            <div class="row mt-2">
              <div class="col-12">
                <a
                  href="<?php echo htmlspecialchars($weatherPageUrl); ?>"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="weather-banner-link"
                  title="Buka prakiraan cuaca BMKG"
                >
                  <div class="card weather-banner-card <?php echo htmlspecialchars($cuacaData['tema']); ?>">
                    <div class="card-body p-3 p-md-4 position-relative">
                      <div class="row align-items-center g-3">
                        <div class="col-md-7 d-flex align-items-center gap-3">
                          <div class="d-flex align-items-center justify-content-center rounded-3 bg-white bg-opacity-25 p-3">
                            <i class="bi <?php echo htmlspecialchars($cuacaData['ikon']); ?> fs-1 text-white"></i>
                          </div>
                          <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                              <span class="badge bg-white <?php echo htmlspecialchars($cuacaData['badge_text']); ?> fw-semibold">
                                <i class="bi bi-geo-alt-fill me-1"></i>BMKG • Purbalingga Hari Ini
                              </span>
                              <span id="weather-live-clock" class="small text-white-50">
                                <?php echo date('d M Y • H:i:s'); ?> WIB
                              </span>
                            </div>
                            <div class="d-flex align-items-baseline gap-2">
                              <h2 class="mb-0 fw-bold text-white"><?php echo $cuacaData['suhu']; ?>°C</h2>
                              <span class="fs-5 fw-semibold text-white">
                                <?php echo htmlspecialchars($cuacaData['kondisi']); ?>
                              </span>
                            </div>
                            <div class="small text-white-50 mt-1">
                              <?php echo htmlspecialchars($cuacaData['saran']); ?>
                            </div>
                          </div>
                        </div>

                        <div class="col-md-5 d-flex flex-wrap gap-2 justify-content-md-end">
                          <span class="weather-pill">
                            <i class="bi bi-thermometer-half me-1"></i>Suhu <?php echo $cuacaData['suhu_min']; ?>° – <?php echo $cuacaData['suhu_max']; ?>°C
                          </span>
                          <span class="weather-pill">
                            <i class="bi bi-droplet-half me-1"></i>Lembap <?php echo $cuacaData['kelembapan']; ?>%
                          </span>
                          <span class="weather-pill">
                            <i class="bi bi-wind me-1"></i>Angin <?php echo $cuacaData['angin']; ?> km/j
                          </span>
                          <span class="weather-pill">
                            <i class="bi bi-umbrella me-1"></i>Hujan <?php echo $cuacaData['peluang_hujan']; ?>%
                          </span>
                        </div>
                      </div>
                    </div>
                  </div>
                </a>
              </div>
            </div>
            <!--end::Weather Notification Banner-->
          </div>
        </div>
      </main>
      <!--end::App Main-->
    </div>
    <!--end::App Wrapper-->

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

        // Toggle garis tiga (☰) untuk menggeser Dashboard ke kiri dan memunculkan kembali sidebar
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

        const homeLink = document.getElementById('sidebar-home-link');
        if (homeLink) {
          homeLink.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            return false;
          }, true);
        }

        // Jam dan tanggal berjalan aktif (WIB) pada informasi cuaca
        const weatherClockEl = document.getElementById('weather-live-clock');
        const updateWeatherClock = () => {
          if (!weatherClockEl) return;
          const now = new Date();
          const formatter = new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Asia/Jakarta',
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
          });
          const parts = formatter.formatToParts(now);
          const getPart = (type) => parts.find((p) => p.type === type)?.value || '';
          weatherClockEl.textContent = `${getPart('day')} ${getPart('month')} ${getPart('year')} • ${getPart('hour')}:${getPart('minute')}:${getPart('second')} WIB`;
        };
        updateWeatherClock();
        setInterval(updateWeatherClock, 1000);

        // Aktifkan mode Light, Dark, Auto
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
            } catch {
              // Abaikan jika localStorage tidak tersedia
            }
          }

          Object.entries(themeIcons).forEach(([key, iconEl]) => {
            if (!iconEl) return;
            if (key === validMode) {
              iconEl.classList.remove('d-none');
            } else {
              iconEl.classList.add('d-none');
            }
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

        let savedMode = 'auto';
        try {
          const fromStorage = localStorage.getItem(THEME_STORAGE_KEY);
          if (fromStorage === 'light' || fromStorage === 'dark' || fromStorage === 'auto') {
            savedMode = fromStorage;
          }
        } catch {
          savedMode = 'auto';
        }
        applyThemeMode(savedMode, false);

        themeButtons.forEach((btn) => {
          btn.addEventListener('click', function () {
            const chosenMode = this.getAttribute('data-bs-theme-value');
            applyThemeMode(chosenMode, true);
          });
        });

        globalThis.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
          let currentMode = 'auto';
          try {
            currentMode = localStorage.getItem(THEME_STORAGE_KEY) || 'auto';
          } catch {
            currentMode = 'auto';
          }
          if (currentMode === 'auto') {
            applyThemeMode('auto', false);
          }
        });
      });
    </script>
  </body>
</html>
```[cite: 6, 9]

---

### 2. Halaman Data Wisatawan (`admin/data_wisatawan.php`)

```php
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

$pesanAlert = "";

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
// EDIT / UPDATE DATA WISATAWAN KE DATABASE
// ==========================================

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
            $pesanAlert = "
            <div class='alert alert-success'>
                Data wisatawan berhasil diperbarui ke database.
            </div>";
        } else {
            $pesanAlert = "
            <div class='alert alert-info'>
                Tidak ada perubahan data atau gagal memperbarui.
            </div>";
        }
    }
}


// ==========================================
// AMBIL DATA UNTUK FORM EDIT
// ==========================================

$dataEdit = null;

if (isset($_GET['edit'])) {

    $idFormEdit = (int) $_GET['edit'];
    $sumberFormEdit = (isset($_GET['sumber']) && $_GET['sumber'] === 'users')
        ? 'users'
        : 'pendaftaran_wisata';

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

        /* Bagian yang mengedit berwarna merah */
        .card-edit-wisatawan .card-header {
            background-color: #dc3545 !important;
            border-color: #dc3545 !important;
            color: #ffffff !important;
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


                <!-- FORM EDIT (BERWARNA MERAH) -->

                <?php if ($dataEdit) { ?>

                    <div class="card card-danger card-edit-wisatawan mb-4">

                        <div class="card-header">

                            <h3 class="card-title">
                                Edit Data Wisatawan #<?php echo (int) $dataEdit['id']; ?>
                            </h3>

                        </div>


                        <form method="post" action="data_wisatawan.php">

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

                                        <label class="form-label">
                                            Username / Nama
                                        </label>

                                        <input
                                            type="text"
                                            name="username"
                                            class="form-control"
                                            value="<?php echo htmlspecialchars((string) $dataEdit['username'], ENT_QUOTES, 'UTF-8'); ?>"
                                            required
                                        />

                                    </div>


                                    <div class="col-md-6 mb-3">

                                        <label class="form-label">
                                            Email
                                        </label>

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

                                        <label class="form-label">
                                            No. Telp
                                        </label>

                                        <input
                                            type="text"
                                            name="no_telepon"
                                            class="form-control"
                                            placeholder="08xxxxxxxxxx"
                                            value="<?php echo htmlspecialchars((string) $dataEdit['no_telepon'], ENT_QUOTES, 'UTF-8'); ?>"
                                        />

                                    </div>


                                    <div class="col-md-6 mb-3">

                                        <label class="form-label">
                                            Jenis Kelamin
                                        </label>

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

                                        <label class="form-label">
                                            Pemberitahuan / Catatan Wisatawan
                                        </label>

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
                                    class="btn btn-danger"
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

                <?php } ?>



                <!-- TABEL DATA WISATAWAN -->

                <div class="card">

                    <div class="card-header">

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
                                                        href="data_wisatawan.php?edit=<?php echo $idRow; ?>&amp;sumber=<?php echo $sumberRow; ?>"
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
```[cite: 7, 10]

---

### 3. Halaman Pengumuman (`admin/pengumuman.php`)

```php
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
                    <label class="form-label fw-semibold">Tujuan Penerima </label>
                    <div class="penerima-picker-box">
                      <button
                        type="button"
                        id="penerimaTriggerBtn"
                        class="penerima-trigger-btn"
                        aria-expanded="true"
                      >
                        <span id="penerimaLabelAktif">Nama-ama Wisatawan</span>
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
                  <div class="alert alert-info mb-0">Belum ada catatan pengumuman kendala yang dikirim.</div>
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

        function sinkronLabelPenerima() {
          if (!listPanel || !labelAktif) return;

          const checkedItems = Array.from(listPanel.querySelectorAll('.penerima-checkbox:checked'));
          if (checkedItems.length === 0) {
            labelAktif.textContent = 'Nama-nama Wisatawan';
          } else {
            const names = checkedItems.map((cb) => cb.getAttribute('data-label') || '').filter(Boolean);
            labelAktif.textContent = names.length > 0 ? names.join(', ') : 'Nama-nama Wisatawan';
          }

          listPanel.querySelectorAll('.penerima-row').forEach((row) => {
            const cb = row.querySelector('.penerima-checkbox');
            row.classList.toggle('is-selected', Boolean(cb && cb.checked));
          });
        }

        if (triggerBtn && listPanel) {
          triggerBtn.addEventListener('click', function () {
            const isHidden = listPanel.classList.toggle('d-none');
            triggerBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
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
