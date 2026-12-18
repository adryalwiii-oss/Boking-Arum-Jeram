<?php
session_start();
date_default_timezone_set("Asia/Jakarta");

if (!isset($_SESSION['admin'])) {
  header("Location: ../");
  exit;
}

require_once '../config.php';
$db = new Database();

$aturanDefault = "- Datang ke basecamp/lokasi minimal 30 menit sebelum jadwal.\n"
  . "- Kenakan pakaian nyaman & sandal bertali/sepatu air.\n"
  . "- Wajib memakai pelampung dan helm serta mematuhi arahan pemandu & aturan wisata.";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $idPembayaran  = (int)($_POST['id_pembayaran'] ?? 0);
  $idReservasi   = (int)($_POST['id_reservasi'] ?? 0);
  $idPemandu     = (int)($_POST['id_pemandu'] ?? 0);
  $isiPengumuman = trim($_POST['catatan_pengumuman'] ?? '');
  $aturanWisata  = trim($_POST['aturan_wisata'] ?? '');
  $sekarang      = date("Y-m-d H:i:s");

  if ($idPembayaran <= 0 || $idReservasi <= 0 || $idPemandu <= 0) {
    header("Location: index.php?pesan=" . urlencode("Pilih pemandu terlebih dahulu sebelum konfirmasi lunas."));
    exit;
  }

  $db->save("pembayaran", [
    "status_bayar"       => "lunas",
    "tanggal_konfirmasi" => $sekarang
  ], ["id_pembayaran" => $idPembayaran]);

  $db->save("reservasi", [
    "status_reservasi" => "lunas",
    "id_pemandu"       => $idPemandu
  ], ["id_reservasi" => $idReservasi]);

  $info = $db->fetchOne("
    SELECT r.kode_booking, w.nama_lengkap AS nama_wisatawan,
           pm.nama_pemandu, pm.no_hp AS hp_pemandu
    FROM reservasi r
    JOIN wisatawan w ON r.id_wisatawan = w.id_wisatawan
    JOIN pemandu pm ON pm.id_pemandu = ?
    WHERE r.id_reservasi = ?
  ", [$idPemandu, $idReservasi]);

  $judul = "Pengumuman Berhasil - " . ($info['nama_wisatawan'] ?? 'Wisatawan') . " (" . ($info['kode_booking'] ?? '') . ")";
  if ($isiPengumuman === '') {
    $isiPengumuman = "Pembayaran telah dikonfirmasi LUNAS. Pemandu Anda: " . ($info['nama_pemandu'] ?? '-') . " (" . ($info['hp_pemandu'] ?? '-') . ").";
  }
  if ($aturanWisata === '') {
    $aturanWisata = $aturanDefault;
  }

  $cekPengumuman = $db->get("pengumuman", ["id_reservasi" => $idReservasi]);
  if ($cekPengumuman) {
    $db->save("pengumuman", [
      "id_pemandu"        => $idPemandu,
      "judul_pengumuman"  => $judul,
      "isi_pengumuman"    => $isiPengumuman,
      "aturan_wisata"     => $aturanWisata,
      "status_pengumuman" => "berhasil"
    ], ["id_reservasi" => $idReservasi]);
  } else {
    $db->insert("pengumuman", [
      "id_reservasi"      => $idReservasi,
      "id_pemandu"        => $idPemandu,
      "judul_pengumuman"  => $judul,
      "isi_pengumuman"    => $isiPengumuman,
      "aturan_wisata"     => $aturanWisata,
      "status_pengumuman" => "berhasil"
    ]);
  }

  header("Location: index.php?pesan=" . urlencode("Pembayaran dikonfirmasi LUNAS, pemandu ditambahkan, serta pengumuman & aturan wisata berhasil dipublikasikan."));
  exit;
}