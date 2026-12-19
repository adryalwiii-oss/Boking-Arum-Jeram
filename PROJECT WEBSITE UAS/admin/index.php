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
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Admin Wisata | HOME</title>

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

    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
    <meta name="color-scheme" content="light dark" />
    <meta name="theme-color" content="#007bff" media="(prefers-color-scheme: light)" />
    <meta name="theme-color" content="#1a1a1a" media="(prefers-color-scheme: dark)" />
    <meta name="title" content="Admin Wisata | HOME" />
    <meta name="supported-color-schemes" content="light dark" />

    <!-- Fonts & Plugins CDN -->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.0/index.css"
      crossorigin="anonymous"
      media="print"
      onload="this.media = 'all'"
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

    <!-- AdminLTE CDN CSS -->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/admin-lte@4/dist/css/adminlte.min.css"
      crossorigin="anonymous"
    />

    <style>
      .sidebar-menu .nav-link.home-disabled {
        pointer-events: none;
        cursor: default;
      }

      .app-sidebar,
      .app-main,
      .app-header,
      .app-footer {
        transition: margin-left 0.25s ease, width 0.25s ease, transform 0.25s ease;
      }

      /* Desktop / Laptop (>= 992px) */
      @media (min-width: 992px) {
        body.sidebar-collapsed .app-sidebar {
          margin-left: -250px;
          transform: translateX(-100%);
        }

        body.sidebar-collapsed .app-main,
        body.sidebar-collapsed .app-header,
        body.sidebar-collapsed .app-footer {
          margin-left: 0 !important;
        }
      }

      /* HP / Mobile (< 992px) */
      @media (max-width: 991.98px) {
        .app-sidebar {
          position: fixed;
          top: 0;
          bottom: 0;
          left: 0;
          width: 250px;
          z-index: 1045;
          transform: translateX(-100%);
          margin-left: 0 !important;
        }

        body.sidebar-mobile-open .app-sidebar {
          transform: translateX(0);
        }

        .sidebar-backdrop-custom {
          display: none;
          position: fixed;
          inset: 0;
          background: rgba(0, 0, 0, 0.45);
          z-index: 1040;
        }

        body.sidebar-mobile-open .sidebar-backdrop-custom {
          display: block;
        }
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
  <body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <div class="app-wrapper">
      <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">
          <ul class="navbar-nav align-items-center">
            <li class="nav-item">
              <button
                type="button"
                id="sidebar-toggle-btn"
                class="nav-link btn btn-link border-0"
                aria-label="Toggle sidebar"
                aria-expanded="false"
              >
                <i class="bi bi-list fs-5"></i>
              </button>
            </li>
          </ul>

          <ul class="navbar-nav ms-auto align-items-center">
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

      <div id="sidebar-backdrop" class="sidebar-backdrop-custom" aria-hidden="true"></div>

      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6"></div>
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
              </div>
              <div class="col-lg-6 col-6">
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
              </div>
            </div>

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
          </div>
        </div>
      </main>
    </div>

    <!-- Plugins & AdminLTE CDN JS -->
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
    <script
      src="https://cdn.jsdelivr.net/npm/admin-lte@4/dist/js/adminlte.min.js"
      crossorigin="anonymous"
    ></script>

    <script>
      const SELECTOR_SIDEBAR_WRAPPER = '.sidebar-wrapper';
      const Default = {
        scrollbarTheme: 'os-theme-light',
        scrollbarAutoHide: 'leave',
        scrollbarClickScroll: true,
      };
      document.addEventListener('DOMContentLoaded', function () {
        const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);
        const isMobileInit = window.innerWidth < 992;

        if (
          sidebarWrapper &&
          globalThis.OverlayScrollbarsGlobal?.OverlayScrollbars !== undefined &&
          !isMobileInit
        ) {
          OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
            scrollbars: {
              theme: Default.scrollbarTheme,
              autoHide: Default.scrollbarAutoHide,
              clickScroll: Default.scrollbarClickScroll,
            },
          });
        }

        // Toggle garis tiga (☰) untuk HP (< 992px) dan Laptop (>= 992px)
        const sidebarToggleBtn = document.getElementById('sidebar-toggle-btn');
        const sidebarBackdrop = document.getElementById('sidebar-backdrop');

        const isMobileView = () => window.innerWidth < 992;

        const syncToggleAria = () => {
          if (!sidebarToggleBtn) return;
          const expanded = isMobileView()
            ? document.body.classList.contains('sidebar-mobile-open')
            : !document.body.classList.contains('sidebar-collapsed');
          sidebarToggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        };

        if (sidebarToggleBtn) {
          sidebarToggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (isMobileView()) {
              document.body.classList.toggle('sidebar-mobile-open');
            } else {
              document.body.classList.toggle('sidebar-collapsed');
            }
            syncToggleAria();
          });
        }

        if (sidebarBackdrop) {
          sidebarBackdrop.addEventListener('click', function () {
            document.body.classList.remove('sidebar-mobile-open');
            syncToggleAria();
          });
        }

        window.addEventListener('resize', function () {
          if (!isMobileView()) {
            document.body.classList.remove('sidebar-mobile-open');
          }
          syncToggleAria();
        });
        syncToggleAria();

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

        // Jam dan tanggal berjalan aktif (WIB)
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

        // Mode Light, Dark, Auto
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
