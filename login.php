<?php
require __DIR__ . '/inc/app.php';
if (user()) redirect('dashboard.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = q('SELECT * FROM akun WHERE username = ?', [trim($_POST['username'] ?? '')])->fetch();
    if (!$a || !password_verify($_POST['password'] ?? '', $a['password_hash'])) {
        $err = 'Username atau password salah.';
    } elseif ($a['status'] === 'Menunggu') {
        $err = 'Akun Anda masih menunggu validasi Dinas Kesehatan.';
    } elseif ($a['status'] !== 'Aktif') {
        $err = 'Akun Anda berstatus ' . $a['status'] . '. Hubungi Dinas Kesehatan.';
    } else {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id_akun' => $a['id_akun'], 'username' => $a['username'], 'nama_lengkap' => $a['nama_lengkap'],
            'peran' => $a['peran'], 'id_fasilitas' => $a['id_fasilitas'],
        ];
        db()->prepare('SET @app_user = ?')->execute([$a['username']]);
        log_audit('akun', $a['id_akun'], 'Masuk', 'Login berhasil');
        redirect('dashboard.php');
    }
}

auth_start('Masuk');
?>
<section class="auth-art">
  <div class="brand"><span class="brand-mark">M</span><span class="brand-name">MedShare</span></div>
  <div>
    <h1>Obat yang berlebih di satu tempat, sampai ke tempat yang kekurangan.</h1>
    <p>Integrasi data stok obat antarfasilitas kesehatan untuk mengurangi obat kedaluwarsa dan kekosongan obat di daerah terpencil.</p>
  </div>
  <div class="swatches" aria-hidden="true">
    <span style="background:#EEE8DF"></span><span style="background:#C4BCB0"></span><span style="background:#2C365A;border-color:#EEE8DF"></span>
  </div>
</section>
<section class="auth-panel">
  <div class="auth-card">
    <h2>Masuk</h2>
    <p class="lead">Gunakan akun petugas farmasi atau Dinas Kesehatan.</p>
    <?php if ($err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endif; ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <div><label for="u">Username</label><input id="u" name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>"></div>
      <div><label for="p">Password</label><input id="p" type="password" name="password" required></div>
      <button class="btn" type="submit">Masuk</button>
    </form>
    <p style="margin-top:18px">Fasilitas belum terdaftar? <a href="register.php"><b>Daftarkan fasilitas</b></a></p>
  </div>
</section>
<?php auth_end();
