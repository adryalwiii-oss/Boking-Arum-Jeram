<?php
error_reporting(0);
session_start();
date_default_timezone_set("asia/jakarta");
if (!isset($_SESSION['wisata'])) {
  header("location: ../");
  exit;
}
require_once '../config.php';
$db = new Database();

$userSession = is_array($_SESSION['wisata']) ? $_SESSION['wisata'] : ['nama' => (string)$_SESSION['wisata']];
$idWisatawanLogin = (int)(
  $userSession['id_wisatawan']
  ?? ($userSession['id']
  ?? ($userSession['id_user'] ?? 0))
);

$namaSesiWisata = strtolower(trim((string)(
  $userSession['nama_lengkap']
  ?? ($userSession['nama']
  ?? ($userSession['username']
  ?? (is_string($_SESSION['wisata']) ? $_SESSION['wisata'] : '')))
)));
$emailSesiWisata = strtolower(trim((string)($userSession['email'] ?? '')));

$mapNamaWisata = [];
$mapIdByIdentitas = [];
try {
  $rowsW = $db->queryAll("SELECT * FROM wisatawan");
  foreach ($rowsW as $rw) {
    $idRw = (int)($rw['id_wisatawan'] ?? 0);
    $nmRw = trim((string)($rw['nama_lengkap'] ?? ($rw['nama'] ?? '')));
    $emRw = strtolower(trim((string)($rw['email'] ?? '')));
    if ($idRw > 0 && $nmRw !== '') {
      $mapNamaWisata[$idRw] = $nmRw;
      $mapIdByIdentitas[strtolower($nmRw)] = $idRw;
    }
    if ($idRw > 0 && $emRw !== '') {
      $mapIdByIdentitas[$emRw] = $idRw;
    }
  }
} catch (Throwable $e) {
  $mapNamaWisata = [];
  $mapIdByIdentitas = [];
}

if ($idWisatawanLogin <= 0) {
  if ($emailSesiWisata !== '' && isset($mapIdByIdentitas[$emailSesiWisata])) {
    $idWisatawanLogin = (int)$mapIdByIdentitas[$emailSesiWisata];
  } elseif ($namaSesiWisata !== '' && isset($mapIdByIdentitas[$namaSesiWisata])) {
    $idWisatawanLogin = (int)$mapIdByIdentitas[$namaSesiWisata];
  }
}

$akunKeyWisata = $idWisatawanLogin > 0
  ? 'id_' . $idWisatawanLogin
  : 'user_' . md5(json_encode($userSession));

$dirHapusWisata = __DIR__ . '/../uploads/hapus_wisata';
if (!is_dir($dirHapusWisata)) {
  @mkdir($dirHapusWisata, 0777, true);
}
$fileHapusWisata = $dirHapusWisata . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $akunKeyWisata) . '.json';

$stateHapusWisata = ['reservasi' => [], 'pengumuman' => []];
if (file_exists($fileHapusWisata)) {
  $decodedState = json_decode((string)file_get_contents($fileHapusWisata), true);
  if (is_array($decodedState)) {
    $stateHapusWisata['reservasi'] = array_values(array_unique(array_map('intval', $decodedState['reservasi'] ?? [])));
    $stateHapusWisata['pengumuman'] = array_values(array_unique(array_map('intval', $decodedState['pengumuman'] ?? [])));
  }
}

function simpanStateHapusWisata(string $filePath, array $state): void {
  $clean = [
    'reservasi' => array_values(array_unique(array_filter(array_map('intval', $state['reservasi'] ?? []), fn($v) => $v > 0))),
    'pengumuman' => array_values(array_unique(array_filter(array_map('intval', $state['pengumuman'] ?? []), fn($v) => $v > 0))),
  ];
  @file_put_contents($filePath, json_encode($clean, JSON_PRETTY_PRINT));
}

try {
  $db->queryAll("ALTER TABLE reservasi ADD COLUMN dihapus_wisatawan TINYINT(1) NOT NULL DEFAULT 0");
} catch (Throwable $e) {
}

try {
  $db->queryAll("ALTER TABLE pengumuman_wisata ADD COLUMN dihapus_wisatawan TINYINT(1) NOT NULL DEFAULT 0");
} catch (Throwable $e) {
}

$peraturanDefault = "1. Peserta wajib hadir 30 menit sebelum keberangkatan.\n"
  . "2. Peserta wajib mengikuti arahan pemandu.\n"
  . "3. Wajib menggunakan helm dan pelampung keselamatan.\n"
  . "4. Dilarang berdiri di atas perahu selama perjalanan.\n"
  . "5. Mendayung sesuai instruksi pemandu.\n"
  . "6. Dilarang melakukan tindakan yang membahayakan peserta lain.\n"
  . "7. Dilarang melompat ke sungai tanpa arahan pemandu.\n"
  . "8. Wajib menjaga kebersihan sungai dan lingkungan.";

$mapsEmbedUrl = "https://www.google.com/maps?q=Arung+Jeram+Purbalingga,+Jawa+Tengah&output=embed";
$mapsExternalUrl = "https://www.google.com/maps/search/?api=1&query=Arung+Jeram+Purbalingga,+Jawa+Tengah";

function formatTanggalIndo($tgl) {
  if (empty($tgl)) {
    return '-';
  }
  $ts = strtotime($tgl);
  if ($ts === false) {
    return htmlspecialchars((string)$tgl);
  }
  $bulan = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
  ];
  $b = (int)date('n', $ts);
  return date('d', $ts) . ' ' . ($bulan[$b] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

function tentukanRekomendasiPaket(array $paket): string {
  $jarak = (int)($paket['jarak'] ?? 0);
  $kuota = (int)($paket['kuota_max'] ?? 0);

  if ($jarak > 0 && $jarak <= 8) {
    return 'Rekomendasi Pemula & Keluarga';
  }
  if ($jarak > 8 && $jarak <= 14) {
    return 'Rekomendasi Petualangan Menengah';
  }
  if ($jarak >= 15 || $kuota >= 15) {
    return 'Rekomendasi Rombongan & Tantangan';
  }
  return 'Rekomendasi Paket Pilihan';
}

if (!isset($_SESSION['pengumuman_dihapus']) || !is_array($_SESSION['pengumuman_dihapus'])) {
  $_SESSION['pengumuman_dihapus'] = [];
}

if (!isset($_SESSION['kendala_dihapus']) || !is_array($_SESSION['kendala_dihapus'])) {
  $_SESSION['kendala_dihapus'] = [];
}

if (!isset($_SESSION['pengumuman_terbaca_count'])) {
  $_SESSION['pengumuman_terbaca_count'] = 0;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['aksi_pengumuman']) && $_POST['aksi_pengumuman'] === 'hapus') {
  $idHapus = (int)($_POST['id_reservasi'] ?? 0);
  if ($idHapus > 0) {
    if (!in_array($idHapus, $_SESSION['pengumuman_dihapus'], true)) {
      $_SESSION['pengumuman_dihapus'][] = $idHapus;
    }
  }
  $_SESSION['pesan_booking'] = [
    'type' => 'info',
    'text' => 'Pengumuman reservasi ' . $idHapus . ' telah dihapus.'
  ];
  header("location: index.php?menu=pengumuman");
  exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['aksi_kendala']) && $_POST['aksi_kendala'] === 'hapus') {
  $idKendalaHapus = (int)($_POST['id_pengumuman'] ?? 0);
  if ($idKendalaHapus > 0) {
    if (!in_array($idKendalaHapus, $_SESSION['kendala_dihapus'], true)) {
      $_SESSION['kendala_dihapus'][] = $idKendalaHapus;
    }
  }
  $_SESSION['pesan_booking'] = [
    'type' => 'info',
    'text' => 'Pesan pengumuman dari admin telah dihapus.'
  ];
  header("location: index.php?menu=pengumuman");
  exit;
}

$menu = isset($_GET['menu']) ? $_GET['menu'] : 'home';
$idPaketDipilih = isset($_GET['id_paket']) ? (int)$_GET['id_paket'] : 0;

