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

function urutkanUlangIdReservasi(Database $db): void
{
    try {
        $rows = $db->queryAll("SELECT id_reservasi FROM reservasi ORDER BY id_reservasi ASC");
        if (empty($rows)) {
            try {
                $db->queryAll("ALTER TABLE reservasi AUTO_INCREMENT = 1");
            } catch (Throwable $e) {
                // Abaikan jika gagal reset auto_increment
            }
            return;
        }

        $targetId = 1;
        foreach ($rows as $item) {
            $oldId = (int)($item['id_reservasi'] ?? 0);
            if ($oldId <= 0) {
                continue;
            }

            if ($oldId !== $targetId) {
                $tempId = -$targetId;
                $db->queryAll("UPDATE reservasi SET id_reservasi = ? WHERE id_reservasi = ?", [$tempId, $oldId]);
                $db->queryAll("UPDATE reservasi SET id_reservasi = ? WHERE id_reservasi = ?", [$targetId, $tempId]);

                foreach (['pengumuman_wisata', 'pengumuman'] as $tblPengumuman) {
                    try {
                        $db->queryAll("UPDATE {$tblPengumuman} SET id_reservasi = ? WHERE id_reservasi = ?", [$targetId, $oldId]);
                    } catch (Throwable $e) {
                        // Abaikan jika tabel pengumuman tidak punya kolom id_reservasi
                    }
                }
            }
            $targetId++;
        }

        $nextAutoIncrement = $targetId;
        try {
            $db->queryAll("ALTER TABLE reservasi AUTO_INCREMENT = " . (int)$nextAutoIncrement);
        } catch (Throwable $e) {
            // Abaikan jika gagal set auto_increment
        }
    } catch (Throwable $e) {
        // Abaikan jika terjadi kendala pengurutan ulang
    }
}

// Pastikan kolom status_pembayaran, pemandu, peraturan, catatan_admin, dan dikirim_pengumuman tersedia di tabel reservasi
try {
    $db->queryAll("ALTER TABLE reservasi MODIFY COLUMN status_pembayaran ENUM('menunggu','belum_lunas','lunas') NOT NULL DEFAULT 'menunggu'");
} catch (Throwable $e) {
    // Abaikan jika sudah sesuai
}

try {
    $db->queryAll("ALTER TABLE reservasi ADD COLUMN pemandu_nama VARCHAR(120) NULL DEFAULT NULL");
} catch (Throwable $e) {
    // Abaikan jika kolom sudah ada
}

try {
    $db->queryAll("ALTER TABLE reservasi ADD COLUMN pemandu_telp VARCHAR(30) NULL DEFAULT NULL");
} catch (Throwable $e) {
    // Abaikan jika kolom sudah ada
}

try {
    $db->queryAll("ALTER TABLE reservasi ADD COLUMN peraturan_wisata TEXT NULL DEFAULT NULL");
} catch (Throwable $e) {
    // Abaikan jika kolom sudah ada
}

try {
    $db->queryAll("ALTER TABLE reservasi ADD COLUMN catatan_admin TEXT NULL DEFAULT NULL");
} catch (Throwable $e) {
    // Abaikan jika kolom sudah ada
}

try {
    $db->queryAll("ALTER TABLE reservasi ADD COLUMN peraturan_diberikan TINYINT(1) NOT NULL DEFAULT 0");
} catch (Throwable $e) {
    // Abaikan jika kolom sudah ada
}

try {
    $db->queryAll("ALTER TABLE reservasi ADD COLUMN dikirim_pengumuman TINYINT(1) NOT NULL DEFAULT 0");
} catch (Throwable $e) {
    // Abaikan jika kolom sudah ada
}

$daftarPemandu = [
    [
        'nama'    => 'Andi Saputra',
        'no_telp' => '0812-3456-7801',
        'label'   => 'Andi Saputra (0812-3456-7801)'
    ],
    [
        'nama'    => 'Budi Setiawan',
        'no_telp' => '0813-4567-8902',
        'label'   => 'Budi Setiawan (0813-4567-8902)'
    ],
    [
        'nama'    => 'Dedi Kurniawan',
        'no_telp' => '0852-5678-9003',
        'label'   => 'Dedi Kurniawan (0852-5678-9003)'
    ],
    [
        'nama'    => 'Asep',
        'no_telp' => '0857-6789-1004',
        'label'   => 'Asep (0857-6789-1004)'
    ],
    [
        'nama'    => 'Saiful',
        'no_telp' => '0878-7890-1105',
        'label'   => 'Saiful (0878-7890-1105)'
    ],
];

$peraturanDefault = "1. Peserta wajib datang ke lokasi titik kumpul sesuai jadwal yang telah ditentukan.\n"
    . "2. Peserta diharapkan hadir minimal 30 menit sebelum jadwal keberangkatan.\n"
    . "3. Peserta harus mengikuti arahan dan aba-aba dari pemandu.\n"
    . "4. Peserta wajib menggunakan helm dan pelampung selama berada di sungai.\n"
    . "5. Peserta dilarang berdiri di atas perahu selama perjalanan.\n"
    . "6. Peserta wajib memegang dayung dengan benar dan mendayung sesuai instruksi.\n"
    . "7. Peserta tidak diperbolehkan bercanda secara berlebihan yang dapat membahayakan keselamatan.\n"
    . "8. Peserta dilarang melompat atau berenang tanpa instruksi dari pemandu.";

