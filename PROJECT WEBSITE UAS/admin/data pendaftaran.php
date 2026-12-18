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
$conn = $db->conn ?? $db->db ?? $db->koneksi ?? null;

$pesanAlert = "";

// Hapus data pendaftaran
if (isset($_GET['hapus']) && $conn) {
  $idHapus = (int) $_GET['hapus'];
  $stmt = $conn->prepare("DELETE FROM pendaftaran_wisata WHERE id = ?");
  if ($stmt) {
    $stmt->bind_param("i", $idHapus);
    if ($stmt->execute()) {
      $pesanAlert = "<div class='alert alert-success'>Data pendaftaran berhasil dihapus.</div>";
    }
    $stmt->close();
  }
}

// Edit / Update data pendaftaran
if (isset($_POST['update_pendaftaran']) && $conn) {
  $idEdit = (int) $_POST['id'];
  $usernameEdit = trim($_POST['username']);
  $pemberitahuanEdit = trim($_POST['pemberitahuan']);

  $stmt = $conn->prepare("UPDATE pendaftaran_wisata SET username = ?, pemberitahuan = ? WHERE id = ?");
  if ($stmt) {
    $stmt->bind_param("ssi", $usernameEdit, $pemberitahuanEdit, $idEdit);
    if ($stmt->execute()) {
      $pesanAlert = "<div class='alert alert-success'>Data pendaftaran berhasil diperbarui.</div>";
    }
    $stmt->close();
  }
}

// Ambil data untuk form edit jika tombol Edit diklik
$dataEdit = null;
if (isset($_GET['edit']) && $conn) {
  $idFormEdit = (int) $_GET['edit'];
  $stmt = $conn->prepare("SELECT * FROM pendaftaran_wisata WHERE id = ?");
  if ($stmt) {
    $stmt->bind_param("i", $idFormEdit);
    $stmt->execute();
    $resEdit = $stmt->get_result();
    $dataEdit = $resEdit->fetch_assoc();
    $stmt->close();
  }
}

// Ambil semua data pendaftaran
$rows = [];
if ($conn) {
  $res = $conn->query("SELECT * FROM pendaftaran_wisata ORDER BY id DESC");
  if ($res) {
    while ($r = $res->fetch_assoc()) {
      $rows[] = $r;
    }
  }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Wisata | Data Pendaftaran</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" crossorigin="anonymous" />
  <link rel="stylesheet" href="../assets/css/adminlte.css" />
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
  <div class="app-wrapper">
    <nav class="app-header navbar navbar-expand bg-body">
      <div class="container-fluid">
        <ul class="navbar-nav">
          <li class="nav-item">
            <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button">
              <i class="bi bi-list"></i>
            </a>
          </li>
          <li class="nav-item d-none d-md-block">
            <a href="index.php" class="nav-link">Dashboard</a>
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
          <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" data-accordion="false">
            <li class="nav-item">
              <a href="data_wisatawan.php" class="nav-link">
                <i class="nav-icon bi bi-people"></i>
                <p>Data Wisatawan</p>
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
            <div class="col-sm-6"><h1 class="mb-0 fs-3">Data Pendaftaran</h1></div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Data Pendaftaran</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="app-content">
        <div class="container-fluid">
          <?php echo $pesanAlert; ?>

          <?php if ($dataEdit) { ?>
            <div class="card card-warning mb-4">
              <div class="card-header"><h3 class="card-title">Edit Data Pendaftaran #<?php echo (int) $dataEdit['id']; ?></h3></div>
              <form method="post" action="data_pendaftaran.php">
                <div class="card-body">
                  <input type="hidden" name="id" value="<?php echo (int) $dataEdit['id']; ?>">
                  <div class="mb-3">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($dataEdit['username']); ?>" required>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Pemberitahuan</label>
                    <textarea name="pemberitahuan" class="form-control" rows="3" required><?php echo htmlspecialchars($dataEdit['pemberitahuan']); ?></textarea>
                  </div>
                </div>
                <div class="card-footer">
                  <button type="submit" name="update_pendaftaran" class="btn btn-primary">Simpan Perubahan</button>
                  <a href="data_pendaftaran.php" class="btn btn-secondary">Batal</a>
                </div>
              </form>
            </div>
          <?php } ?>

          <div class="card">
            <div class="card-header">
              <h3 class="card-title">Daftar Pemberitahuan Login Wisata (Total: <?php echo count($rows); ?>)</h3>
            </div>
            <div class="card-body table-responsive">
              <table class="table table-bordered table-striped align-middle">
                <thead>
                  <tr>
                    <th style="width: 60px;">No</th>
                    <th style="width: 150px;">Username</th>
                    <th>Pemberitahuan</th>
                    <th style="width: 170px;">Waktu</th>
                    <th style="width: 160px;">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (count($rows) > 0) { ?>
                    <?php $no = 1; foreach ($rows as $row) { ?>
                      <tr>
                        <td><?php echo $no++; ?></td>
                        <td><?php echo htmlspecialchars($row['username']); ?></td>
                        <td><?php echo htmlspecialchars($row['pemberitahuan']); ?></td>
                        <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                        <td>
                          <a href="data_pendaftaran.php?edit=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-warning">
                            <i class="bi bi-pencil-square"></i> Edit
                          </a>
                          <a href="data_pendaftaran.php?hapus=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus data ini?');">
                            <i class="bi bi-trash"></i> Hapus
                          </a>
                        </td>
                      </tr>
                    <?php } ?>
                  <?php } else { ?>
                    <tr>
                      <td colspan="5" class="text-center text-muted">Belum ada data pendaftaran wisata.</td>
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

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
  <script src="./js/adminlte.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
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
    });
  </script>
</body>
</html>