function cariGambarInduk(array $keywords, $fallback = '') {
  $files = glob('../*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE);
  if (!$files) {
    return $fallback;
  }
  foreach ($files as $file) {
    $namaLower = strtolower(pathinfo($file, PATHINFO_FILENAME));
    foreach ($keywords as $kw) {
      if (strpos($namaLower, strtolower($kw)) !== false) {
        $dir = dirname($file);
        $base = basename($file);
        return ($dir !== '.' ? $dir . '/' : '') . rawurlencode($base);
      }
    }
  }
  return $fallback;
}

function resolveFotoPaket(array $paket, $fallback) {
  $jarak = trim((string)($paket['jarak'] ?? ''));
  $namaPaket = strtolower((string)($paket['nama_paket'] ?? ''));

  if ($jarak === '7' || strpos($namaPaket, '7 km') !== false || strpos($namaPaket, '7km') !== false) {
    if (file_exists('../7_Km.jpeg')) {
      return '../7_Km.jpeg';
    }
  }
  if ($jarak === '14' || strpos($namaPaket, '14 km') !== false || strpos($namaPaket, '14km') !== false) {
    if (file_exists('../14_Km.jpeg')) {
      return '../14_Km.jpeg';
    }
  }
  if ($jarak === '16' || strpos($namaPaket, '16 km') !== false || strpos($namaPaket, '16km') !== false) {
    if (file_exists('../16_KM.jpeg')) {
      return '../16_KM.jpeg';
    }
    if (file_exists('../16_Km.jpeg')) {
      return '../16_Km.jpeg';
    }
  }

  return $fallback;
}

function resolveFotoQris($fallback = '../assets/img/qris_scan.png') {
  if (file_exists('../qris_wisata_arum_jeram.jpg')) {
    return '../qris_wisata_arum_jeram.jpg';
  }
  if (file_exists('../qris_wisata_arum_jeram.jpeg')) {
    return '../qris_wisata_arum_jeram.jpeg';
  }
  return $fallback;
}

function pecahFasilitasKeBawah($fasilitasRaw) {
  $teks = str_replace(["\r\n", "\r", ";", "•", ","], "\n", (string)$fasilitasRaw);
  $baris = explode("\n", $teks);
  $hasil = [];
  foreach ($baris as $item) {
    $bersih = trim($item);
    if ($bersih !== '') {
      $hasil[] = $bersih;
    }
  }
  return $hasil;
}

$imgBanner    = cariGambarInduk(['arum-jeram', 'foto-1'], '../arum-jeram.jpg');
$imgPerahu    = cariGambarInduk(['pengenalan'], '../pengenalan%20arum%20jram%201.jpeg');
$imgPeralatan = cariGambarInduk(['peralatan'], '../photo%20peralatan.png');
$imgKeindahan = cariGambarInduk(['keindahan'], '../keindahan%20alam%20sungai.jpeg');
$imgSensasi   = cariGambarInduk(['sensasi'], '../sensasi%20pengalaman.jpeg');

if (file_exists('../ManfaatArumJeram.png')) {
  $imgManfaat = '../' . rawurlencode('ManfaatArumJeram.png');
} elseif (file_exists('../Manfaat Arum Jeram.png')) {
  $imgManfaat = '../' . rawurlencode('Manfaat Arum Jeram.png');
} elseif (file_exists('../manfaat arum jeram.png')) {
  $imgManfaat = '../' . rawurlencode('manfaat arum jeram.png');
} else {
  $imgManfaat = cariGambarInduk(['manfaat arum jeram', 'manfaat'], '../ManfaatArumJeram.png');
}

$imgQris = resolveFotoQris('../assets/img/qris_scan.png');

$paketData = [];
try {
  $paketData = $db->queryAll("SELECT * FROM paket_wisata ORDER BY id_paket ASC");
} catch (Throwable $e) {
  $paketData = [];
}

$paketDipilih = null;
if ($menu === 'form_booking' && $idPaketDipilih > 0) {
  foreach ($paketData as $pkt) {
    if ((int)($pkt['id_paket'] ?? 0) === $idPaketDipilih) {
      $paketDipilih = $pkt;
      break;
    }
  }
}

$pesan = "";
if (isset($_SESSION['pesan_booking'])) {
  $pesan = $_SESSION['pesan_booking'];
  unset($_SESSION['pesan_booking']);
} elseif (isset($_SESSION['pesan_pemesanan'])) {
  $pesan = $_SESSION['pesan_pemesanan'];
  unset($_SESSION['pesan_pemesanan']);
}

unset($_SESSION['booking_terakhir']);
$namaLengkap = '';
$emailUser   = '';
$noTelpUser  = '';

$daftarPengumuman = [];
try {
  $semuaKonfirmasi = $db->queryAll(
    "SELECT r.*, p.nama_paket, p.jarak, p.durasi, p.harga, p.jam_keberangkatan,
            w.nama_lengkap, w.no_telp
     FROM reservasi r
     LEFT JOIN paket_wisata p ON r.id_paket = p.id_paket
     LEFT JOIN wisatawan w ON r.id_wisatawan = w.id_wisatawan
     ORDER BY r.id_reservasi DESC"
  );
  foreach ($semuaKonfirmasi as $rowItem) {
    $idItem = (int)($rowItem['id_reservasi'] ?? 0);
    $stRow  = strtolower(trim($rowItem['status'] ?? 'menunggu'));
    $dikirimAdmin = !empty($rowItem['dikirim_pengumuman'])
      || !empty($rowItem['peraturan_diberikan'])
      || !empty($rowItem['pemandu_nama'])
      || in_array($stRow, ['disetujui', 'ditolak'], true);

    $sudahDihapus = in_array($idItem, $_SESSION['pengumuman_dihapus'], true);

    if ($idItem > 0 && $dikirimAdmin && !$sudahDihapus) {
      $daftarPengumuman[] = $rowItem;
    }
  }
} catch (Throwable $e) {
  $daftarPengumuman = [];
}

if ($idWisatawanLogin <= 0 && !empty($daftarPengumuman)) {
  $idWisatawanLogin = (int)($daftarPengumuman[0]['id_wisatawan'] ?? 0);
}

$daftarKendalaAdmin = [];
try {
  $rawKendala = $db->queryAll("SELECT * FROM pengumuman_wisata ORDER BY id_pengumuman DESC LIMIT 30");

  foreach ($rawKendala as $rowKendala) {
    $idK = (int)($rowKendala['id_pengumuman'] ?? 0);
    if ($idK <= 0 || in_array($idK, $_SESSION['kendala_dihapus'], true)) {
      continue;
    }

    $idsPenerima = [];
    if (!empty($rowKendala['penerima_ids'])) {
      $decP = json_decode((string)$rowKendala['penerima_ids'], true);
      if (is_array($decP)) {
        $idsPenerima = array_values(array_unique(array_filter(array_map('intval', $decP), fn($v) => $v > 0)));
      }
    }
    if (empty($idsPenerima) && !empty($rowKendala['id_wisatawan'])) {
      $idsPenerima = [(int)$rowKendala['id_wisatawan']];
    }

    $untukSemua = empty($idsPenerima);
    $cocokUser  = $untukSemua
      || ($idWisatawanLogin > 0 && in_array($idWisatawanLogin, $idsPenerima, true))
      || ($idWisatawanLogin <= 0 && !empty($idsPenerima));

    if ($cocokUser) {
      if ($untukSemua) {
        $rowKendala['sapaan_tujuan'] = 'Kepada Yth. nama: Semua Wisatawan';
      } else {
        $namaTujuan = [];
        foreach ($idsPenerima as $idP) {
          if (isset($mapNamaWisata[$idP])) {
            $namaTujuan[] = $mapNamaWisata[$idP];
          }
        }
        $namaGabungan = !empty($namaTujuan) ? implode(', ', array_unique($namaTujuan)) : 'Wisatawan Terpilih';
        $rowKendala['sapaan_tujuan'] = 'Kepada Yth. nama: ' . $namaGabungan;
      }
      $daftarKendalaAdmin[] = $rowKendala;
    }
  }
} catch (Throwable $e) {
  $daftarKendalaAdmin = [];
}

$jumlahNotifPengumuman = count($daftarPengumuman) + count($daftarKendalaAdmin);

if ($menu === 'pengumuman') {
  $_SESSION['pengumuman_terbaca_count'] = $jumlahNotifPengumuman;
}

$adaNotifBelumDibaca = ($jumlahNotifPengumuman > 0)
  && ((int)($_SESSION['pengumuman_terbaca_count'] ?? 0) < $jumlahNotifPengumuman);
?>
<!doctype html>
<html lang="id">
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Wisata Arung Jeram</title>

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
    <meta name="supported-color-schemes" content="light dark" />
    <link rel="preload" href="./css/adminlte.css" as="style" />

    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.0/index.css"
      integrity="sha256-5UwXtC6TaPHCAbVQ59waEAqOssHyhn/twyuLRRWszzo="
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
    <link
      rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
      crossorigin="anonymous"
      referrerpolicy="no-referrer"
    />
    <link rel="stylesheet" href="../assets/css/adminlte.css" />

    <style>
      .alert-abu {
        background-color: #e9ecef !important;
        border-color: #ced4da !important;
        color: #495057 !important;
      }

      [data-bs-theme="dark"] .alert-abu {
        background-color: #343a40 !important;
        border-color: #495057 !important;
        color: #dee2e6 !important;
      }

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

      .logo-sidebar-putih {
        width: 150px;
        height: 46px;
        display: block;
        margin: 0 auto;
        color: #ffffff;
      }

      .menu-pengumuman-hitam {
        background-color: #000000 !important;
        color: #ffffff !important;
        border-radius: 0.375rem;
      }
      .menu-pengumuman-hitam:hover {
        background-color: #1a1a1a !important;
        color: #ffffff !important;
      }
      .btn-strip-menu {
        display: inline-flex;
        align-items: center;
        justify-content: center;
      }

      .hero-arum-jeram {
        position: relative;
        width: 100%;
        min-height: 54vh;
        border-radius: 0.5rem;
        overflow: hidden;
        background-color: #1c242b;
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 2.75rem 1.75rem;
      }
      .hero-arum-jeram-bg {
        position: absolute;
        inset: 0;
        background-image: url('<?php echo htmlspecialchars($imgBanner, ENT_QUOTES, 'UTF-8'); ?>');
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
        filter: contrast(0.96) saturate(0.9);
        transform-origin: center center;
        animation: gerakBannerKeren 18s ease-in-out infinite alternate;
        will-change: transform;
        z-index: 0;
      }
      .hero-arum-jeram-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(rgba(22, 28, 34, 0.56), rgba(14, 19, 24, 0.68));
        z-index: 1;
      }
      @keyframes gerakBannerKeren {
        0% {
          transform: scale(1) translate3d(0%, 0%, 0);
        }
        50% {
          transform: scale(1.08) translate3d(-1.5%, -1%, 0);
        }
        100% {
          transform: scale(1.12) translate3d(1.5%, 1%, 0);
        }
      }
      @media (prefers-reduced-motion: reduce) {
        .hero-arum-jeram-bg {
          animation: none;
        }
      }

      .hero-arum-jeram-content {
        position: relative;
        z-index: 2;
        max-width: 820px;
        color: #ffffff;
      }
      .hero-arum-jeram-title {
        font-size: clamp(1.85rem, 4vw, 3rem);
        font-weight: 800;
        line-height: 1.2;
        margin-bottom: 0.65rem;
        text-shadow: 0 2px 12px rgba(0, 0, 0, 0.55);
      }
      .hero-arum-jeram-lead {
        font-size: clamp(1.1rem, 2.2vw, 1.55rem);
        font-weight: 600;
        line-height: 1.35;
        margin-bottom: 0.75rem;
        color: #ffffff;
        text-shadow: 0 2px 10px rgba(0, 0, 0, 0.55);
      }
      .hero-arum-jeram-subtitle {
        font-size: clamp(0.98rem, 1.7vw, 1.18rem);
        font-weight: 400;
        line-height: 1.65;
        margin-bottom: 0;
        color: #f8f9fa;
        text-shadow: 0 2px 8px rgba(0, 0, 0, 0.55);
      }

      .blok-fitur-arum-jeram {
        margin-top: 1.5rem;
        padding: 1.5rem;
        border-radius: 0.5rem;
        background-color: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
      }
      .blok-fitur-arum-jeram::after {
        content: "";
        display: table;
        clear: both;
      }
      .blok-fitur-arum-jeram h2 {
        font-size: 1.4rem;
        font-weight: 700;
        margin-bottom: 0.9rem;
      }
      .blok-fitur-arum-jeram p {
        font-size: 1rem;
        line-height: 1.75;
        margin-bottom: 0.9rem;
        text-align: justify;
      }
      .blok-fitur-arum-jeram p:last-child {
        margin-bottom: 0;
      }
      .foto-samping-arum-jeram {
        float: right;
        width: 48%;
        height: auto;
        max-height: 440px;
        object-fit: cover;
        object-position: center;
        border-radius: 0.5rem;
        margin: 0.25rem 0 1rem 1.5rem;
        display: block;
      }
      @media (max-width: 991.98px) {
        .foto-samping-arum-jeram {
          float: none;
          width: 100%;
          max-height: 320px;
          margin: 0 0 1rem 0;
        }
      }

      .maps-section-card {
        margin-top: 1.5rem;
        padding: 1.5rem;
        border-radius: 0.5rem;
        background-color: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
      }
      .maps-iframe-wrapper {
        position: relative;
        width: 100%;
        height: 340px;
        border-radius: 0.5rem;
        overflow: hidden;
        border: 1px solid var(--bs-border-color);
      }
      .maps-iframe-wrapper iframe {
        width: 100%;
        height: 100%;
        border: 0;
        display: block;
      }

      .paket-grid-penuh {
        width: 100%;
        margin-left: 0;
        margin-right: 0;
      }
      .card-paket-hijau,
      .card-paket-biru,
      .card-paket-merah {
        min-height: 540px;
        border-radius: 0;
      }
      .card-paket-hijau .card-header,
      .btn-booking-hijau,
      .card-header-hijau {
        background-color: #198754 !important;
        color: #ffffff !important;
        border-radius: 0 !important;
      }
      .card-paket-biru .card-header,
      .btn-booking-biru,
      .card-header-biru {
        background-color: #0d6efd !important;
        color: #ffffff !important;
        border-radius: 0 !important;
      }
      .card-paket-merah .card-header,
      .btn-booking-merah,
      .card-header-merah {
        background-color: #dc3545 !important;
        color: #ffffff !important;
        border-radius: 0 !important;
      }
      .photo-paket-hijau,
      .photo-paket-biru,
      .photo-paket-merah {
        width: 100%;
        height: 280px;
        object-fit: cover;
        border-radius: 0 !important;
        display: block;
      }
      .paket-detail-list {
        list-style: none;
        padding: 0;
        margin: 0.75rem 0 0 0;
      }
      .paket-detail-item {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        padding: 0.55rem 0.5rem;
        border-bottom: 1px solid var(--bs-border-color-translucent);
        font-size: 0.92rem;
        color: var(--bs-body-color);
        text-align: center;
      }
      .paket-detail-item:last-child {
        border-bottom: none;
      }

      .form-booking {
        transition: none !important;
      }

      .qris-scan-img {
        max-width: 220px;
        width: 100%;
        height: auto;
        border: 1px solid var(--bs-border-color);
        border-radius: 0.5rem;
        padding: 0.4rem;
        background: #ffffff;
        margin-bottom: 0.75rem;
        display: inline-block;
      }
      .btn-kirim-hijau {
        background-color: #198754 !important;
        border-color: #198754 !important;
        color: #ffffff !important;
        font-weight: 600;
      }
      .btn-kirim-hijau:hover {
        background-color: #157347 !important;
        border-color: #146c43 !important;
      }

      .pengumuman-wrapper-card {
        background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 0.75rem;
        padding: 1.5rem;
      }
      .pengumuman-item-box {
        border: 1px solid var(--bs-border-color);
        border-radius: 0.65rem;
        background: var(--bs-body-bg);
        padding: 1.25rem;
      }
      .pengumuman-status-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.85rem 1rem;
        border-radius: 0.5rem;
        border: 1px solid #b7e4c7;
        background-color: #f4fbf6;
        margin-bottom: 1.25rem;
      }
      .pengumuman-status-banner.status-ditolak {
        border-color: #f5c2c7;
        background-color: #fff5f5;
      }
      .pengumuman-status-banner.status-menunggu {
        border-color: #ffe69c;
        background-color: #fffdf5;
      }
      .pengumuman-section-title {
        font-size: 0.95rem;
        font-weight: 700;
        margin-bottom: 0.65rem;
        color: var(--bs-emphasis-color);
      }

      .pengumuman-identitas-header {
        display: flex;
        justify-content: flex-start;
        gap: 2.5rem;
        padding-bottom: 0.35rem;
        font-size: 0.86rem;
        font-weight: 700;
        color: var(--bs-body-color);
      }
      .pengumuman-identitas-row {
        display: flex;
        justify-content: flex-start;
        gap: 2.5rem;
        padding: 0.35rem 0;
        font-size: 0.88rem;
        font-weight: 400;
        color: var(--bs-body-color);
      }
      .pengumuman-identitas-label {
        min-width: 7.5rem;
        font-weight: 400;
        color: var(--bs-secondary-color);
      }
      .pengumuman-identitas-val {
        font-weight: 400;
        color: var(--bs-body-color);
      }

      .pengumuman-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.75rem;
        margin-bottom: 0.75rem;
      }
      @media (max-width: 575.98px) {
        .pengumuman-grid-2 {
          grid-template-columns: 1fr;
        }
      }
      .pengumuman-mini-box {
        border: 1px solid var(--bs-border-color-translucent);
        border-radius: 0.5rem;
        padding: 0.65rem 0.8rem;
        background-color: var(--bs-tertiary-bg);
      }
      .pengumuman-mini-label {
        font-size: 0.75rem;
        color: var(--bs-secondary-color);
        margin-bottom: 0.2rem;
      }
      .pengumuman-mini-val {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--bs-emphasis-color);
      }

      .pengumuman-icon-list {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
        margin-top: 0.35rem;
        margin-bottom: 0.5rem;
      }
      .pengumuman-icon-row {
        display: flex;
        align-items: center;
        gap: 0.85rem;
      }
      .pengumuman-icon-badge {
        width: 28px;
        height: 28px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: var(--bs-secondary-color);
        font-size: 1.25rem;
        flex-shrink: 0;
      }
      .pengumuman-icon-label {
        font-size: 0.82rem;
        color: var(--bs-secondary-color);
        line-height: 1.2;
      }
      .pengumuman-icon-value {
        font-size: 1rem;
        font-weight: 600;
        color: var(--bs-emphasis-color);
        line-height: 1.35;
      }

      .pengumuman-rules-list {
        list-style: none;
        padding-left: 0;
        margin-bottom: 0;
      }
      .pengumuman-rules-list li {
        display: flex;
        gap: 0.6rem;
        font-size: 0.86rem;
        padding: 0.25rem 0;
        color: var(--bs-body-color);
      }
      .pengumuman-rules-num {
        font-weight: 700;
        color: var(--bs-secondary-color);
        min-width: 1.35rem;
      }
      .pengumuman-catatan-box {
        border: 1px solid var(--bs-border-color);
        background-color: var(--bs-tertiary-bg);
        border-radius: 0.5rem;
        padding: 0.75rem 0.95rem;
        margin-top: 0.75rem;
      }
      .pengumuman-reminder-box {
        border: 1px solid #ffd8a8;
        background-color: #fff9db;
        border-radius: 0.5rem;
        padding: 0.9rem 1rem;
        margin-top: 1rem;
      }

      .wa-admin-link {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        text-decoration: none;
        font-weight: 600;
        color: #198754;
      }
      .wa-admin-link:hover {
        color: #146c43;
        text-decoration: underline;
      }
      .wa-admin-icon {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background-color: #25d366;
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.95rem;
        flex-shrink: 0;
      }
      .lokasi-pin-link {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        text-decoration: none;
        font-weight: 600;
        color: var(--bs-body-color);
      }
      .lokasi-pin-link:hover {
        color: #dc3545;
      }
      .lokasi-pin-merah {
        color: #dc3545;
        font-size: 1.15rem;
        line-height: 1;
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
                class="nav-link btn btn-link border-0 btn-strip-menu"
                id="sidebar-toggle-btn"
                aria-label="Buka atau tutup sidebar"
              >
                <i class="bi bi-list fs-4"></i>
              </button>
            </li>
          </ul>

          <ul class="navbar-nav ms-auto">
            <?php if ($menu !== 'pengumuman' && $adaNotifBelumDibaca) : ?>
              <li class="nav-item me-2 d-flex align-items-center">
                <a
                  href="index.php?menu=pengumuman"
                  class="btn btn-sm btn-warning text-dark fw-semibold"
                >
                  <i class="bi bi-megaphone-fill me-1"></i>
                  Pengumuman (<?php echo (int)$jumlahNotifPengumuman; ?>)
                </a>
              </li>
            <?php endif; ?>

            <li class="nav-item">
              <a
                class="nav-link"
                href="#"
                data-lte-toggle="fullscreen"
                aria-label="Toggle fullscreen"
              >
                <i data-lte-icon="maximize" class="bi bi-arrows-fullscreen"></i>
                <i data-lte-icon="minimize" class="bi bi-fullscreen-exit d-none"></i>
              </a>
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
        <div class="sidebar-brand py-3">
          <a href="index.php?menu=home" class="brand-link justify-content-center" aria-label="Home">
            <svg
              class="logo-sidebar-putih"
              viewBox="0 0 240 72"
              fill="none"
              xmlns="http://www.w3.org/2000/svg"
              aria-hidden="true"
            >
              <path
                d="M54 11C57.5 11 60 13.5 60 17C60 20.5 57.5 23 54 23C50.5 23 48 20.5 48 17C48 13.5 50.5 11 54 11Z"
                fill="currentColor"
              />
              <path
                d="M46 25L61 27L67 39L57 42L53 34L44 43L37 37L46 25Z"
                fill="currentColor"
              />
              <path
                d="M32 23C35 23 37.2 25.2 37.2 28.2C37.2 31.2 35 33.4 32 33.4C29 33.4 26.8 31.2 26.8 28.2C26.8 25.2 29 23 32 23Z"
                fill="currentColor"
              />
              <path
                d="M25 35L38 37L42 47L33 49L30 42L22 49L16 44L25 35Z"
                fill="currentColor"
              />
              <path
                d="M62 20L76 9C79 7 82 10 80 13L66 25L62 20Z"
                fill="currentColor"
              />
              <path
                d="M42 29L22 14C19 12 17 15 19 18L38 33L42 29Z"
                fill="currentColor"
              />
              <path
                d="M12 57C24 44 45 36 69 36C74 36 77 38 78 41C61 42 43 49 27 61L12 57Z"
                fill="currentColor"
              />
              <circle cx="72" cy="45" r="2.2" fill="currentColor" />
              <circle cx="66" cy="48" r="1.7" fill="currentColor" />
              <circle cx="77" cy="49" r="1.6" fill="currentColor" />
              <text
                x="85"
                y="49"
                fill="currentColor"
                font-family="system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif"
                font-size="25"
                font-weight="800"
                letter-spacing="-0.5"
              >arungjeram</text>
            </svg>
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
                <a href="index.php?menu=home" class="nav-link <?php echo ($menu === 'home') ? 'active' : ''; ?>">
                  <i class="nav-icon bi bi-house-door"></i>
                  <p>HOME</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="index.php?menu=paket" class="nav-link <?php echo ($menu === 'paket' || $menu === 'form_booking') ? 'active' : ''; ?>">
                  <i class="nav-icon bi bi-map"></i>
                  <p>PAKET WISATA</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="index.php?menu=pengumuman" class="nav-link <?php echo ($menu === 'pengumuman') ? 'active' : ''; ?>">
                  <i class="nav-icon bi bi-megaphone"></i>
                  <p>
                    PENGUMUMAN
                    <?php if ($menu !== 'pengumuman' && $adaNotifBelumDibaca) : ?>
                      <span class="badge text-bg-warning text-dark float-end"><?php echo $jumlahNotifPengumuman; ?></span>
                    <?php endif; ?>
                  </p>
                </a>
              </li>
              <li class="nav-item mt-2">
                <a href="../logout.php" class="nav-link text-danger">
                  <i class="nav-icon bi bi-box-arrow-right"></i>
                  <p>LOG OUT</p>
                </a>
              </li>
            </ul>
          </nav>
        </div>
      </aside>

      <main class="app-main">
        <div class="app-content pt-3">
          <div class="container-fluid px-2 px-md-3">
            <?php if (!empty($pesan) && is_array($pesan)) :
              $tipeAlert = (($pesan['type'] ?? 'info') === 'info') ? 'abu' : htmlspecialchars($pesan['type'] ?? 'info');
            ?>
              <div class="alert alert-<?php echo $tipeAlert; ?> alert-dismissible fade show mb-3" role="alert">
                <?php echo htmlspecialchars($pesan['text'] ?? ''); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
              </div>
            <?php endif; ?>

            <?php if ($menu !== 'pengumuman' && $adaNotifBelumDibaca) : ?>
              <div class="alert alert-warning d-flex align-items-center justify-content-between mb-3" role="alert">
                <div>
                  <i class="bi bi-bell-fill me-2"></i>
                  Ada <strong><?php echo $jumlahNotifPengumuman; ?> pengumuman</strong> terbaru untuk Anda.
                </div>
                <a href="index.php?menu=pengumuman" class="btn btn-sm btn-dark">Lihat Pengumuman</a>
              </div>
            <?php endif; ?>

            <?php if ($menu === 'home') { ?>
              <section class="hero-arum-jeram shadow-sm" aria-label="Banner Arum Jeram">
                <div class="hero-arum-jeram-bg" aria-hidden="true"></div>
                <div class="hero-arum-jeram-overlay" aria-hidden="true"></div>
                <div class="hero-arum-jeram-content">
                  <h1 class="hero-arum-jeram-title">Selamat Datang di Wisata Arung Jeram</h1>
                  <p class="hero-arum-jeram-lead">Rasakan Sensasi Petualangan yang Tak Terlupakan!</p>
                  <p class="hero-arum-jeram-subtitle">Nikmati keseruan menyusuri derasnya aliran sungai, tantang adrenalin Anda, dan ciptakan momen kebersamaan yang penuh kesan bersama keluarga maupun teman.</p>
                </div>
              </section>

              <div class="blok-fitur-arum-jeram shadow-sm">
                <h2>Wisata Arung Jeram</h2>
                <img
                  src="<?php echo htmlspecialchars($imgPerahu, ENT_QUOTES, 'UTF-8'); ?>"
                  alt="Kegiatan Arung Jeram Perahu Oranye"
                  class="foto-samping-arum-jeram"
                />
                <p>Arung jeram merupakan kegiatan olahraga sekaligus wisata petualangan yang dilakukan dengan menyusuri aliran sungai menggunakan perahu karet. Kegiatan ini biasanya dilakukan oleh beberapa orang dalam satu perahu dengan menggunakan dayung untuk mengarahkan dan mengendalikan perahu selama perjalanan. Dalam pelaksanaannya, peserta akan didampingi oleh seorang pemandu yang memiliki pengalaman dan pengetahuan mengenai kondisi sungai. Arung jeram tidak hanya memberikan pengalaman menghadapi derasnya arus sungai, tetapi juga mengajarkan pentingnya kerja sama, kekompakan, keberanian, dan komunikasi antarpeserta. Setiap anggota harus saling membantu dan mengikuti arahan pemandu agar perahu dapat melewati jalur sungai dengan baik. Oleh karena itu, arung jeram menjadi salah satu pilihan wisata yang cocok bagi orang-orang yang ingin menikmati petualangan sekaligus mempererat kebersamaan.</p>
              </div>

              <div class="blok-fitur-arum-jeram shadow-sm">
                <h2>Sejarah Arung Jeram di Indonesia</h2>
                <img
                  src="<?php echo htmlspecialchars($imgPeralatan, ENT_QUOTES, 'UTF-8'); ?>"
                  alt="Peralatan Arung Jeram Perahu Merah"
                  class="foto-samping-arum-jeram"
                />
                <p>Arung jeram merupakan salah satu olahraga air sekaligus kegiatan wisata petualangan yang dilakukan dengan menyusuri aliran sungai menggunakan perahu karet. Kegiatan ini memanfaatkan arus sungai, terutama sungai yang memiliki jeram atau aliran air deras. Di Indonesia, sejarah perkembangan arung jeram mulai dikenal sekitar tahun 1970-an. Pada awalnya, kegiatan ini banyak dilakukan oleh kelompok pecinta alam sebagai bentuk petualangan dan penjelajahan alam. Beberapa kelompok yang turut memperkenalkan kegiatan ini adalah WANADRI dari Bandung dan MAPALA UI dari Jakarta. Pada masa tersebut, arung jeram lebih dikenal dengan sebutan Olahraga Arus Deras (ORAD).</p>
                <p>Seiring berjalannya waktu, kegiatan arung jeram mulai berkembang dan semakin diminati oleh masyarakat. Pada tahun 1975, kegiatan ini mulai dikenal melalui penyelenggaraan Citarum Rally serta berbagai ekspedisi menyusuri sungai-sungai besar di Indonesia. Perkembangan tersebut membuat arung jeram tidak lagi hanya dilakukan oleh kelompok pecinta alam, tetapi mulai menarik perhatian berbagai kalangan. Peralatan yang digunakan juga mengalami perubahan, dari peralatan sederhana menjadi perahu karet khusus yang lebih sesuai untuk kegiatan mengarungi sungai.</p>
                <p>Perkembangan arung jeram di Indonesia semakin terlihat pada tahun 1994 ketika Kejuaraan Nasional Arung Jeram diselenggarakan di Sungai Ayung, Ubud, Bali. Kegiatan tersebut menjadi salah satu langkah penting dalam memperkenalkan arung jeram sebagai olahraga yang memiliki aturan dan standar perlombaan. Selanjutnya, pada tanggal 31 Maret 1996, dibentuk Federasi Arung Jeram Indonesia (FAJI) sebagai organisasi yang menaungi kegiatan arung jeram di Indonesia. Organisasi ini dibentuk untuk mengembangkan olahraga arung jeram, membina para atlet, serta meningkatkan kualitas penyelenggaraan kegiatan arung jeram di berbagai daerah.</p>
                <p>Hingga saat ini, arung jeram telah berkembang menjadi salah satu wisata petualangan yang cukup populer di Indonesia. Banyak daerah mulai memanfaatkan potensi sungai sebagai tempat wisata yang dapat menarik pengunjung, baik dari dalam maupun luar negeri. Beberapa lokasi arung jeram yang terkenal di Indonesia antara lain Sungai Ayung di Bali, Sungai Citarik di Jawa Barat, Sungai Elo dan Sungai Progo di Jawa Tengah, serta Sungai Alas di Aceh. Selain memberikan pengalaman petualangan, wisata arung jeram juga memberikan manfaat bagi masyarakat sekitar, seperti membuka lapangan pekerjaan sebagai pemandu wisata, petugas operasional, dan pengelola perlengkapan.</p>
              </div>

              <div class="blok-fitur-arum-jeram shadow-sm">
                <h2>Keindahan Alam dan Sungai</h2>
                <img
                  src="<?php echo htmlspecialchars($imgKeindahan, ENT_QUOTES, 'UTF-8'); ?>"
                  alt="Keindahan Alam dan Sungai"
                  class="foto-samping-arum-jeram"
                />
                <p>Keindahan alam dan sungai merupakan salah satu daya tarik utama dalam kegiatan wisata arung jeram. Selain menawarkan aktivitas petualangan yang menyenangkan, arung jeram juga memberikan kesempatan kepada wisatawan untuk menikmati pemandangan alam secara langsung dari sepanjang aliran sungai. Lingkungan alam yang masih asri, pepohonan yang tumbuh di sekitar sungai, bebatuan alami, serta perbukitan yang mengelilingi kawasan sungai menciptakan suasana yang indah dan memberikan kesan tersendiri bagi setiap pengunjung.</p>
                <p>Selama melakukan perjalanan menyusuri sungai, wisatawan dapat melihat berbagai keindahan alam yang mungkin jarang ditemukan dalam kehidupan sehari-hari. Aliran air sungai yang mengalir di antara bebatuan, suara gemericik air, serta udara segar dari lingkungan sekitar memberikan suasana yang lebih tenang dan menyegarkan. Pemandangan tersebut menjadi bagian dari pengalaman wisata yang membuat kegiatan arung jeram tidak hanya berfokus pada tantangan, tetapi juga pada keindahan alam yang dapat dinikmati sepanjang perjalanan.</p>
                <p>Selain itu, sungai memiliki karakteristik yang berbeda-beda, mulai dari aliran air yang tenang, sungai dengan bebatuan besar, hingga bagian sungai yang memiliki arus cukup deras. Perbedaan kondisi tersebut menjadikan setiap perjalanan arung jeram memiliki pemandangan dan pengalaman yang beragam. Oleh karena itu, menjaga kebersihan sungai dan kelestarian lingkungan merupakan hal penting agar keindahan alam tetap terpelihara serta dapat dinikmati oleh generasi berikutnya.</p>
                <p>Melalui wisata arung jeram, pengunjung tidak hanya mendapatkan pengalaman berpetualang, tetapi juga dapat mengenal lebih dekat kekayaan alam Indonesia. Keindahan sungai dan lingkungan sekitarnya menjadi salah satu alasan mengapa wisata arung jeram menarik untuk dikunjungi bersama keluarga, teman, maupun kelompok lainnya.</p>
              </div>

              <div class="blok-fitur-arum-jeram shadow-sm">
                <h2>Sensasi dan Pengalaman Arung Jeram</h2>
                <img
                  src="<?php echo htmlspecialchars($imgSensasi, ENT_QUOTES, 'UTF-8'); ?>"
                  alt="Sensasi dan Pengalaman Arung Jeram"
                  class="foto-samping-arum-jeram"
                />
                <p>Arung jeram merupakan salah satu kegiatan wisata petualangan yang menawarkan pengalaman berbeda dari jenis wisata lainnya. Kegiatan ini dilakukan dengan menyusuri aliran sungai menggunakan perahu karet yang dirancang untuk menghadapi berbagai kondisi air. Setiap peserta akan merasakan pengalaman yang penuh tantangan, mulai dari mengikuti aliran sungai yang tenang hingga melewati bagian sungai yang memiliki arus deras dan gelombang air. Perubahan kondisi sungai tersebut menciptakan sensasi petualangan yang menarik dan memberikan kesan tersendiri bagi para peserta.</p>
                <p>Sebelum kegiatan dimulai, setiap peserta akan mendapatkan pengarahan dari pemandu mengenai cara menggunakan perlengkapan keselamatan, posisi duduk yang benar, teknik memegang dan mengayuh dayung, serta perintah yang harus diperhatikan selama perjalanan. Arahan tersebut sangat penting agar seluruh peserta memahami tugas masing-masing dan dapat mengikuti kegiatan dengan baik. Selama menyusuri sungai, peserta harus memperhatikan instruksi pemandu serta bekerja sama dengan anggota kelompok lainnya.</p>
                <p>Salah satu pengalaman paling menarik dalam kegiatan arung jeram adalah ketika perahu mulai melewati jeram atau bagian sungai yang memiliki arus cukup deras. Pada saat tersebut, peserta akan merasakan guncangan perahu, percikan air, dan tantangan dalam menjaga keseimbangan. Setiap peserta perlu mengikuti arahan pemandu dan mengayuh dayung secara bersama-sama agar perahu dapat melewati rintangan dengan baik. Pengalaman tersebut dapat menumbuhkan rasa keberanian, kekompakan, dan kepercayaan satu sama lain.</p>
                <p>Tidak hanya menghadirkan tantangan, arung jeram juga memberikan kesempatan untuk menikmati kebersamaan. Selama perjalanan, peserta dapat saling membantu, berkomunikasi, bercanda, dan menikmati suasana alam di sekitar sungai. Hal inilah yang menjadikan arung jeram sebagai kegiatan yang cocok dilakukan bersama teman, keluarga, komunitas, maupun kelompok organisasi. Setelah menyelesaikan perjalanan, peserta akan mendapatkan pengalaman baru yang menyenangkan dan menjadi kenangan tersendiri.</p>
              </div>

              <div class="blok-fitur-arum-jeram shadow-sm">
                <h2>Manfaat Kegiatan Arung Jeram</h2>
                <img
                  src="<?php echo htmlspecialchars($imgManfaat, ENT_QUOTES, 'UTF-8'); ?>"
                  alt="Manfaat Kegiatan Arung Jeram"
                  class="foto-samping-arum-jeram"
                />
                <p>Kegiatan arung jeram tidak hanya memberikan hiburan dan kesenangan, tetapi juga memiliki berbagai manfaat bagi para pesertanya. Aktivitas ini menggabungkan unsur olahraga, petualangan, kerja sama, dan interaksi dengan alam. Selama mengikuti kegiatan, peserta akan melakukan berbagai aktivitas fisik dan menghadapi situasi yang membutuhkan konsentrasi serta koordinasi dengan anggota kelompok lainnya. Oleh karena itu, arung jeram dapat menjadi salah satu pilihan kegiatan wisata yang memberikan pengalaman sekaligus manfaat positif.</p>
                <p>Salah satu manfaat utama arung jeram adalah melatih kerja sama tim. Dalam satu perahu karet, setiap peserta memiliki peran untuk membantu menggerakkan perahu dengan menggunakan dayung. Agar perahu dapat bergerak sesuai arah yang diinginkan, seluruh peserta harus mengikuti arahan pemandu dan mengayuh secara terkoordinasi. Melalui kegiatan tersebut, peserta dapat belajar mengenai pentingnya komunikasi, kebersamaan, saling membantu, dan tanggung jawab dalam sebuah kelompok.</p>
                <p>Selain melatih kerja sama, arung jeram juga dapat membantu meningkatkan keberanian dan rasa percaya diri. Ketika menghadapi aliran sungai yang cukup deras atau melewati jeram, peserta dituntut untuk tetap tenang, memperhatikan arahan, dan tidak mudah panik. Pengalaman tersebut dapat membantu seseorang belajar menghadapi tantangan dengan lebih percaya diri. Peserta juga dapat melatih kemampuan dalam mengambil keputusan dan menjaga konsentrasi selama kegiatan berlangsung.</p>
                <p>Dari segi kebugaran tubuh, arung jeram melibatkan aktivitas fisik seperti mengayuh dayung, menjaga keseimbangan, dan menggerakkan beberapa bagian tubuh. Aktivitas tersebut dapat membantu melatih kekuatan otot dan daya tahan tubuh sesuai dengan intensitas kegiatan. Meskipun demikian, peserta tetap perlu memperhatikan kondisi fisik masing-masing serta mengikuti petunjuk keselamatan yang diberikan oleh pemandu.</p>
                <p>Manfaat lainnya adalah memberikan kesempatan kepada peserta untuk menikmati alam terbuka dan mengurangi kejenuhan dari rutinitas sehari-hari. Suasana sungai yang dikelilingi pepohonan, udara segar, serta pengalaman beraktivitas di lingkungan alam dapat memberikan suasana yang menyenangkan. Kegiatan ini juga dapat mempererat hubungan sosial karena peserta menghabiskan waktu bersama, saling berkomunikasi, dan membangun pengalaman baru.</p>
                <p>Dengan berbagai manfaat tersebut, arung jeram dapat menjadi pilihan wisata yang tidak hanya menyenangkan, tetapi juga memberikan nilai positif bagi kehidupan sehari-hari. Melalui kegiatan ini, peserta dapat memperoleh pengalaman petualangan, meningkatkan kebugaran, melatih keberanian, serta membangun rasa kebersamaan dengan orang lain.</p>
              </div>

              <div class="maps-section-card shadow-sm" id="lokasi-home">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                  <h2 class="h5 fw-bold mb-0 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-geo-alt-fill text-danger"></i>
                    <span>Lokasi (Purbalingga, Jawa Tengah)</span>
                  </h2>
                  <div class="d-flex flex-wrap gap-2">
                    <a
                      href="<?php echo htmlspecialchars($mapsExternalUrl, ENT_QUOTES, 'UTF-8'); ?>"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="btn btn-sm btn-outline-danger"
                    >
                      <i class="bi bi-box-arrow-up-right me-1"></i>Buka di Google Maps
                    </a>
                  </div>
                </div>
                <div class="maps-iframe-wrapper">
                  <iframe
                    id="iframeMapsWisata"
                    src="<?php echo htmlspecialchars($mapsEmbedUrl, ENT_QUOTES, 'UTF-8'); ?>"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    title="Lokasi Google Maps Wisata Arung Jeram Purbalingga"
                  ></iframe>
                </div>
              </div>

            <?php } elseif ($menu === 'paket') { ?>
              <div class="mb-4 w-100">
                <h2 class="mb-3 text-center">Pilih Paket Arung Jeram Anda</h2>
                <?php if (empty($paketData)) : ?>
                  <div class="alert alert-warning text-center">
                    Data paket wisata belum tersedia di database.
                  </div>
                <?php else : ?>
                  <div class="row row-cols-1 row-cols-md-3 g-3 paket-grid-penuh">
                    <?php foreach ($paketData as $paket) :
                      $warna = htmlspecialchars($paket['warna'] ?? 'hijau');
                      $fotoPaket = resolveFotoPaket($paket, $imgPerahu);
                      $daftarFasilitas = pecahFasilitasKeBawah($paket['fasilitas'] ?? '');
                      $labelRekomendasi = tentukanRekomendasiPaket($paket);
                      $idPaketItem = (int)$paket['id_paket'];
                    ?>
                      <div class="col p-1">
                        <div class="card h-100 shadow-sm card-paket-<?php echo $warna; ?>">
                          <div class="card-header text-center text-white py-3">
                            <h5 class="card-title mb-1 fw-bold"><?php echo htmlspecialchars($paket['nama_paket']); ?> (<?php echo htmlspecialchars($paket['jarak']); ?> Km)</h5>
                            <p class="card-text mb-0 small">Durasi: <?php echo htmlspecialchars($paket['durasi']); ?> Jam</p>
                          </div>
                          <img src="<?php echo htmlspecialchars($fotoPaket, ENT_QUOTES, 'UTF-8'); ?>" class="card-img-top photo-paket-<?php echo $warna; ?>" alt="<?php echo htmlspecialchars($paket['nama_paket']); ?>">
                          <div class="card-body d-flex flex-column justify-content-between py-4 px-3">
                            <div>
                              <div class="text-center mb-2">
                                <span class="badge text-bg-light border text-dark">
                                  <i class="fa-solid fa-thumbs-up me-1 text-<?php echo $warna; ?>"></i>
                                  <?php echo htmlspecialchars($labelRekomendasi, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                              </div>
                              <p class="card-text text-center fw-bold fs-4 text-<?php echo $warna; ?> mb-1">Rp. <?php echo number_format((float)$paket['harga'], 0, ',', '.'); ?></p>
                              <p class="card-text text-center small text-muted mb-3">Per Orang</p>

                              <ul class="paket-detail-list">
                                <li class="paket-detail-item">
                                  <i class="fa-solid fa-users text-secondary" aria-hidden="true"></i>
                                  <span>Maksimal <?php echo htmlspecialchars($paket['kuota_max']); ?> Orang</span>
                                </li>
                                <li class="paket-detail-item">
                                  <i class="fa-regular fa-clock text-secondary" aria-hidden="true"></i>
                                  <span>Mulai Pukul <?php echo date('H:i', strtotime($paket['jam_keberangkatan'])); ?> WIB</span>
                                </li>
                                <?php foreach ($daftarFasilitas as $fasItem) : ?>
                                  <li class="paket-detail-item">
                                    <i class="fa-solid fa-check text-success" aria-hidden="true"></i>
                                    <span><?php echo htmlspecialchars($fasItem); ?></span>
                                  </li>
                                <?php endforeach; ?>
                              </ul>
                            </div>
                          </div>
                          <div class="card-footer text-center bg-transparent border-0 p-3">
                            <a
                              href="index.php?menu=form_booking&amp;id_paket=<?php echo $idPaketItem; ?>"
                              class="btn btn-booking-<?php echo $warna; ?> w-100 py-2 text-decoration-none"
                            >
                              <i class="fa-solid fa-calendar-check me-1" aria-hidden="true"></i>
                              Booking Sekarang
                            </a>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>

                <div class="maps-section-card shadow-sm" id="lokasi-paket">
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h3 class="h5 fw-bold mb-0 d-inline-flex align-items-center gap-2">
                      <i class="bi bi-geo-alt-fill text-danger"></i>
                      <span>Lokasi (Purbalingga, Jawa Tengah)</span>
                    </h3>
                    <div class="d-flex flex-wrap gap-2">
                      <a
                        href="<?php echo htmlspecialchars($mapsExternalUrl, ENT_QUOTES, 'UTF-8'); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-sm btn-outline-danger"
                      >
                        <i class="bi bi-box-arrow-up-right me-1"></i>Buka di Google Maps
                      </a>
                    </div>
                  </div>
                  <div class="maps-iframe-wrapper">
                    <iframe
                      id="iframeMapsWisata"
                      src="<?php echo htmlspecialchars($mapsEmbedUrl, ENT_QUOTES, 'UTF-8'); ?>"
                      loading="lazy"
                      referrerpolicy="no-referrer-when-downgrade"
                      title="Lokasi Google Maps Paket Wisata Arung Jeram Purbalingga"
                    ></iframe>
                  </div>
                </div>
              </div>

            <?php } elseif ($menu === 'form_booking') { ?>
              <div class="mb-4 w-100">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                  <h2 class="h4 fw-bold mb-0">Pengisian Formulir Booking</h2>
                  <a href="index.php?menu=paket" class="btn btn-sm btn-outline-secondary">
                    <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>
                    Kembali ke Paket Wisata
                  </a>
                </div>

                <?php if (!$paketDipilih) : ?>
                  <div class="alert alert-warning">
                    Paket wisata tidak ditemukan atau belum dipilih. Silakan pilih paket terlebih dahulu.
                  </div>
                <?php else :
                  $warnaForm = htmlspecialchars($paketDipilih['warna'] ?? 'hijau');
                  $namaPaketForm = htmlspecialchars($paketDipilih['nama_paket'] ?? '');
                  $jarakForm = htmlspecialchars((string)($paketDipilih['jarak'] ?? ''));
                  $hargaForm = htmlspecialchars((string)($paketDipilih['harga'] ?? '0'));
                  $kuotaForm = (int)($paketDipilih['kuota_max'] ?? 0);
                ?>
                  <div id="formulirBookingAktif" class="form-booking">
                    <div class="card shadow-sm">
                      <div id="headerFormulirBooking" class="card-header text-center card-header-<?php echo $warnaForm; ?> text-white py-3">
                        <h5 id="judulFormulirBooking" class="mb-0 fw-bold">
                          Formulir Booking - <?php echo $namaPaketForm; ?><?php echo $jarakForm !== '' ? ' (' . $jarakForm . ' Km)' : ''; ?>
                        </h5>
                      </div>
                      <div class="card-body">
                        <form id="formBookingWisata" action="proses_booking.php" method="POST" enctype="multipart/form-data" autocomplete="off">
                          <div class="row g-4">
                            <div class="col-md-6">
                              <input type="hidden" id="inputIdPaket" name="id_paket" value="<?php echo (int)$paketDipilih['id_paket']; ?>">
                              <input type="hidden" id="inputHargaPerOrang" name="harga_per_orang" value="<?php echo $hargaForm; ?>">

                              <div class="mb-3">
                                <label for="namaLengkapBooking" class="form-label">Nama Lengkap</label>
                                <input type="text" class="form-control" id="namaLengkapBooking" name="nama_lengkap" value="" autocomplete="off" required>
                              </div>
                              <div class="mb-3">
                                <label for="emailBooking" class="form-label">Email</label>
                                <input type="email" class="form-control" id="emailBooking" name="email" value="" autocomplete="off" required>
                              </div>
                              <div class="mb-3">
                                <label for="noTelpBooking" class="form-label">No. Telp</label>
                                <input type="tel" class="form-control" id="noTelpBooking" name="no_telp" value="" autocomplete="off" required>
                              </div>
                              <div class="mb-3">
                                <label for="tanggalWisataBooking" class="form-label">Tanggal Wisata</label>
                                <input type="date" class="form-control" id="tanggalWisataBooking" name="tanggal_wisata" value="" required>
                              </div>
                              <div class="mb-3">
                                <label for="jumlahPesertaBooking" class="form-label">Jumlah Peserta</label>
                                <input
                                  type="number"
                                  class="form-control"
                                  id="jumlahPesertaBooking"
                                  name="jumlah_peserta"
                                  min="1"
                                  <?php echo $kuotaForm > 0 ? 'max="' . $kuotaForm . '"' : ''; ?>
                                  value=""
                                  required
                                >
                              </div>
                              <div class="mb-3">
                                <label for="catatanRiwayatBooking" class="form-label">Catatan Riwayat</label>
                                <textarea class="form-control" id="catatanRiwayatBooking" name="catatan_riwayat" rows="3"></textarea>
                              </div>
                            </div>
                            <div class="col-md-6 text-center d-flex flex-column justify-content-center">
                              <div>
                                <img src="<?php echo htmlspecialchars($imgQris, ENT_QUOTES, 'UTF-8'); ?>" alt="Scan QRIS untuk Pembayaran" class="qris-scan-img">
                                <p class="mb-3">Scan QRIS di atas untuk melakukan pembayaran</p>
                              </div>
                              <div class="mb-3 text-start">
                                <label for="buktiPembayaranBooking" class="form-label">Upload Bukti Pembayaran</label>
                                <input type="file" class="form-control" id="buktiPembayaranBooking" name="bukti_pembayaran" accept="image/*" required>
                              </div>
                              <button type="submit" class="btn btn-kirim btn-kirim-hijau w-100">
                                <i class="fa-solid fa-paper-plane me-1" aria-hidden="true"></i>
                                Kirim
                              </button>
                            </div>
                          </div>
                        </form>
                      </div>
                    </div>
                  </div>
                <?php endif; ?>
              </div>

            <?php } elseif ($menu === 'pengumuman') { ?>
              <div class="pengumuman-wrapper-card shadow-sm">
                <div class="mb-3">
                  <h4 class="mb-0 fw-bold">Pengumuman Wisata</h4>
                  <div class="small text-body-secondary">Informasi reservasi dan kegiatan wisata Anda.</div>
                </div>

                <?php if (!empty($daftarKendalaAdmin)) : ?>
                  <div class="mb-4">
                    <div class="pengumuman-section-title text-danger">
                      <i class="bi bi-exclamation-triangle-fill me-1"></i>Catatan Kendala &amp; Informasi Admin
                    </div>
                    <div class="d-flex flex-column gap-2">
                      <?php foreach ($daftarKendalaAdmin as $kendala) :
                        $idKendalaItem = (int)($kendala['id_pengumuman'] ?? 0);
                        $teksKendala   = $kendala['catatan_kendala'] ?? ($kendala['isi'] ?? '');
                        $waktuKendala  = $kendala['dibuat_pada'] ?? ($kendala['tanggal_post'] ?? '');
                        $sapaanTujuan  = $kendala['sapaan_tujuan'] ?? 'Kepada Yth. nama: Semua Wisatawan';
                        $judulKendala  = $kendala['judul'] ?? 'Pengumuman Admin';
                      ?>
                        <div class="pengumuman-item-box d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                          <div class="flex-grow-1">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
                              <div class="small text-body">
                                <?php echo htmlspecialchars($sapaanTujuan); ?>
                              </div>
                              <?php if ($waktuKendala !== '') : ?>
                                <small class="text-body-secondary"><?php echo htmlspecialchars($waktuKendala); ?></small>
                              <?php endif; ?>
                            </div>
                            <div class="fw-bold mb-1">
                              <?php echo htmlspecialchars($judulKendala); ?>
                            </div>
                            <div class="small" style="white-space: pre-line;"><?php echo htmlspecialchars($teksKendala); ?></div>
                          </div>
                          <form method="POST" class="m-0">
                            <input type="hidden" name="id_pengumuman" value="<?php echo $idKendalaItem; ?>">
                            <input type="hidden" name="aksi_kendala" value="hapus">
                            <button
                              type="submit"
                              class="btn btn-sm btn-outline-danger"
                              onclick="return confirm('Hapus pesan pengumuman ini?');"
                            >
                              <i class="bi bi-trash me-1"></i>Hapus
                            </button>
                          </form>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endif; ?>

                <?php if (empty($daftarPengumuman) && empty($daftarKendalaAdmin)) : ?>
                  <div class="alert alert-abu mb-0">
                    Belum ada pengumuman wisata yang dikirim oleh admin.
                  </div>
                <?php elseif (!empty($daftarPengumuman)) : ?>
                  <div class="d-flex flex-column gap-4">
                    <?php foreach ($daftarPengumuman as $item) :
                      $idItem      = (int)$item['id_reservasi'];
                      $stItem      = strtolower(trim($item['status'] ?? 'menunggu'));
                      $isSetujui   = ($stItem === 'disetujui');
                      $isDitolak   = ($stItem === 'ditolak');
                      $stBayarItem = strtolower(trim($item['status_pembayaran'] ?? 'belum_lunas'));
                      $isLunas     = ($stBayarItem === 'lunas');

                      $namaPemesan = trim($item['nama_lengkap'] ?? '');
                      if ($namaPemesan === '') {
                        $namaPemesan = 'Pemesan ' . $idItem;
                      }
                      $noTelpShow  = trim($item['no_telp'] ?? '');
                      if ($noTelpShow === '') {
                        $noTelpShow = '-';
                      }
                      $catatanShow = trim($item['catatan_riwayat'] ?? '');
                      if ($catatanShow === '') {
                        $catatanShow = '-';
                      }

                      $namaPaket   = $item['nama_paket'] ?? ('Paket ' . (int)($item['id_paket'] ?? 0));
                      $jmlPeserta  = (int)($item['jumlah_peserta'] ?? 0);
                      $tglTampil   = formatTanggalIndo($item['tanggal_wisata'] ?? '');

                      $jamRaw       = !empty($item['jam_keberangkatan']) ? strtotime($item['jam_keberangkatan']) : false;
                      $jamBerangkat = $jamRaw !== false ? date('H.i', $jamRaw) . ' WIB' : '-';
                      $jamDatang    = $jamRaw !== false ? date('H.i', strtotime('-30 minutes', $jamRaw)) . ' WIB' : '-';

                      $durasiShow  = !empty($item['durasi']) ? htmlspecialchars((string)$item['durasi']) . ' Jam' : '-';
                      $pemanduNama = trim($item['pemandu_nama'] ?? '');
                      $pemanduShow = $pemanduNama !== '' ? $pemanduNama : 'Belum ditugaskan';

                      $hargaSatuan = (float)($item['harga'] ?? 0);
                      $totalBayar  = $hargaSatuan * $jmlPeserta;

                      $rawRules = !empty(trim($item['peraturan_wisata'] ?? ''))
                        ? trim($item['peraturan_wisata'])
                        : $peraturanDefault;
                      $linesRules = preg_split('/\r\n|\r|\n/', $rawRules);
                      $parsedRules = [];
                      foreach ($linesRules as $lineText) {
                        $cleanLine = trim((string)$lineText);
                        if ($cleanLine === '') {
                          continue;
                        }
                        if (preg_match('/^(\d+)[.)]\s*(.+)$/', $cleanLine, $mRule)) {
                          $parsedRules[] = ['no' => $mRule[1] . '.', 'text' => $mRule[2]];
                        } else {
                          $parsedRules[] = ['no' => (string)(count($parsedRules) + 1) . '.', 'text' => $cleanLine];
                        }
                      }

                      $catatanAdminWisata = trim($item['catatan_admin'] ?? '');
                      $bannerClass = $isSetujui ? '' : ($isDitolak ? 'status-ditolak' : 'status-menunggu');
                    ?>
                      <div class="pengumuman-item-box">
                        <div class="pengumuman-status-banner <?php echo $bannerClass; ?>">
                          <div class="d-flex align-items-center gap-3">
                            <div
                              class="d-flex align-items-center justify-content-center rounded-circle <?php echo $isSetujui ? 'bg-success-subtle text-success' : ($isDitolak ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning-emphasis'); ?>"
                              style="width: 38px; height: 38px; flex-shrink: 0;"
                            >
                              <i class="bi <?php echo $isSetujui ? 'bi-bell-fill' : ($isDitolak ? 'bi-x-circle-fill' : 'bi-hourglass-split'); ?>"></i>
                            </div>
                            <div>
                              <?php if ($isSetujui) : ?>
                                <div class="fw-bold text-success">Reservasi Anda Telah Disetujui</div>
                              <?php elseif ($isDitolak) : ?>
                                <div class="fw-bold text-danger">Reservasi Tidak Disetujui (Ditolak)</div>
                              <?php else : ?>
                                <div class="fw-bold text-warning-emphasis">Reservasi Sedang Menunggu Konfirmasi</div>
                              <?php endif; ?>
                              <div class="small text-body-secondary">Pemberitahuan resmi dari Admin Wisata</div>
                            </div>
                          </div>

                          <div class="d-flex align-items-center gap-2">
                            <span class="badge <?php echo $isSetujui ? 'bg-success-subtle text-success border border-success-subtle' : ($isDitolak ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'); ?> px-3 py-2">
                              <?php echo strtoupper(htmlspecialchars($stItem)); ?>
                            </span>
                          </div>
                        </div>

                        <?php if ($isDitolak && !empty($item['alasan_penolakan'])) : ?>
                          <div class="alert alert-danger py-2 px-3 small mb-3">
                            <strong>Catatan Penolakan:</strong> <?php echo htmlspecialchars($item['alasan_penolakan']); ?>
                          </div>
                        <?php endif; ?>

                        <div class="mb-3">
                          <div class="pengumuman-section-title">A. Identitas Wisatawan</div>
                          <div class="pengumuman-identitas-header">
                            <span class="pengumuman-identitas-label fw-bold text-body">Keterangan</span>
                            <span class="pengumuman-identitas-val fw-bold text-body">Informasi</span>
                          </div>
                          <div class="pengumuman-identitas-row">
                            <span class="pengumuman-identitas-label">Nama</span>
                            <span class="pengumuman-identitas-val"><?php echo htmlspecialchars($namaPemesan); ?></span>
                          </div>
                          <div class="pengumuman-identitas-row">
                            <span class="pengumuman-identitas-label">No. Telepon</span>
                            <span class="pengumuman-identitas-val"><?php echo htmlspecialchars($noTelpShow); ?></span>
                          </div>
                          <div class="pengumuman-identitas-row">
                            <span class="pengumuman-identitas-label">Catatan Riwayat</span>
                            <span class="pengumuman-identitas-val"><?php echo htmlspecialchars($catatanShow); ?></span>
                          </div>
                        </div>

                        <div class="mb-3">
                          <div class="pengumuman-section-title">B. Detail Pemesanan</div>
                          <div class="pengumuman-grid-2">
                            <div class="pengumuman-mini-box">
                              <div class="pengumuman-mini-label"><i class="bi bi-water me-1"></i>Paket Wisata</div>
                              <div class="pengumuman-mini-val"><?php echo htmlspecialchars($namaPaket); ?></div>
                            </div>
                            <div class="pengumuman-mini-box">
                              <div class="pengumuman-mini-label"><i class="bi bi-people me-1"></i>Peserta</div>
                              <div class="pengumuman-mini-val"><?php echo $jmlPeserta; ?> Orang</div>
                            </div>
                            <div class="pengumuman-mini-box">
                              <div class="pengumuman-mini-label"><i class="bi bi-calendar3 me-1"></i>Tanggal</div>
                              <div class="pengumuman-mini-val"><?php echo htmlspecialchars($tglTampil); ?></div>
                            </div>
                            <div class="pengumuman-mini-box">
                              <div class="pengumuman-mini-label"><i class="bi bi-clock me-1"></i>Keberangkatan</div>
                              <div class="pengumuman-mini-val"><?php echo htmlspecialchars($jamBerangkat); ?></div>
                            </div>
                          </div>

                          <div class="pengumuman-icon-list">
                            <div class="pengumuman-icon-row">
                              <span class="pengumuman-icon-badge" aria-hidden="true">
                                <i class="bi bi-hourglass-split"></i>
                              </span>
                              <div>
                                <div class="pengumuman-icon-label">Durasi Kegiatan</div>
                                <div class="pengumuman-icon-value"><?php echo htmlspecialchars($durasiShow); ?></div>
                              </div>
                            </div>

                            <div class="pengumuman-icon-row">
                              <span class="pengumuman-icon-badge" aria-hidden="true">
                                <i class="bi bi-person-check"></i>
                              </span>
                              <div>
                                <div class="pengumuman-icon-label">Pemandu</div>
                                <div class="pengumuman-icon-value"><?php echo htmlspecialchars($pemanduShow); ?></div>
                              </div>
                            </div>
                          </div>
                        </div>

                        <div class="mb-3 pt-2">
                          <div class="pengumuman-section-title">C. Informasi Pembayaran</div>
                          <div class="d-flex align-items-center justify-content-between gap-2">
                            <div>
                              <div class="small text-body-secondary">Total pembayaran</div>
                              <div class="fs-5 fw-bold text-success">Rp<?php echo number_format($totalBayar, 0, ',', '.'); ?></div>
                            </div>
                            <span class="badge <?php echo $isLunas ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'; ?> px-3 py-2">
                              <?php echo $isLunas ? 'LUNAS' : 'BELUM LUNAS'; ?>
                            </span>
                          </div>
                        </div>

                        <div class="pt-2">
                          <div class="pengumuman-section-title mb-1">D. Peraturan dan Ketentuan Wisata</div>
                          <div class="small text-body-secondary mb-2">Mohon membaca dan mematuhi peraturan berikut demi keselamatan selama kegiatan.</div>
                          <ul class="pengumuman-rules-list">
                            <?php foreach ($parsedRules as $ruleItem) : ?>
                              <li>
                                <span class="pengumuman-rules-num"><?php echo htmlspecialchars($ruleItem['no']); ?></span>
                                <span><?php echo htmlspecialchars($ruleItem['text']); ?></span>
                              </li>
                            <?php endforeach; ?>
                          </ul>

                          <?php if ($catatanAdminWisata !== '') : ?>
                            <div class="pengumuman-catatan-box">
                              <div class="fw-semibold small mb-1">
                                <i class="bi bi-chat-left-text-fill me-1"></i>Catatan dari Admin
                              </div>
                              <div class="small" style="white-space: pre-line;"><?php echo htmlspecialchars($catatanAdminWisata); ?></div>
                            </div>
                          <?php endif; ?>
                        </div>

                        <div class="pengumuman-reminder-box">
                          <div class="fw-bold small mb-2" style="color: #8c4a00;">
                            <i class="bi bi-alarm-fill me-1"></i>Pengingat Keberangkatan
                          </div>
                          <div class="d-flex justify-content-between align-items-end gap-2 mb-1">
                            <div>
                              <div class="small text-body-secondary">Waktu kedatangan</div>
                              <div class="fw-bold fs-6"><?php echo htmlspecialchars($jamDatang); ?></div>
                            </div>
                            <div class="text-end">
                              <div class="small text-body-secondary">Jam berangkat</div>
                              <div class="fw-bold fs-6"><?php echo htmlspecialchars($jamBerangkat); ?></div>
                            </div>
                          </div>
                          <div class="small text-body-secondary">
                            Harap datang tepat waktu untuk melakukan persiapan sebelum kegiatan dimulai.
                          </div>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                          <form method="POST" class="m-0">
                            <input type="hidden" name="id_reservasi" value="<?php echo $idItem; ?>">
                            <input type="hidden" name="aksi_pengumuman" value="hapus">
                            <button
                              type="submit"
                              class="btn btn-sm btn-outline-danger"
                              onclick="return confirm('Hapus pengumuman ini?');"
                            >
                              <i class="bi bi-trash me-1"></i>Hapus
                            </button>
                          </form>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php } ?>
          </div>
        </div>
      </main>

      <footer class="app-footer">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
          <a
            href="https://wa.me/6281296271145"
            target="_blank"
            rel="noopener noreferrer"
            class="wa-admin-link"
          >
            <span class="wa-admin-icon" aria-hidden="true">
              <i class="bi bi-whatsapp"></i>
            </span>
            <span>Hubungi Kami :081296271145</span>
          </a>

          <?php if ($menu !== 'pengumuman') : ?>
            <a
              href="<?php echo htmlspecialchars($mapsExternalUrl, ENT_QUOTES, 'UTF-8'); ?>"
              target="_blank"
              rel="noopener noreferrer"
              class="lokasi-pin-link"
            >
            </a>
          <?php endif; ?>
        </div>
      </footer>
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

        const sidebarToggleBtn = document.getElementById('sidebar-toggle-btn');
        if (sidebarToggleBtn) {
          sidebarToggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            document.body.classList.toggle('sidebar-collapsed');
          });
        }

        const fullscreenToggle = document.querySelector('[data-lte-toggle="fullscreen"]');
        const iconMaximize = fullscreenToggle?.querySelector('[data-lte-icon="maximize"]');
        const iconMinimize = fullscreenToggle?.querySelector('[data-lte-icon="minimize"]');
        if (fullscreenToggle) {
          const syncFullscreen = () => {
            const isFull = Boolean(document.fullscreenElement);
            fullscreenToggle.setAttribute('aria-pressed', isFull ? 'true' : 'false');
            iconMaximize?.classList.toggle('d-none', isFull);
            iconMinimize?.classList.toggle('d-none', !isFull);
          };
          fullscreenToggle.addEventListener('click', function (e) {
            if (!document.fullscreenElement) {
              e.preventDefault();
              document.documentElement.requestFullscreen?.().catch(() => {});
            } else {
              e.preventDefault();
              document.exitFullscreen?.().catch(() => {});
            }
          });
          document.addEventListener('fullscreenchange', syncFullscreen);
          syncFullscreen();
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