$daftarPaket = [];
try {
    $daftarPaket = $db->queryAll("SELECT * FROM paket_wisata ORDER BY id_paket ASC");
} catch (Throwable $e) {
    $daftarPaket = [];
}

// Proses aksi Kirim/Simpan Status Pembayaran / Setujui / Tolak / Tugaskan Pemandu / Simpan Peraturan / Kirim Pengumuman / Edit / Hapus
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['id_reservasi'], $_POST['aksi'])) {
    $idReservasi = (int)$_POST['id_reservasi'];
    $aksi        = $_POST['aksi'];
    $alasan      = trim($_POST['alasan_penolakan'] ?? '');

    if ($idReservasi > 0) {
        $rowCurrent = $db->fetchOne("SELECT * FROM reservasi WHERE id_reservasi = ? LIMIT 1", [$idReservasi]);
        $bayarLama  = strtolower(trim($rowCurrent['status_pembayaran'] ?? 'menunggu'));
        if (!in_array($bayarLama, ['menunggu', 'belum_lunas', 'lunas'])) {
            $bayarLama = 'belum_lunas';
        }

        $bayarDipilih = strtolower(trim($_POST['status_pembayaran'] ?? ''));
        if (!in_array($bayarDipilih, ['lunas', 'belum_lunas'])) {
            $bayarDipilih = ($bayarLama === 'lunas') ? 'lunas' : 'belum_lunas';
        }

        if ($aksi === 'simpan_pembayaran') {
            $db->save("reservasi", [
                'status_pembayaran' => $bayarDipilih
            ], ['id_reservasi' => $idReservasi]);

            $isLunasDipilih = ($bayarDipilih === 'lunas');
            $labelBayar     = $isLunasDipilih ? 'LUNAS' : 'BELUM LUNAS';
            $_SESSION['pesan_admin'] = [
                'type' => $isLunasDipilih ? 'success' : 'danger',
                'text' => 'Status pembayaran reservasi disimpan sebagai ' . $labelBayar . '.'
            ];
        } elseif ($aksi === 'setujui') {
            $db->save("reservasi", [
                'status'            => 'disetujui',
                'status_pembayaran' => $bayarDipilih,
                'alasan_penolakan'  => null
            ], ['id_reservasi' => $idReservasi]);

            $ketBayar = ($bayarDipilih === 'lunas') ? 'sudah lunas' : 'belum lunas';
            $_SESSION['pesan_admin'] = [
                'type' => 'success',
                'text' => 'Reservasi disetujui dengan keterangan ' . $ketBayar . '.'
            ];
        } elseif ($aksi === 'tolak') {
            $alasanFinal = $alasan !== '' ? $alasan : 'Ditolak oleh admin.';
            $bayarTolak  = ($bayarDipilih === 'lunas' || $bayarLama === 'lunas') ? 'lunas' : 'belum_lunas';

            $db->save("reservasi", [
                'status'            => 'ditolak',
                'status_pembayaran' => $bayarTolak,
                'alasan_penolakan'  => $alasanFinal
            ], ['id_reservasi' => $idReservasi]);

            $_SESSION['pesan_admin'] = [
                'type' => 'danger',
                'text' => 'Reservasi ditolak beserta alasan dan dikirim ke Pengumuman Wisata.'
            ];
        } elseif ($aksi === 'tugaskan_pemandu') {
            $pemanduKey   = trim($_POST['pemandu_dipilih'] ?? '');
            $pemanduCocok = null;
            foreach ($daftarPemandu as $pmd) {
                if ($pmd['label'] === $pemanduKey) {
                    $pemanduCocok = $pmd;
                    break;
                }
            }

            if ($pemanduCocok !== null) {
                $db->save("reservasi", [
                    'pemandu_nama' => $pemanduCocok['nama'],
                    'pemandu_telp' => $pemanduCocok['no_telp']
                ], ['id_reservasi' => $idReservasi]);

                $_SESSION['pesan_admin'] = [
                    'type' => 'success',
                    'text' => 'Pemandu ' . $pemanduCocok['nama'] . ' (' . $pemanduCocok['no_telp'] . ') ditugaskan untuk reservasi.'
                ];
            } else {
                $_SESSION['pesan_admin'] = [
                    'type' => 'warning',
                    'text' => 'Silakan pilih salah satu pemandu terlebih dahulu.'
                ];
            }
        } elseif ($aksi === 'simpan_peraturan') {
            $isiPeraturan = trim($_POST['isi_peraturan'] ?? '');
            if ($isiPeraturan === '') {
                $isiPeraturan = $peraturanDefault;
            }
            $catatanTambahan = trim($_POST['catatan_admin'] ?? '');

            $db->save("reservasi", [
                'peraturan_wisata'    => $isiPeraturan,
                'catatan_admin'       => $catatanTambahan !== '' ? $catatanTambahan : null,
                'peraturan_diberikan' => 1
            ], ['id_reservasi' => $idReservasi]);

            $_SESSION['pesan_admin'] = [
                'type' => 'success',
                'text' => 'Peraturan berhasil disimpan.'
            ];
        } elseif ($aksi === 'kirim_pengumuman') {
            $rowFull = $db->fetchOne(
                "SELECT r.*, p.nama_paket, p.jarak, p.harga, p.durasi, p.jam_keberangkatan,
                        w.nama_lengkap, w.email, w.no_telp
                 FROM reservasi r
                 LEFT JOIN paket_wisata p ON r.id_paket = p.id_paket
                 LEFT JOIN wisatawan w ON r.id_wisatawan = w.id_wisatawan
                 WHERE r.id_reservasi = ? LIMIT 1",
                [$idReservasi]
            );

            $pemanduInfo = !empty($rowFull['pemandu_nama'])
                ? $rowFull['pemandu_nama'] . (!empty($rowFull['pemandu_telp']) ? ' (' . $rowFull['pemandu_telp'] . ')' : '')
                : 'Belum ditugaskan';

            $peraturanInfo = !empty(trim($rowFull['peraturan_wisata'] ?? ''))
                ? trim($rowFull['peraturan_wisata'])
                : $peraturanDefault;

            $catatanTambahanInfo = trim($rowFull['catatan_admin'] ?? '');

            $hargaSatuan  = (float)($rowFull['harga'] ?? 0);
            $jmlPeserta   = (int)($rowFull['jumlah_peserta'] ?? 0);
            $totalBayar   = $hargaSatuan * $jmlPeserta;
            $jamBerangkat = !empty($rowFull['jam_keberangkatan'])
                ? date('H:i', strtotime($rowFull['jam_keberangkatan'])) . ' WIB'
                : '-';
            $tglWisataFmt = !empty($rowFull['tanggal_wisata'])
                ? date('d-m-Y', strtotime($rowFull['tanggal_wisata']))
                : '-';

            $ringkasanPengumuman = "ID Reservasi: " . $idReservasi
                . "\nNama Pemesan: " . ($rowFull['nama_lengkap'] ?? '-')
                . "\nEmail: " . (!empty($rowFull['email']) ? $rowFull['email'] : '-')
                . "\nNo. Telp: " . ($rowFull['no_telp'] ?? '-')
                . "\nPaket Wisata: " . ($rowFull['nama_paket'] ?? '-')
                . (!empty($rowFull['jarak']) ? " (" . $rowFull['jarak'] . " Km)" : "")
                . (!empty($rowFull['durasi']) ? " | Durasi: " . $rowFull['durasi'] . " Jam" : "")
                . "\nJadwal: " . $tglWisataFmt . " (" . $jamBerangkat . ")"
                . "\nJumlah Peserta: " . $jmlPeserta . " orang"
                . "\nTotal Bayar: Rp. " . number_format($totalBayar, 0, ',', '.')
                . "\nCatatan: " . (!empty($rowFull['catatan_riwayat']) ? $rowFull['catatan_riwayat'] : '-')
                . "\nBukti Pembayaran: " . (!empty($rowFull['bukti_pembayaran']) ? 'Sudah diunggah' : 'Belum ada')
                . "\nStatus Pembayaran: " . strtoupper($rowFull['status_pembayaran'] ?? 'belum_lunas')
                . "\nStatus Reservasi: " . strtoupper($rowFull['status'] ?? 'menunggu')
                . "\nPemandu: " . $pemanduInfo
                . ($catatanTambahanInfo !== '' ? "\n\nCatatan Tambahan Admin:\n" . $catatanTambahanInfo : "")
                . "\n\nPeraturan Wisata:\n" . $peraturanInfo;

            $db->save("reservasi", [
                'peraturan_wisata'    => $peraturanInfo,
                'peraturan_diberikan' => 1,
                'dikirim_pengumuman'  => 1
            ], ['id_reservasi' => $idReservasi]);

            $payloadPengumuman = [
                'judul'           => 'Informasi & Peraturan Reservasi - ' . ($rowFull['nama_lengkap'] ?? 'Wisatawan'),
                'catatan_kendala' => $ringkasanPengumuman,
                'isi'             => $ringkasanPengumuman,
                'dibuat_pada'     => date('Y-m-d H:i:s'),
                'tanggal_post'    => date('Y-m-d H:i:s')
            ];
            if (!empty($rowFull['id_wisatawan'])) {
                $payloadPengumuman['id_wisatawan'] = (int)$rowFull['id_wisatawan'];
            }
            if (!empty($rowFull['email'])) {
                $payloadPengumuman['email'] = $rowFull['email'];
            }

            foreach (['pengumuman_wisata', 'pengumuman'] as $namaTabelPengumuman) {
                try {
                    $db->save($namaTabelPengumuman, $payloadPengumuman);
                    break;
                } catch (Throwable $e) {
                    // Coba tabel/kolom alternatif jika struktur berbeda
                }
            }

            $_SESSION['pesan_admin'] = [
                'type' => 'success',
                'text' => 'Semua keterangan reservasi berhasil dikirim ke Pengumuman Wisata.'
            ];
        } elseif ($aksi === 'edit_reservasi') {
            $namaEdit    = trim($_POST['nama_lengkap'] ?? '');
            $emailEdit   = trim($_POST['email'] ?? '');
            $telpEdit    = trim($_POST['no_telp'] ?? '');
            $paketEdit   = (int)($_POST['id_paket'] ?? ($rowCurrent['id_paket'] ?? 0));
            $tglEdit     = trim($_POST['tanggal_wisata'] ?? ($rowCurrent['tanggal_wisata'] ?? ''));
            $pesertaEdit = (int)($_POST['jumlah_peserta'] ?? ($rowCurrent['jumlah_peserta'] ?? 1));
            $catatanEdit = trim($_POST['catatan_riwayat'] ?? '');

            if ($paketEdit > 0 && $tglEdit !== '' && $pesertaEdit > 0) {
                if ($rowCurrent && !empty($rowCurrent['id_wisatawan'])) {
                    try {
                        $updateWisata = ['nama_lengkap' => $namaEdit !== '' ? $namaEdit : 'Wisatawan'];
                        if ($emailEdit !== '') {
                            $updateWisata['email'] = $emailEdit;
                        }
                        if ($telpEdit !== '') {
                            $updateWisata['no_telp'] = $telpEdit;
                        }
                        $db->save("wisatawan", $updateWisata, ['id_wisatawan' => (int)$rowCurrent['id_wisatawan']]);
                    } catch (Throwable $e) {
                        // Abaikan jika gagal update wisatawan
                    }
                }

                $db->save("reservasi", [
                    'id_paket'        => $paketEdit,
                    'tanggal_wisata'  => $tglEdit,
                    'jumlah_peserta'  => $pesertaEdit,
                    'catatan_riwayat' => $catatanEdit !== '' ? $catatanEdit : null
                ], ['id_reservasi' => $idReservasi]);

                $_SESSION['pesan_admin'] = [
                    'type' => 'success',
                    'text' => 'Data formulir reservasi berhasil diperbarui.'
                ];
            } else {
                $_SESSION['pesan_admin'] = [
                    'type' => 'danger',
                    'text' => 'Gagal mengedit reservasi. Pastikan paket, tanggal, dan jumlah peserta valid.'
                ];
            }
        } elseif ($aksi === 'hapus_reservasi') {
            if ($rowCurrent && !empty($rowCurrent['bukti_pembayaran'])) {
                $pathBukti = "../uploads/bukti_pembayaran/" . basename($rowCurrent['bukti_pembayaran']);
                if (file_exists($pathBukti) && is_file($pathBukti)) {
                    @unlink($pathBukti);
                }
            }

            try {
                $db->queryAll("DELETE FROM reservasi WHERE id_reservasi = ?", [$idReservasi]);
                urutkanUlangIdReservasi($db);
                $_SESSION['pesan_admin'] = [
                    'type' => 'danger',
                    'text' => 'Data formulir reservasi berhasil dihapus dan urutan ID diurutkan ulang mulai dari 1.'
                ];
            } catch (Throwable $e) {
                $_SESSION['pesan_admin'] = [
                    'type' => 'danger',
                    'text' => 'Gagal menghapus data reservasi.'
                ];
            }
        }
    }

    header("location: data_reservasi.php");
    exit;
}

