<?php
session_start();
date_default_timezone_set("asia/jakarta");

if (!isset($_SESSION['wisata'])) {
    header("location: ../");
    exit;
}

require_once '../config.php';
$db = new Database();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $namaInput       = trim($_POST['nama_lengkap'] ?? '');
    $emailInput      = trim($_POST['email'] ?? '');
    $telpInput       = trim($_POST['no_telp'] ?? '');
    $id_paket        = (int)($_POST['id_paket'] ?? 0);
    $tanggal_wisata  = trim($_POST['tanggal_wisata'] ?? '');
    $jumlah_peserta  = (int)($_POST['jumlah_peserta'] ?? 0);
    $catatan_riwayat = trim($_POST['catatan_riwayat'] ?? '');

    if ($namaInput === '' || $id_paket <= 0 || empty($tanggal_wisata) || $jumlah_peserta <= 0) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Lengkapi nama lengkap, tanggal wisata, dan jumlah peserta terlebih dahulu.'
        ];
        header("location: index.php?menu=paket");
        exit;
    }

    $paket = $db->fetchOne("SELECT * FROM paket_wisata WHERE id_paket = ?", [$id_paket]);
    if (!$paket) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'tidak ditemukan di database.'
        ];
        header("location: index.php?menu=paket");
        exit;
    }

    if ($jumlah_peserta > (int)$paket['kuota_max']) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Jumlah peserta melebihi kuota maksimal paket (' . (int)$paket['kuota_max'] . ' orang).'
        ];
        header("location: index.php?menu=paket");
        exit;
    }

    if (empty($_FILES["bukti_pembayaran"]["name"]) || $_FILES["bukti_pembayaran"]["error"] !== UPLOAD_ERR_OK) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Silakan upload bukti pembayaran terlebih dahulu.'
        ];
        header("location: index.php?menu=paket");
        exit;
    }

    $targetDir = "../uploads/bukti_pembayaran/";
    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $ext = strtolower(pathinfo($_FILES["bukti_pembayaran"]["name"], PATHINFO_EXTENSION));
    $allowTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    if (!in_array($ext, $allowTypes)) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Format bukti pembayaran harus berupa gambar (JPG, JPEG, PNG, GIF, WEBP).'
        ];
        header("location: index.php?menu=paket");
        exit;
    }

    // Siapkan data wisatawan khusus untuk pemesan di formulir ini
    $id_wisatawan = 0;
    try {
        if ($emailInput !== '') {
            $cekEmail = $db->fetchOne(
                "SELECT id_wisatawan FROM wisatawan WHERE email = ? ORDER BY id_wisatawan DESC LIMIT 1",
                [$emailInput]
            );
            if ($cekEmail && isset($cekEmail['id_wisatawan'])) {
                $id_wisatawan = (int)$cekEmail['id_wisatawan'];
                $db->save("wisatawan", [
                    'nama_lengkap' => $namaInput,
                    'no_telp'      => $telpInput !== '' ? $telpInput : null
                ], ['id_wisatawan' => $id_wisatawan]);
            }
        }

        if ($id_wisatawan <= 0) {
            $slugUser = preg_replace('/[^a-zA-Z0-9_]/', '', strtolower($namaInput));
            if ($slugUser === '') {
                $slugUser = 'tamu';
            }
            $usernameBaru = substr($slugUser, 0, 16) . '_' . substr((string)time(), -5) . rand(100, 999);
            $emailBaru    = $emailInput !== '' ? $emailInput : ($usernameBaru . '@tamu.local');
            $telpBaru     = $telpInput !== '' ? $telpInput : '-';
            $passBaru     = password_hash('123456', PASSWORD_DEFAULT);

            $db->insert("wisatawan", [
                'username'     => $usernameBaru,
                'password'     => $passBaru,
                'nama_lengkap' => $namaInput,
                'email'        => $emailBaru,
                'no_telp'      => $telpBaru
            ]);

            $baru = $db->fetchOne("SELECT id_wisatawan FROM wisatawan ORDER BY id_wisatawan DESC LIMIT 1");
            if ($baru && isset($baru['id_wisatawan'])) {
                $id_wisatawan = (int)$baru['id_wisatawan'];
            }
        }
    } catch (Throwable $e) {
        $id_wisatawan = 0;
    }

    if ($id_wisatawan <= 0) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Gagal menyiapkan data pemesan.'
        ];
        header("location: index.php?menu=paket");
        exit;
    }

    $fileName = time() . '_' . uniqid() . '.' . $ext;
    $targetFilePath = $targetDir . $fileName;

    if (move_uploaded_file($_FILES["bukti_pembayaran"]["tmp_name"], $targetFilePath)) {
        $hargaPaket = (float)($paket['harga'] ?? 0);
        $totalBayar = $hargaPaket * $jumlah_peserta;

        $insertData = [
            'id_wisatawan'     => $id_wisatawan,
            'id_paket'         => $id_paket,
            'tanggal_wisata'   => $tanggal_wisata,
            'jumlah_peserta'   => $jumlah_peserta,
            'catatan_riwayat'  => $catatan_riwayat !== '' ? $catatan_riwayat : null,
            'bukti_pembayaran' => $fileName,
            'status'           => 'menunggu'
        ];

        $berhasil = ($db->insert("reservasi", $insertData) === 1);

        if ($berhasil) {
            try {
                $lastRow = $db->fetchOne("SELECT id_reservasi FROM reservasi ORDER BY id_reservasi DESC LIMIT 1");
                if ($lastRow && isset($lastRow['id_reservasi'])) {
                    $lastId = (int)$lastRow['id_reservasi'];
                    try {
                        $db->save("reservasi", ['total_bayar' => $totalBayar], ['id_reservasi' => $lastId]);
                    } catch (Throwable $e) {
                        // Abaikan jika kolom belum ada
                    }
                    try {
                        $db->save("reservasi", ['status_pembayaran' => 'menunggu'], ['id_reservasi' => $lastId]);
                    } catch (Throwable $e) {
                        // Abaikan jika kolom belum ada
                    }
                }
            } catch (Throwable $e) {
                // Abaikan
            }

            unset($_SESSION['booking_terakhir']);

            $_SESSION['pesan_booking'] = [
                'type' => 'success',
                'text' => 'Booking berhasil dikirim atas nama ' . $namaInput . '! Menunggu konfirmasi admin.'
            ];
        } else {
            $_SESSION['pesan_booking'] = [
                'type' => 'danger',
                'text' => 'Gagal menyimpan data booking ke database.'
            ];
        }
    } else {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Terjadi kesalahan saat mengupload file bukti pembayaran.'
        ];
    }

    header("location: index.php?menu=paket");
    exit;
}

header("location: index.php?menu=paket");
exit;