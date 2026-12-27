<?php
// =====================================================================
// MedShare - inti aplikasi: koneksi database, sesi, keamanan, helper,
// dan kerangka tampilan (sidebar + header).
// =====================================================================
session_start();
date_default_timezone_set('Asia/Jakarta');

$CFG = require __DIR__ . '/../config.php';

try {
    $pdo = new PDO(
        "mysql:host={$CFG['db_host']};port={$CFG['db_port']};dbname={$CFG['db_name']};charset=utf8mb4",
        $CFG['db_user'],
        $CFG['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $ex) {
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>MedShare - Database belum siap</title>'
       . '<body style="font-family:sans-serif;background:#EEE8DF;color:#2C365A;padding:40px">'
       . '<h2>Database MedShare belum bisa dihubungi</h2>'
       . '<p>Pastikan MySQL di XAMPP sudah <b>Start</b>, lalu buka <a href="setup.php">setup.php</a> untuk memasang database secara otomatis (atau impor <code>database/medshare.sql</code> lewat phpMyAdmin).</p>'
       . '<p>Pesan: ' . htmlspecialchars($ex->getMessage()) . '</p></body>';
    exit;
}

// Samakan collation koneksi web dengan collation saat view dibuat.
// phpMyAdmin biasanya membuat view dengan utf8mb4_unicode_ci, sedangkan PHP
// memakai bawaan server (utf8mb4_general_ci). Bila berbeda, MySQL menolak
// membandingkan teks ("Illegal mix of collations").
$vc = $pdo->query("SELECT CHARACTER_SET_CLIENT AS cs, COLLATION_CONNECTION AS co
                   FROM information_schema.VIEWS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'v_analisis_stok'")->fetch();
if ($vc && preg_match('/^\w+$/', $vc['cs']) && preg_match('/^\w+$/', $vc['co'])) {
    $pdo->exec("SET NAMES {$vc['cs']} COLLATE {$vc['co']}");
}

// Nama pengguna web dipakai trigger untuk kolom log_audit.oleh
if (!empty($_SESSION['user'])) {
    $pdo->prepare('SET @app_user = ?')->execute([$_SESSION['user']['username']]);
}

// ---------------------------------------------------------------------
// Helper umum
// ---------------------------------------------------------------------
function db() { global $pdo; return $pdo; }
function q($sql, $params = []) { $s = db()->prepare($sql); $s->execute($params); return $s; }
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect($url) { header('Location: ' . $url); exit; }
function flash($msg, $type = 'ok') { $_SESSION['flash'][] = [$type, $msg]; }

function user() { return isset($_SESSION['user']) ? $_SESSION['user'] : null; }
function is_dinkes() { return user() && user()['peran'] === 'Dinas Kesehatan'; }
function my_fk() { return user() ? user()['id_fasilitas'] : null; }

function require_login() { if (!user()) redirect('login.php'); }
function require_petugas() {
    require_login();
    if (is_dinkes()) { flash('Halaman ini untuk petugas farmasi fasilitas.', 'error'); redirect('dashboard.php'); }
}
function require_dinkes() {
    require_login();
    if (!is_dinkes()) { flash('Halaman ini khusus Dinas Kesehatan.', 'error'); redirect('dashboard.php'); }
}

function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || !hash_equals(csrf_token(), (string)$_POST['csrf'])) {
        http_response_code(400);
        exit('Sesi formulir kedaluwarsa. Kembali dan muat ulang halaman.');
    }
}

function num($n, $d = 0) { return $n === null || $n === '' ? '–' : number_format((float)$n, $d, ',', '.'); }
function tgl($d) {
    if (!$d) return '–';
    $b = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $t = strtotime($d);
    return date('j', $t) . ' ' . $b[date('n', $t) - 1] . ' ' . date('Y', $t);
}
function tglwaktu($d) { return $d ? tgl($d) . ', ' . date('H:i', strtotime($d)) : '–'; }
function bulan_label($d) {
    $b = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $t = strtotime($d);
    return $b[date('n', $t) - 1] . ' ' . date('Y', $t);
}

// Lencana status dengan warna semantik
function badge($status) {
    $map = [
        'Aman' => 'ok', 'Surplus' => 'warn', 'Defisit' => 'bad', 'Stock out' => 'out',
        'Direkomendasikan' => 'info', 'Disetujui' => 'ocean', 'Dikirim' => 'warn',
        'Diterima' => 'ok', 'Ditolak' => 'out',
        'Menunggu' => 'muted', 'Setuju' => 'ok', 'Tolak' => 'out',
        'Aktif' => 'ok', 'Terverifikasi' => 'ok', 'Nonaktif' => 'muted',
    ];
    $c = isset($map[$status]) ? $map[$status] : 'muted';
    return '<span class="badge badge-' . $c . '">' . e($status) . '</span>';
}

// Ubah pesan error MySQL/MariaDB menjadi kalimat yang ramah
function db_error_message(PDOException $ex) {
    $info = $ex->errorInfo;
    $code = isset($info[1]) ? (int)$info[1] : 0;
    if ($code === 1644) return $info[2];                         // SIGNAL dari trigger
    if ($code === 4025 || $code === 3819) return 'Data ditolak validasi database (misalnya stok negatif, atau stok > 0 tanpa nomor batch/tanggal kedaluwarsa).';
    if ($code === 1062) return 'Data yang sama sudah ada.';
    if ($code === 1452) return 'Kode obat atau fasilitas tidak dikenal.';
    return 'Terjadi kesalahan database: ' . $ex->getMessage();
}

function param() { return q('SELECT * FROM parameter WHERE id = 1')->fetch(); }
function daftar_obat() { return q('SELECT * FROM obat ORDER BY id_obat')->fetchAll(); }
function kek($k) { return $k === '-' ? '' : $k; }
function nama_obat($o) { return $o['nama_generik'] . ' ' . ($o['kekuatan'] !== '-' ? $o['kekuatan'] : '') ; }
function fasilitas($id) { return q('SELECT * FROM fasilitas WHERE id_fasilitas = ?', [$id])->fetch(); }

function log_audit($tabel, $ref, $aksi, $detail) {
    $oleh = user() ? user()['username'] : 'publik';
    q('INSERT INTO log_audit (nama_tabel, id_referensi, aksi, detail, oleh) VALUES (?,?,?,?,?)',
      [$tabel, (string)$ref, $aksi, $detail, $oleh]);
}

// Daftar fasilitas terverifikasi untuk tombol pilihan (dinkes), lengkap dengan nama & username
function fasilitas_terverifikasi() {
    return q("SELECT f.id_fasilitas, f.nama_fasilitas,
                     (SELECT a.username FROM akun a WHERE a.id_fasilitas = f.id_fasilitas ORDER BY a.id_akun LIMIT 1) AS username
              FROM fasilitas f WHERE f.status_verifikasi = 'Terverifikasi' ORDER BY f.id_fasilitas")->fetchAll();
}
function label_fasilitas($d) {
    return $d['id_fasilitas'] . ' · ' . trim(str_replace('(simulasi)', '', $d['nama_fasilitas']));
}
// Pemberitahuan fasilitas yang belum tampil karena belum divalidasi dinkes
function info_fasilitas_menunggu() {
    $m = q("SELECT f.id_fasilitas, f.nama_fasilitas, a.username FROM fasilitas f
            LEFT JOIN akun a ON a.id_fasilitas = f.id_fasilitas
            WHERE f.status_verifikasi = 'Menunggu' ORDER BY f.id_fasilitas")->fetchAll();
    if (!$m) return '';
    $daftar = array_map(function ($x) { return e($x['id_fasilitas'] . ' ' . $x['nama_fasilitas'] . ($x['username'] ? ' (' . $x['username'] . ')' : '')); }, $m);
    return '<div class="flash flash-info">Belum tampil karena masih menunggu validasi: <b>' . implode('</b>, <b>', $daftar)
         . '</b>. <a href="verifikasi.php">Validasi di menu Verifikasi Akun</a>.</div>';
}

// Tandai fasilitas baru saja mengirim data ke server
function tandai_sinkron($fk) { q('UPDATE fasilitas SET terakhir_sinkron = NOW() WHERE id_fasilitas = ?', [$fk]); }

function jumlah_notifikasi() {
    if (!user()) return 0;
    if (is_dinkes()) {
        $a = q("SELECT COUNT(*) FROM redistribusi WHERE status='Direkomendasikan' AND persetujuan_dinkes='Menunggu'")->fetchColumn();
        $b = q("SELECT COUNT(*) FROM akun WHERE status='Menunggu'")->fetchColumn();
        return (int)$a + (int)$b;
    }
    return (int)q('SELECT COUNT(*) FROM v_notifikasi WHERE id_fasilitas = ?', [my_fk()])->fetchColumn()
         + count(notif_siap_kirim(my_fk()));
}

// Redistribusi yang sudah disetujui semua pihak dan menunggu fasilitas ini mengirim obat
function notif_siap_kirim($fk) {
    $rows = q("SELECT r.id_redistribusi, r.id_penerima, r.id_obat, r.jumlah, o.nama_generik, o.kekuatan
               FROM redistribusi r JOIN obat o ON o.id_obat = r.id_obat
               WHERE r.id_pengirim = ? AND r.status = 'Disetujui' ORDER BY r.id_redistribusi", [$fk])->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['jenis' => 'Siap dikirim', 'id_fasilitas' => $fk, 'id_obat' => $r['id_obat'],
                  'nama_generik' => $r['nama_generik'], 'kekuatan' => $r['kekuatan'],
                  'pesan' => "Redistribusi #{$r['id_redistribusi']} sudah disetujui semua pihak. Kemas sesuai CDOB lalu kirim {$r['jumlah']} unit ke {$r['id_penerima']}."];
    }
    return $out;
}

// Kalimat "langkah berikutnya" untuk pihak yang sedang tidak punya tombol aksi
function langkah_berikut($r) {
    switch ($r['status']) {
        case 'Direkomendasikan':
            $t = [];
            if ($r['persetujuan_pengirim'] === 'Menunggu') $t[] = 'pengirim (' . $r['id_pengirim'] . ')';
            if ($r['persetujuan_penerima'] === 'Menunggu') $t[] = 'penerima (' . $r['id_penerima'] . ')';
            if ($r['persetujuan_dinkes'] === 'Menunggu') $t[] = 'Dinas Kesehatan';
            return 'Menunggu persetujuan ' . implode(', ', $t) . '.';
        case 'Disetujui': return 'Langkah berikutnya: ' . $r['id_pengirim'] . ' mengirim obat (menu Redistribusi → Kirim obat).';
        case 'Dikirim':   return 'Langkah berikutnya: ' . $r['id_penerima'] . ' memeriksa obat dan menekan Serah terima.';
        case 'Diterima':  return 'Selesai. Stok kedua fasilitas sudah diperbarui.';
        default:          return '';
    }
}

// ---------------------------------------------------------------------
// Kerangka tampilan
// ---------------------------------------------------------------------
function icon($name) {
    $p = [
        'home'   => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'box'    => '<path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/>',
        'chart'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'pulse'  => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'match'  => '<circle cx="7" cy="12" r="4"/><circle cx="17" cy="12" r="4"/>',
        'truck'  => '<path d="M2 6h11v10H2zM13 10h5l3 3v3h-8z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'bell'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'map'    => '<path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'list'   => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'pill'   => '<rect x="3" y="8.5" width="18" height="7" rx="3.5" transform="rotate(-45 12 12)"/><path d="M9.5 9.5l5 5"/>',
        'gear'   => '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6A7 7 0 0 0 5 12a7 7 0 0 0 .1 1.2l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z"/>',
        'out'    => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H3"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">' . $p[$name] . '</svg>';
}

function layout_start($title, $active, $subtitle = '') {
    $u = user();
    $notif = jumlah_notifikasi();
    if (is_dinkes()) {
        $menu = [
            ['dashboard.php', 'Beranda', 'home'],
            ['verifikasi.php', 'Verifikasi Akun', 'shield'],
            ['analisis.php', 'Analisis Stok', 'chart'],
            ['rekomendasi.php', 'Rekomendasi', 'match'],
            ['redistribusi.php', 'Redistribusi', 'truck'],
            ['notifikasi.php', 'Notifikasi', 'bell'],
            ['stok.php', 'Stok Fasilitas', 'box'],
            ['obat.php', 'Master Obat', 'pill'],
            ['fasilitas.php', 'Fasilitas & Jarak', 'map'],
            ['audit.php', 'Log Audit', 'list'],
            ['pengaturan.php', 'Pengaturan', 'gear'],
        ];
        $siapa = 'Dinas Kesehatan';
    } else {
        $menu = [
            ['dashboard.php', 'Beranda', 'home'],
            ['stok.php', 'Stok Obat', 'box'],
            ['konsumsi.php', 'Konsumsi', 'pulse'],
            ['analisis.php', 'Analisis Stok', 'chart'],
            ['rekomendasi.php', 'Permintaan Obat', 'match'],
            ['redistribusi.php', 'Redistribusi', 'truck'],
            ['notifikasi.php', 'Notifikasi', 'bell'],
            ['fasilitas.php', 'Fasilitas & Jarak', 'map'],
            ['audit.php', 'Log Audit', 'list'],
        ];
        $f = fasilitas(my_fk());
        $siapa = $f ? $f['nama_fasilitas'] : '';
    }
    $p = param();
    ?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · MedShare</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="dashboard.php"><span class="brand-mark">M</span><span class="brand-name">MedShare</span></a>
    <nav>
      <?php foreach ($menu as $m): ?>
        <a href="<?= $m[0] ?>" class="<?= $active === $m[0] ? 'active' : '' ?>">
          <?= icon($m[2]) ?><span><?= e($m[1]) ?></span>
          <?php if ($m[0] === 'notifikasi.php' && $notif > 0): ?><em class="count"><?= $notif ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="who">
      <div class="who-name"><?= e($u['nama_lengkap']) ?></div>
      <div class="who-role"><?= e($siapa) ?></div>
      <a class="logout" href="logout.php"><?= icon('out') ?> Keluar</a>
    </div>
  </aside>
  <main class="main">
    <header class="topbar">
      <button class="menu-btn" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')" aria-label="Menu">☰</button>
      <div>
        <h1 class="page-title"><?= e($title) ?></h1>
        <?php if ($subtitle): ?><p class="page-sub"><?= e($subtitle) ?></p><?php endif; ?>
      </div>
      <div class="acuan" title="Tanggal acuan perhitungan (diatur di tabel parameter)">Tanggal acuan<br><b><?= tgl($p['tanggal_acuan']) ?></b></div>
    </header>
    <?php
    if (!empty($_SESSION['flash'])) {
        foreach ($_SESSION['flash'] as $f) echo '<div class="flash flash-' . e($f[0]) . '">' . e($f[1]) . '</div>';
        $_SESSION['flash'] = [];
    }
}

function layout_end($extra_js = '') {
    ?>
    <footer class="foot">MedShare · Platform Redistribusi Obat Antarfasilitas Kesehatan · data simulasi</footer>
  </main>
</div>
<script src="assets/app.js"></script>
<?= $extra_js ?>
</body>
</html><?php
}

// Halaman tanpa sidebar (login, registrasi)
function auth_start($title, $body_class = 'auth-body') {
    ?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · MedShare</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= e($body_class) ?>">
<?php
    if (!empty($_SESSION['flash'])) {
        echo '<div class="auth-flash">';
        foreach ($_SESSION['flash'] as $f) echo '<div class="flash flash-' . e($f[0]) . '">' . e($f[1]) . '</div>';
        echo '</div>';
        $_SESSION['flash'] = [];
    }
}
function auth_end($extra_js = '') { echo '<script src="assets/app.js"></script>' . $extra_js . '</body></html>'; }