$pesanAdmin = "";
if (isset($_SESSION['pesan_admin'])) {
    $pesanAdmin = $_SESSION['pesan_admin'];
    unset($_SESSION['pesan_admin']);
}

$daftarReservasi = [];
try {
    $daftarReservasi = $db->queryAll(
        "SELECT r.*, p.nama_paket, p.jarak, p.durasi, p.harga, p.jam_keberangkatan, p.fasilitas, w.nama_lengkap, w.email, w.no_telp
         FROM reservasi r
         LEFT JOIN paket_wisata p ON r.id_paket = p.id_paket
         LEFT JOIN wisatawan w ON r.id_wisatawan = w.id_wisatawan
         ORDER BY r.id_reservasi ASC"
    );
} catch (Exception $e) {
    $daftarReservasi = [];
}

$jumlahMenunggu = 0;
foreach ($daftarReservasi as $item) {
    if (($item['status'] ?? '') === 'menunggu') {
        $jumlahMenunggu++;
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Data Reservasi | Admin Wisata</title>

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

      .reservasi-single-box {
        border: 1px solid var(--bs-border-color);
        border-radius: 0.5rem;
        padding: 0.85rem;
        background-color: var(--bs-body-bg);
      }

      .kotak-tombol-kirim-kanan {
        border: 1px solid var(--bs-border-color);
        border-radius: 0.375rem;
        background-color: var(--bs-tertiary-bg);
        padding: 0.55rem 0.75rem;
        margin-top: 0.65rem;
        display: flex;
        justify-content: flex-end;
        align-items: center;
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
                <a href="data_reservasi.php" class="nav-link active">
                  <i class="nav-icon bi bi-journal-check"></i>
                  <p>
                    Data Reservasi
                    <?php if ($jumlahMenunggu > 0) : ?>
                      <span class="badge text-bg-danger float-end"><?php echo $jumlahMenunggu; ?></span>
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
            <div class="row">
              <div class="col-sm-6">
                <h1 class="mb-0 fs-3">Data Reservasi</h1>
              </div>
            </div>
          </div>
        </div>

        <div class="app-content">
          <div class="container-fluid">
            <?php if (!empty($pesanAdmin) && is_array($pesanAdmin)) : ?>
              <div class="alert alert-<?php echo htmlspecialchars($pesanAdmin['type'] ?? 'info'); ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($pesanAdmin['text'] ?? ''); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
              </div>
            <?php endif; ?>

            <?php if ($jumlahMenunggu > 0) : ?>
              <div class="alert alert-warning d-flex align-items-center" role="alert">
                <i class="bi bi-bell-fill fs-5 me-2"></i>
                <div>
                  Ada <strong><?php echo $jumlahMenunggu; ?> reservasi baru</strong> berstatus <strong>menunggu</strong> yang perlu disetujui atau ditolak.
                </div>
              </div>
            <?php endif; ?>

            <div class="card shadow-sm">
              <div class="card-header bg-dark text-white">
                <h5 class="mb-0">Daftar Reservasi Masuk</h5>
              </div>
              <div class="card-body">
                <?php if (empty($daftarReservasi)) : ?>
                  <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover align-middle mb-0">
                      <thead class="table-dark">
                        <tr>
                          <th>ID</th>
                          <th>Data Pemesan</th>
                          <th>Jenis Paket</th>
                          <th>Tanggal &amp; Waktu Booking</th>
                          <th>Peserta</th>
                          <th>Total Bayar</th>
                          <th>Catatan</th>
                          <th>Bukti Pembayaran</th>
                          <th>Status Pembayaran &amp; Reservasi</th>
                          <th class="text-center">Konfirmasi Pembayaran</th>
                          <th class="text-center">Konfirmasi Reservasi</th>
                          <th class="text-center">Penugasan Pemandu</th>
                          <th class="text-center">Pemberian Peraturan &amp; Informasi</th>
                          <th class="text-center">Aksi</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr>
                          <td colspan="14" class="text-center text-muted py-4">Belum ada data reservasi.</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                <?php else : ?>
                  <div class="d-flex flex-column gap-3">
                    <?php $isHeaderPrinted = false; ?>
                    <?php foreach ($daftarReservasi as $r) :
                      $idAngka             = (int)$r['id_reservasi'];
                      $st                  = strtolower(trim($r['status'] ?? 'menunggu'));
                      $isDisetujui         = ($st === 'disetujui');
                      $stBayar             = strtolower(trim($r['status_pembayaran'] ?? 'belum_lunas'));
                      if (!in_array($stBayar, ['menunggu', 'belum_lunas', 'lunas'])) {
                          $stBayar = 'belum_lunas';
                      }
                      $isLunasBayar        = ($stBayar === 'lunas');
                      $resBadgeClass       = $st === 'disetujui' ? 'bg-success' : ($st === 'ditolak' ? 'bg-danger' : 'bg-warning text-dark');
                      $hargaPaket          = (float)($r['harga'] ?? 0);
                      $jmlPeserta          = (int)($r['jumlah_peserta'] ?? 0);
                      $totalBayar          = $hargaPaket * $jmlPeserta;
                      $jamPaket            = !empty($r['jam_keberangkatan']) ? date('H:i', strtotime($r['jam_keberangkatan'])) : '08:00';
                      $durasiPaket         = !empty($r['durasi']) ? (int)$r['durasi'] . ' Jam' : '';
                      $tglWisataFmt        = !empty($r['tanggal_wisata']) ? date('d-m-Y', strtotime($r['tanggal_wisata'])) : '-';
                      $namaPemesan         = trim($r['nama_lengkap'] ?? '');
                      if ($namaPemesan === '') {
                          $namaPemesan = 'Pemesan';
                      }
                      $emailPemesan        = trim($r['email'] ?? '');
                      $namaPaketShow       = trim($r['nama_paket'] ?? '');
                      if ($namaPaketShow === '') {
                          $namaPaketShow = 'Paket';
                      }
                      $pemanduNama         = trim($r['pemandu_nama'] ?? '');
                      $pemanduTelp         = trim($r['pemandu_telp'] ?? '');
                      $sudahDitugaskan     = ($pemanduNama !== '');
                      $pemanduTerpilihLabel = $sudahDitugaskan ? ($pemanduNama . ($pemanduTelp !== '' ? ' (' . $pemanduTelp . ')' : '')) : '';
                      $catatanAdminSaatIni = (string)($r['catatan_admin'] ?? '');
                      $sudahDiberikan      = !empty($r['peraturan_diberikan']) || trim($catatanAdminSaatIni) !== '';
                    ?>
                      <div class="reservasi-single-box">
                        <div class="table-responsive">
                          <table class="table table-bordered table-striped table-hover align-middle mb-0">
                            <?php if (!$isHeaderPrinted) : $isHeaderPrinted = true; ?>
                              <thead class="table-dark">
                                <tr>
                                  <th>ID</th>
                                  <th>Data Pemesan</th>
                                  <th>Jenis Paket</th>
                                  <th>Tanggal &amp; Waktu Booking</th>
                                  <th>Peserta</th>
                                  <th>Total Bayar</th>
                                  <th>Catatan</th>
                                  <th>Bukti Pembayaran</th>
                                  <th>Status Pembayaran &amp; Reservasi</th>
                                  <th class="text-center">Konfirmasi Pembayaran</th>
                                  <th class="text-center">Konfirmasi Reservasi</th>
                                  <th class="text-center">Penugasan Pemandu</th>
                                  <th class="text-center">Pemberian Peraturan &amp; Informasi</th>
                                  <th class="text-center">Aksi</th>
                                </tr>
                              </thead>
                            <?php endif; ?>
                            <tbody>
                              <tr>
                                <td><?php echo $idAngka . '.'; ?></td>
                                <td style="min-width: 170px;">
                                  <div>Nama: <?php echo htmlspecialchars($namaPemesan); ?></div>
                                  <?php if ($emailPemesan !== '') : ?>
                                    <div class="small text-muted">Email: <?php echo htmlspecialchars($emailPemesan); ?></div>
                                  <?php endif; ?>
                                  <?php if (!empty($r['no_telp']) && $r['no_telp'] !== '-') : ?>
                                    <div class="small text-muted">No.telp: <?php echo htmlspecialchars($r['no_telp']); ?></div>
                                  <?php endif; ?>
                                </td>
                                <td style="min-width: 165px;">
                                  <div class="fw-semibold"><?php echo htmlspecialchars($namaPaketShow); ?></div>
                                  <?php if ($hargaPaket > 0) : ?>
                                    <div class="small text-secondary">
                                      Harga: Rp. <?php echo number_format($hargaPaket, 0, ',', '.'); ?>/orang
                                    </div>
                                  <?php endif; ?>
                                  <?php if ($durasiPaket !== '') : ?>
                                    <div class="small text-secondary">Durasi: <?php echo htmlspecialchars($durasiPaket); ?></div>
                                  <?php endif; ?>
                                </td>
                                <td>
                                  <div><?php echo htmlspecialchars($tglWisataFmt); ?></div>
                                  <div class="small text-primary fw-semibold">Pukul <?php echo htmlspecialchars($jamPaket); ?> WIB</div>
                                </td>
                                <td><?php echo $jmlPeserta; ?> orang</td>
                                <td class="fw-semibold">Rp. <?php echo number_format($totalBayar, 0, ',', '.'); ?></td>
                                <td><?php echo htmlspecialchars($r['catatan_riwayat'] ?? '-'); ?></td>
                                <td>
                                  <?php if (!empty($r['bukti_pembayaran'])) : ?>
                                    <a
                                      href="../uploads/bukti_pembayaran/<?php echo rawurlencode($r['bukti_pembayaran']); ?>"
                                      target="_blank"
                                      class="btn btn-sm btn-outline-primary"
                                    >
                                      Lihat Bukti
                                    </a>
                                  <?php else : ?>
                                    -
                                  <?php endif; ?>
                                </td>
                                <td>
                                  <div class="mb-1">
                                    <?php if ($isLunasBayar) : ?>
                                      <span class="badge bg-dark text-success fw-bold px-2 py-1">LUNAS</span>
                                    <?php else : ?>
                                      <span class="badge bg-dark text-warning fw-bold px-2 py-1">BELUM LUNAS</span>
                                    <?php endif; ?>
                                  </div>
                                  <div>
                                    <span class="badge <?php echo $resBadgeClass; ?>"><?php echo strtoupper(htmlspecialchars($st)); ?></span>
                                  </div>
                                  <?php if ($st === 'ditolak' && !empty($r['alasan_penolakan'])) : ?>
                                    <div class="small text-danger mt-1">Catatan penolakan: <?php echo htmlspecialchars($r['alasan_penolakan']); ?></div>
                                  <?php endif; ?>
                                </td>
                                <td style="min-width: 215px;">
                                  <form method="POST" class="d-flex flex-column gap-2">
                                    <input type="hidden" name="id_reservasi" value="<?php echo $idAngka; ?>">
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Pilihan Lunas atau Belum Lunas">
                                      <input
                                        type="radio"
                                        class="btn-check"
                                        name="status_pembayaran"
                                        id="bayarLunas<?php echo $idAngka; ?>"
                                        value="lunas"
                                        autocomplete="off"
                                        <?php echo $isLunasBayar ? 'checked' : ''; ?>
                                      >
                                      <label class="btn btn-success" for="bayarLunas<?php echo $idAngka; ?>">Lunas</label>

                                      <input
                                        type="radio"
                                        class="btn-check"
                                        name="status_pembayaran"
                                        id="bayarBelumLunas<?php echo $idAngka; ?>"
                                        value="belum_lunas"
                                        autocomplete="off"
                                        <?php echo !$isLunasBayar ? 'checked' : ''; ?>
                                      >
                                      <label class="btn btn-secondary" for="bayarBelumLunas<?php echo $idAngka; ?>">Belum Lunas</label>
                                    </div>
                                    <button type="submit" name="aksi" value="simpan_pembayaran" class="btn btn-sm btn-success w-100">
                                      Status Pembayaran
                                    </button>
                                  </form>
                                </td>
                                <td style="min-width: 225px;">
                                  <form method="POST" class="d-flex flex-column gap-2">
                                    <input type="hidden" name="id_reservasi" value="<?php echo $idAngka; ?>">
                                    <input type="hidden" name="status_pembayaran" value="<?php echo $isLunasBayar ? 'lunas' : 'belum_lunas'; ?>">
                                    <button type="submit" name="aksi" value="setujui" class="btn btn-sm btn-success w-100">
                                      Setujui Reservasi
                                    </button>
                                    <div class="input-group input-group-sm">
                                      <input
                                        type="text"
                                        name="alasan_penolakan"
                                        class="form-control"
                                        placeholder="Alasan penolakan..."
                                        value="<?php echo htmlspecialchars($r['alasan_penolakan'] ?? ''); ?>"
                                      >
                                      <button type="submit" name="aksi" value="tolak" class="btn btn-danger px-3">Tolak</button>
                                    </div>
                                  </form>
                                </td>
                                <td style="min-width: 230px;">
                                  <form method="POST" class="d-flex flex-column gap-2">
                                    <input type="hidden" name="id_reservasi" value="<?php echo $idAngka; ?>">
                                    <input type="hidden" name="aksi" value="tugaskan_pemandu">

                                    <?php if (!$sudahDitugaskan) : ?>
                                      <div>
                                        <span class="badge bg-danger px-2 py-1">Belum ditugaskan</span>
                                      </div>
                                    <?php else : ?>
                                      <div class="small text-success fw-semibold">
                                        <i class="bi bi-person-check-fill me-1"></i><?php echo htmlspecialchars($pemanduNama); ?>
                                        <?php if ($pemanduTelp !== '') : ?>
                                          <div class="text-muted fw-normal">No.telp: <?php echo htmlspecialchars($pemanduTelp); ?></div>
                                        <?php endif; ?>
                                      </div>
                                    <?php endif; ?>

                                    <select name="pemandu_dipilih" class="form-select form-select-sm" required>
                                      <option value="">Pilih Pemandu</option>
                                      <?php foreach ($daftarPemandu as $pmd) :
                                        $selectedPmd = ($pemanduTerpilihLabel === $pmd['label']) ? 'selected' : '';
                                      ?>
                                        <option value="<?php echo htmlspecialchars($pmd['label']); ?>" <?php echo $selectedPmd; ?>>
                                          <?php echo htmlspecialchars($pmd['label']); ?>
                                        </option>
                                      <?php endforeach; ?>
                                    </select>

                                    <button type="submit" class="btn btn-sm btn-success w-100">
                                      Simpan Pemandu
                                    </button>
                                  </form>
                                </td>
                                <td class="text-center" style="min-width: 195px;">
                                  <div class="d-flex flex-column gap-2 align-items-center">
                                    <?php if (!$sudahDiberikan) : ?>
                                      <span class="badge bg-danger px-2 py-1">Belum diberikan</span>
                                    <?php else : ?>
                                      <span class="badge bg-success px-2 py-1">Peraturan Disiapkan</span>
                                    <?php endif; ?>

                                    <button
                                      type="button"
                                      class="btn btn-sm btn-primary w-100"
                                      data-bs-toggle="modal"
                                      data-bs-target="#modalPeraturan<?php echo $idAngka; ?>"
                                    >
                                      <i class="bi bi-file-earmark-text me-1"></i>Berikan Peraturan
                                    </button>
                                  </div>
                                </td>
                                <td class="text-center" style="min-width: 155px;">
                                  <div class="d-flex gap-1 justify-content-center">
                                    <button
                                      type="button"
                                      class="btn btn-sm btn-warning text-dark fw-semibold"
                                      data-bs-toggle="modal"
                                      data-bs-target="#modalEdit<?php echo $idAngka; ?>"
                                    >
                                      <i class="bi bi-pencil-square me-1"></i>Edit
                                    </button>

                                    <form method="POST" class="m-0">
                                      <input type="hidden" name="id_reservasi" value="<?php echo $idAngka; ?>">
                                      <button
                                        type="submit"
                                        name="aksi"
                                        value="hapus_reservasi"
                                        class="btn btn-sm btn-outline-danger"
                                        onclick="return confirm('Yakin ingin menghapus data reservasi ini?');"
                                      >
                                        <i class="bi bi-trash me-1"></i>Hapus
                                      </button>
                                    </form>
                                  </div>
                                </td>
                              </tr>
                            </tbody>
                          </table>
                        </div>

                        <div class="kotak-tombol-kirim-kanan">
                          <form method="POST" class="m-0">
                            <input type="hidden" name="id_reservasi" value="<?php echo $idAngka; ?>">
                            <button type="submit" name="aksi" value="kirim_pengumuman" class="btn btn-sm btn-success px-3">
                              Kirim
                            </button>
                          </form>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <?php foreach ($daftarReservasi as $r) :
              $idAngka             = (int)$r['id_reservasi'];
              $tglWisataVal        = !empty($r['tanggal_wisata']) ? htmlspecialchars($r['tanggal_wisata']) : '';
              $jmlPeserta          = (int)($r['jumlah_peserta'] ?? 1);
              $namaPemesan         = trim($r['nama_lengkap'] ?? '');
              if ($namaPemesan === '') {
                  $namaPemesan = 'Pemesan';
              }
              $emailPemesan        = trim($r['email'] ?? '');
              $pemanduNama         = trim($r['pemandu_nama'] ?? '');
              $pemanduTelp         = trim($r['pemandu_telp'] ?? '');
              $sudahDitugaskan     = ($pemanduNama !== '');
              $isiPeraturanSaatIni = trim($r['peraturan_wisata'] ?? '');
              if ($isiPeraturanSaatIni === '') {
                  $isiPeraturanSaatIni = $peraturanDefault;
              }
              $catatanAdminSaatIni = (string)($r['catatan_admin'] ?? '');
            ?>
              <div class="modal fade" id="modalPeraturan<?php echo $idAngka; ?>" tabindex="-1" aria-labelledby="modalPeraturanLabel<?php echo $idAngka; ?>" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                  <div class="modal-content">
                    <form method="POST">
                      <div class="modal-header">
                        <h5 class="modal-title" id="modalPeraturanLabel<?php echo $idAngka; ?>">Pengaturan Peraturan Reservasi</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body d-flex flex-column gap-3">
                        <input type="hidden" name="id_reservasi" value="<?php echo $idAngka; ?>">
                        <input type="hidden" name="aksi" value="simpan_peraturan">

                        <div class="border rounded p-3 bg-body-tertiary">
                          <div class="fw-semibold mb-1">Informasi Pemandu yang Ditugaskan</div>
                          <?php if ($sudahDitugaskan) : ?>
                            <div>Nama Pemandu: <strong><?php echo htmlspecialchars($pemanduNama); ?></strong></div>
                            <div>No. Telp: <strong><?php echo htmlspecialchars($pemanduTelp !== '' ? $pemanduTelp : '-'); ?></strong></div>
                          <?php else : ?>
                            <div class="text-danger small">Belum ada pemandu yang ditugaskan di kolom Penugasan Pemandu.</div>
                          <?php endif; ?>
                        </div>

                        <div>
                          <label class="form-label fw-semibold mb-1">Peraturan untuk Wisatawan</label>
                          <textarea name="isi_peraturan" rows="10" class="form-control form-control-sm" required><?php echo htmlspecialchars($isiPeraturanSaatIni); ?></textarea>
                        </div>

                        <div>
                          <label class="form-label fw-semibold mb-1">Catatan Tambahan </label>
                          <textarea
                            name="catatan_admin"
                            rows="3"
                            class="form-control form-control-sm"
                            placeholder="Tulis catatan atau arahan tambahan lain jika diperlukan..."
                          ><?php echo htmlspecialchars($catatanAdminSaatIni); ?></textarea>
                        </div>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                        <button type="submit" class="btn btn-primary btn-sm">Simpan Peraturan</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>

              <div class="modal fade" id="modalEdit<?php echo $idAngka; ?>" tabindex="-1" aria-labelledby="modalEditLabel<?php echo $idAngka; ?>" aria-hidden="true">
                <div class="modal-dialog">
                  <div class="modal-content">
                    <form method="POST">
                      <div class="modal-header">
                        <h5 class="modal-title" id="modalEditLabel<?php echo $idAngka; ?>">Edit Data Reservasi</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body d-flex flex-column gap-2">
                        <input type="hidden" name="id_reservasi" value="<?php echo $idAngka; ?>">
                        <input type="hidden" name="aksi" value="edit_reservasi">

                        <div>
                          <label class="form-label small mb-1">Nama Pemesan</label>
                          <input
                            type="text"
                            name="nama_lengkap"
                            class="form-control form-control-sm"
                            value="<?php echo htmlspecialchars($namaPemesan); ?>"
                            required
                          >
                        </div>

                        <div>
                          <label class="form-label small mb-1">Email</label>
                          <input
                            type="email"
                            name="email"
                            class="form-control form-control-sm"
                            value="<?php echo htmlspecialchars($emailPemesan); ?>"
                          >
                        </div>

                        <div>
                          <label class="form-label small mb-1">No. Telp</label>
                          <input
                            type="text"
                            name="no_telp"
                            class="form-control form-control-sm"
                            value="<?php echo htmlspecialchars($r['no_telp'] ?? ''); ?>"
                          >
                        </div>

                        <div>
                          <label class="form-label small mb-1">Paket Wisata</label>
                          <select name="id_paket" class="form-select form-select-sm" required>
                            <?php foreach ($daftarPaket as $pkt) :
                              $idP = (int)$pkt['id_paket'];
                              $sel = ($idP === (int)$r['id_paket']) ? 'selected' : '';
                            ?>
                              <option value="<?php echo $idP; ?>" <?php echo $sel; ?>>
                                <?php echo htmlspecialchars($pkt['nama_paket']); ?> (Rp. <?php echo number_format((float)$pkt['harga'], 0, ',', '.'); ?>)
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </div>

                        <div>
                          <label class="form-label small mb-1">Tanggal Wisata</label>
                          <input
                            type="date"
                            name="tanggal_wisata"
                            class="form-control form-control-sm"
                            value="<?php echo $tglWisataVal; ?>"
                            required
                          >
                        </div>

                        <div>
                          <label class="form-label small mb-1">Jumlah Peserta</label>
                          <input
                            type="number"
                            name="jumlah_peserta"
                            class="form-control form-control-sm"
                            min="1"
                            value="<?php echo $jmlPeserta; ?>"
                            required
                          >
                        </div>

                        <div>
                          <label class="form-label small mb-1">Catatan Riwayat</label>
                          <input
                            type="text"
                            name="catatan_riwayat"
                            class="form-control form-control-sm"
                            value="<?php echo htmlspecialchars($r['catatan_riwayat'] ?? ''); ?>"
                          >
                        </div>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm">Simpan Edit</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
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
