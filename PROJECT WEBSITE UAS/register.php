<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
date_default_timezone_set("Asia/Jakarta");

require_once 'config.php';
$db = new Database();

// Pastikan kolom email, no_telepon, jenis_kelamin ada di tabel users
$cols = $db->queryAll("SHOW COLUMNS FROM `users`");
$kolomAda = [];
foreach ($cols as $c) {
    if (isset($c['Field'])) {
        $kolomAda[] = $c['Field'];
    }
}
if (!in_array('email', $kolomAda, true)) {
    $db->queryAll("ALTER TABLE `users` ADD COLUMN `email` VARCHAR(150) NULL DEFAULT NULL");
}
if (!in_array('no_telepon', $kolomAda, true)) {
    $db->queryAll("ALTER TABLE `users` ADD COLUMN `no_telepon` VARCHAR(30) NULL DEFAULT NULL");
}
if (!in_array('jenis_kelamin', $kolomAda, true)) {
    $db->queryAll("ALTER TABLE `users` ADD COLUMN `jenis_kelamin` VARCHAR(20) NULL DEFAULT NULL");
}

$pesan = "";
$old = [
    'username' => '',
    'email' => '',
    'no_telepon' => '',
    'jenis_kelamin' => '',
];

if (isset($_POST['daftar'])) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $noTelepon = trim($_POST['no_telepon'] ?? '');
    $jenisKelamin = trim($_POST['jenis_kelamin'] ?? '');
    $password = $_POST['password'] ?? '';

    $old = [
        'username' => $username,
        'email' => $email,
        'no_telepon' => $noTelepon,
        'jenis_kelamin' => $jenisKelamin,
    ];

    if ($username === '' || $email === '' || $noTelepon === '' || $jenisKelamin === '' || $password === '') {
        $pesan = "<div class='alert alert-danger py-2 small'>Semua kolom wajib diisi.</div>";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesan = "<div class='alert alert-danger py-2 small'>Format email tidak valid.</div>";
    } else {
        $cek = $db->fetchOne("SELECT id FROM `users` WHERE `user` = ? LIMIT 1", [$username]);
        if ($cek) {
            $pesan = "<div class='alert alert-warning py-2 small'>Username sudah dipakai.</div>";
        } else {
            $simpan = $db->insert("users", [
                'user' => $username,
                'password' => $password,
                'role' => 'wisata',
                'email' => $email,
                'no_telepon' => $noTelepon,
                'jenis_kelamin' => $jenisKelamin,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if ($simpan > 0) {
                $pesan = "<div class='alert alert-success py-2 small'>Registrasi berhasil! Data sudah tersimpan. <a href='index.php' class='alert-link fw-semibold'>Login di sini</a></div>";
                $old = ['username' => '', 'email' => '', 'no_telepon' => '', 'jenis_kelamin' => ''];
            } else {
                $pesan = "<div class='alert alert-danger py-2 small'>Gagal menyimpan data registrasi.</div>";
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Register | WISATA Arung Jeram</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" crossorigin="anonymous" />
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-color: #e9ecef;
        }
        .box-register {
            width: 100%;
            max-width: 420px;
            background: rgba(255, 255, 255, 0.94);
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 14px 35px rgba(0, 0, 0, 0.3);
        }
    </style>
</head>
<body>
    <div class="box-register">
        <h1 class="h5 fw-bold text-center mb-1">WISATA Arung Jeram</h1>

        <?php echo $pesan; ?>

        <form method="post" action="register.php">
            <div class="mb-3">
                <label class="form-label">Username </label>
                <input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($old['username'], ENT_QUOTES, 'UTF-8'); ?>" required />
            </div>

            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($old['email'], ENT_QUOTES, 'UTF-8'); ?>" required />
            </div>

            <div class="mb-3">
                <label class="form-label">No. Telp</label>
                <input type="text" name="no_telepon" class="form-control" value="<?php echo htmlspecialchars($old['no_telepon'], ENT_QUOTES, 'UTF-8'); ?>" required />
            </div>

            <div class="mb-3">
                <label class="form-label">Jenis Kelamin</label>
                <select name="jenis_kelamin" class="form-select" required>
                    <option value="">-- Pilih Jenis Kelamin --</option>
                    <option value="Laki-laki" <?php echo $old['jenis_kelamin'] === 'Laki-laki' ? 'selected' : ''; ?>>Laki-laki</option>
                    <option value="Perempuan" <?php echo $old['jenis_kelamin'] === 'Perempuan' ? 'selected' : ''; ?>>Perempuan</option>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required />
            </div>

            <button type="submit" name="daftar" class="btn btn-primary w-100 fw-semibold">Daftar</button>
        </form>

        <div class="text-center mt-3 small">
            Sudah punya akun? <a href="index.php">Login</a>
        </div>
    </div>
</body>
</html>