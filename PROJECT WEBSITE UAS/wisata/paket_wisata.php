<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
date_default_timezone_set("asia/jakarta");

if (!isset($_SESSION['wisata'])) {
    header("location: ../");
    exit;
}

require_once '../config.php';
$db = new Database();

// Proses submit formulir booking jika metode POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $sessionWisata   = is_array($_SESSION['wisata']) ? $_SESSION['wisata'] : [];
    $id_wisatawan    = (int)($sessionWisata['id_wisatawan'] ?? ($sessionWisata['id'] ?? 0));
    $id_paket        = (int)($_POST['id_paket'] ?? 0);
    $tanggal_wisata  = trim($_POST['tanggal_wisata'] ?? '');
    $jumlah_peserta  = (int)($_POST['jumlah_peserta'] ?? 0);
    $catatan_riwayat = trim($_POST['catatan_riwayat'] ?? '');

    if ($id_paket <= 0 || empty($tanggal_wisata) || $jumlah_peserta <= 0) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Lengkapi tanggal wisata dan jumlah peserta terlebih dahulu.'
        ];
        header("location: index.php?menu=paket");
        exit;
    }

    $paket = $db->fetchOne("SELECT id_paket, harga, kuota_max FROM paket_wisata WHERE id_paket = ?", [$id_paket]);
    if (!$paket) {
        $_SESSION['pesan_booking'] = [
            'type' => 'danger',
            'text' => 'Paket wisata tidak ditemukan di database.'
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

    $fileName = time() . '_' . uniqid() . '.' . $ext;
    $targetFilePath = $targetDir . $fileName;

    if (move_uploaded_file($_FILES["bukti_pembayaran"]["tmp_name"], $targetFilePath)) {
        $total_bayar = (float)$paket['harga'] * $jumlah_peserta;

        $insertData = [
            'id_wisatawan'     => $id_wisatawan,
            'id_paket'         => $id_paket,
            'tanggal_wisata'   => $tanggal_wisata,
            'jumlah_peserta'   => $jumlah_peserta,
            'total_bayar'      => $total_bayar,
            'catatan_riwayat'  => $catatan_riwayat,
            'bukti_pembayaran' => $fileName,
            'status'           => 'menunggu'
        ];

        if ($db->insert("reservasi", $insertData) === 1) {
            $_SESSION['pesan_booking'] = [
                'type' => 'success',
                'text' => 'Booking berhasil dikirim! Silakan tunggu konfirmasi dari admin.'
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

// Ambil semua data paket wisata dari database arum_jeram
$paketData = [];
try {
    $paketData = $db->queryAll("SELECT * FROM paket_wisata ORDER BY id_paket ASC");
} catch (Exception $e) {
    echo '<div class="alert alert-danger m-3">Error query paket: ' . htmlspecialchars($e->getMessage()) . '</div>';
}

$imgPerahu = '../pengenalan%20arum%20jram%201.jpeg';
$imgQris   = '../assets/img/qris_scan.png';

$userSession = is_array($_SESSION['wisata']) ? $_SESSION['wisata'] : [];
$namaLengkap = $userSession['nama_lengkap'] ?? ($userSession['nama'] ?? '');
$emailUser   = $userSession['email'] ?? '';
$noTelpUser  = $userSession['no_telp'] ?? ($userSession['telepon'] ?? '');
?>

<div class="mb-4">
  <h2 class="mb-4 text-center">Tabel &amp; Daftar Paket Arung Jeram</h2>

  <?php if (empty($paketData)) : ?>
    <div class="alert alert-warning text-center">
      Data belum tersedia di database.
    </div>
  <?php else : ?>
    <!-- Tabel Data Paket dari Database -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-primary text-white">
        <h5 class="mb-0">Data Paket Wisata (Database: arum_jeram)</h5>
      </div>
      <div class="card-body table-responsive">
        <table class="table table-bordered table-striped table-hover align-middle mb-0">
          <thead class="table-dark">
            <tr>
              <th>No</th>
              <th>ID Paket</th>
              <th>Nama Paket</th>
              <th>Jarak (Km)</th>
              <th>Durasi (Jam)</th>
              <th>Harga / Orang</th>
              <th>Kuota Max</th>
              <th>Jam Keberangkatan</th>
              <th>Fasilitas</th>
              <th>Warna</th>
              <th>Deskripsi</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php $no = 1; foreach ($paketData as $paket) :
              $warna = htmlspecialchars($paket['warna'] ?? 'hijau');
              $idPkt = (int)$paket['id_paket'];
            ?>
              <tr>
                <td><?php echo $no++; ?></td>
                <td>#<?php echo $idPkt; ?></td>
                <td class="fw-bold"><?php echo htmlspecialchars($paket['nama_paket']); ?></td>
                <td><?php echo htmlspecialchars($paket['jarak']); ?> Km</td>
                <td><?php echo htmlspecialchars($paket['durasi']); ?> Jam</td>
                <td class="fw-bold">Rp. <?php echo number_format((float)$paket['harga'], 0, ',', '.'); ?></td>
                <td><?php echo htmlspecialchars($paket['kuota_max']); ?> orang</td>
                <td><?php echo date('H:i', strtotime($paket['jam_keberangkatan'])); ?> WIB</td>
                <td><?php echo nl2br(htmlspecialchars($paket['fasilitas'])); ?></td>
                <td><span class="badge bg-secondary"><?php echo $warna; ?></span></td>
                <td><?php echo !empty($paket['deskripsi']) ? nl2br(htmlspecialchars($paket['deskripsi'])) : '-'; ?></td>
                <td class="text-center">
                  <button
                    type="button"
                    class="btn btn-sm btn-success text-nowrap"
                    data-bs-toggle="collapse"
                    data-bs-target="#formBooking<?php echo $idPkt; ?>"
                  >
                    Booking
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Formulir Booking per Paket -->
    <?php foreach ($paketData as $paket) :
      $warna = htmlspecialchars($paket['warna'] ?? 'hijau');
      $idPkt = (int)$paket['id_paket'];
    ?>
      <div id="formBooking<?php echo $idPkt; ?>" class="collapse my-4 form-booking">
        <div class="card shadow-sm">
          <div class="card-header text-center bg-success text-white">
            <h5 class="mb-0">Formulir Booking - <?php echo htmlspecialchars($paket['nama_paket']); ?></h5>
          </div>
          <div class="card-body">
            <form action="" method="POST" enctype="multipart/form-data">
              <div class="row g-4">
                <div class="col-md-6">
                  <input type="hidden" name="id_paket" value="<?php echo $idPkt; ?>">
                  <input type="hidden" name="harga_per_orang" value="<?php echo htmlspecialchars($paket['harga']); ?>">

                  <div class="mb-3">
                    <label for="namaLengkap<?php echo $idPkt; ?>" class="form-label">Nama Lengkap</label>
                    <input type="text" class="form-control" id="namaLengkap<?php echo $idPkt; ?>" name="nama_lengkap" value="<?php echo htmlspecialchars($namaLengkap); ?>" required>
                  </div>
                  <div class="mb-3">
                    <label for="email<?php echo $idPkt; ?>" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email<?php echo $idPkt; ?>" name="email" value="<?php echo htmlspecialchars($emailUser); ?>" required>
                  </div>
                  <div class="mb-3">
                    <label for="noTelp<?php echo $idPkt; ?>" class="form-label">No. Telp</label>
                    <input type="tel" class="form-control" id="noTelp<?php echo $idPkt; ?>" name="no_telp" value="<?php echo htmlspecialchars($noTelpUser); ?>" required>
                  </div>
                  <div class="mb-3">
                    <label for="tanggalWisata<?php echo $idPkt; ?>" class="form-label">Tanggal Wisata</label>
                    <input type="date" class="form-control" id="tanggalWisata<?php echo $idPkt; ?>" name="tanggal_wisata" required>
                  </div>
                  <div class="mb-3">
                    <label for="jumlahPeserta<?php echo $idPkt; ?>" class="form-label">Jumlah Peserta</label>
                    <input type="number" class="form-control" id="jumlahPeserta<?php echo $idPkt; ?>" name="jumlah_peserta" min="1" max="<?php echo htmlspecialchars($paket['kuota_max']); ?>" required>
                  </div>
                  <div class="mb-3">
                    <label for="catatanRiwayat<?php echo $idPkt; ?>" class="form-label">Catatan Riwayat</label>
                    <textarea class="form-control" id="catatanRiwayat<?php echo $idPkt; ?>" name="catatan_riwayat" rows="3"></textarea>
                  </div>
                </div>
                <div class="col-md-6 text-center d-flex flex-column justify-content-center">
                  <div>
                    <img src="<?php echo htmlspecialchars($imgQris, ENT_QUOTES, 'UTF-8'); ?>" alt="Scan QRIS untuk Pembayaran" class="img-thumbnail mb-2" style="max-width: 210px;">
                    <p class="mb-3">Scan QRIS di atas untuk melakukan pembayaran</p>
                  </div>
                  <div class="mb-3 text-start">
                    <label for="buktiPembayaran<?php echo $idPkt; ?>" class="form-label">Upload Bukti Pembayaran</label>
                    <input type="file" class="form-control" id="buktiPembayaran<?php echo $idPkt; ?>" name="bukti_pembayaran" accept="image/*" required>
                  </div>
                  <button type="submit" class="btn btn-success w-100 fw-semibold">Kirim</button>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>