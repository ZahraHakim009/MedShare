<?php
// =====================================================================
// MedShare - pemasang database otomatis
// Membuat (ulang) database `medshare` dari database/medshare.sql
// tanpa perlu membuka phpMyAdmin. Hanya bisa dibuka dari komputer
// yang sama (localhost), karena tindakan ini menghapus data lama.
// =====================================================================
session_start();

$lokal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
      && empty($_SERVER['HTTP_X_FORWARDED_FOR'])
      && empty($_SERVER['HTTP_CF_CONNECTING_IP']);
if (!$lokal) {
    http_response_code(403);
    exit('Halaman pemasangan hanya bisa dibuka dari komputer server (localhost).');
}

$CFG = require __DIR__ . '/config.php';
$berkas = __DIR__ . '/database/medshare.sql';

// Pecah isi file SQL menjadi perintah satu per satu.
// Mengikuti perintah DELIMITER (untuk trigger) dan mengabaikan komentar,
// tanpa memotong teks di dalam tanda kutip.
function pecah_sql($sql) {
    $hasil = [];
    $delim = ';';
    $buf = '';
    $n = strlen($sql);
    $i = 0;
    $awalBaris = true;
    while ($i < $n) {
        $c = $sql[$i];
        if ($awalBaris && preg_match('/\GDELIMITER[ \t]+(\S+)[^\n]*\n?/Ai', $sql, $m, 0, $i)) {
            if (trim($buf) !== '') $hasil[] = trim($buf);
            $buf = '';
            $delim = $m[1];
            $i += strlen($m[0]);
            continue;
        }
        $awalBaris = false;
        if ($c === "'" || $c === '"' || $c === '`') {
            $j = $i + 1;
            while ($j < $n) {
                if ($sql[$j] === '\\' && $c !== '`') { $j += 2; continue; }
                if ($sql[$j] === $c) {
                    if ($j + 1 < $n && $sql[$j + 1] === $c) { $j += 2; continue; }
                    break;
                }
                $j++;
            }
            $buf .= substr($sql, $i, $j - $i + 1);
            $i = $j + 1;
            continue;
        }
        if (($c === '-' && substr($sql, $i, 2) === '--' && ($i + 2 >= $n || ctype_space($sql[$i + 2]))) || $c === '#') {
            $j = strpos($sql, "\n", $i);
            $i = $j === false ? $n : $j;
            continue;
        }
        if ($c === '/' && substr($sql, $i, 2) === '/*') {
            $j = strpos($sql, '*/', $i + 2);
            $i = $j === false ? $n : $j + 2;
            continue;
        }
        if (substr($sql, $i, strlen($delim)) === $delim) {
            if (trim($buf) !== '') $hasil[] = trim($buf);
            $buf = '';
            $i += strlen($delim);
            continue;
        }
        if ($c === "\n") $awalBaris = true;
        $buf .= $c;
        $i++;
    }
    if (trim($buf) !== '') $hasil[] = trim($buf);
    return $hasil;
}

if (empty($_SESSION['setup_token'])) $_SESSION['setup_token'] = bin2hex(random_bytes(16));

$pesan = null; $gagal = null; $sudahAda = null;
try {
    $pdo = new PDO("mysql:host={$CFG['db_host']};port={$CFG['db_port']};charset=utf8mb4",
                   $CFG['db_user'], $CFG['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $sudahAda = (bool)$pdo->query("SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $pdo->quote($CFG['db_name']))->fetchColumn();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['setup_token'], (string)($_POST['token'] ?? ''))) throw new RuntimeException('Sesi kedaluwarsa. Muat ulang halaman.');
        if ($sudahAda && empty($_POST['yakin'])) throw new RuntimeException('Centang konfirmasi bahwa database lama boleh dihapus.');
        if (!is_readable($berkas)) throw new RuntimeException('File database/medshare.sql tidak ditemukan.');
        $jumlah = 0;
        foreach (pecah_sql(file_get_contents($berkas)) as $perintah) {
            $st = $pdo->query($perintah);
            if ($st) $st->closeCursor();
            $jumlah++;
        }
        $pesan = "Database berhasil dipasang ($jumlah perintah SQL dijalankan).";
        $sudahAda = true;
    }
} catch (PDOException $ex) {
    $gagal = 'MySQL belum bisa dihubungi atau menolak perintah: ' . $ex->getMessage()
           . ' — pastikan MySQL di XAMPP Control Panel sudah Start, dan user/password di config.php benar.';
} catch (RuntimeException $ex) {
    $gagal = $ex->getMessage();
}
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pasang Database · MedShare</title>
<style>
  body { font-family: system-ui, sans-serif; background: #EEE8DF; color: #2C365A; margin: 0; padding: 48px 20px; }
  .kartu { max-width: 560px; margin: 0 auto; background: #F7F3ED; border: 1px solid #D9D1C5; border-radius: 16px; padding: 32px; }
  h1 { margin: 0 0 8px; font-size: 26px; }
  p { line-height: 1.55; }
  .ok { background: #E3EEE4; color: #2F5D3A; padding: 12px 14px; border-radius: 10px; }
  .err { background: #F5E1DD; color: #8A2E22; padding: 12px 14px; border-radius: 10px; }
  .warn { background: #F4ECD9; color: #7A5A14; padding: 12px 14px; border-radius: 10px; }
  button, .btn { background: #2C365A; color: #fff; border: 0; border-radius: 999px; padding: 11px 22px; font-size: 15px; cursor: pointer; text-decoration: none; display: inline-block; }
  label { display: block; margin: 14px 0; }
  code { background: #E7E0D5; padding: 1px 5px; border-radius: 4px; }
</style>
</head>
<body>
<div class="kartu">
  <h1>Pasang database MedShare</h1>
  <p>Halaman ini membuat database <code><?= e($CFG['db_name']) ?></code> beserta tabel, view, trigger, dan data simulasinya dari <code>database/medshare.sql</code>.</p>

  <?php if ($pesan): ?>
    <p class="ok"><?= e($pesan) ?></p>
    <p>Masuk dengan akun contoh <code>dinkes</code> / <code>dinkes123</code> atau <code>fk01</code> / <code>medshare123</code>.</p>
    <a class="btn" href="login.php">Buka MedShare</a>
  <?php else: ?>
    <?php if ($gagal): ?><p class="err"><?= e($gagal) ?></p><?php endif; ?>
    <?php if ($sudahAda): ?><p class="warn">Database <code><?= e($CFG['db_name']) ?></code> sudah ada. Memasang ulang akan <b>menghapus semua data di dalamnya</b> dan mengembalikannya ke data simulasi awal.</p><?php endif; ?>
    <?php if ($sudahAda !== null): ?>
    <form method="post">
      <input type="hidden" name="token" value="<?= e($_SESSION['setup_token']) ?>">
      <?php if ($sudahAda): ?><label><input type="checkbox" name="yakin" value="1"> Saya paham data lama akan dihapus.</label><?php endif; ?>
      <button type="submit"><?= $sudahAda ? 'Pasang ulang database' : 'Pasang database' ?></button>
    </form>
    <?php endif; ?>
  <?php endif; ?>
</div>
</body>
</html>
