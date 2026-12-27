<?php
// Tahap "Notifikasi": diambil dari view v_notifikasi (+ antrean dinkes)
require __DIR__ . '/inc/app.php';
require_login();

$warna = ['Obat dalam pengiriman' => 'var(--ocean)', 'Menunggu persetujuan' => 'var(--info)',
          'Stok di bawah batas minimum' => 'var(--bad)', 'Mendekati kedaluwarsa' => 'var(--warn)',
          'Validasi akun' => 'var(--ocean)', 'Siap dikirim' => 'var(--ok)'];
$tujuan = ['Obat dalam pengiriman' => 'redistribusi.php?f=masuk', 'Menunggu persetujuan' => 'redistribusi.php', 'Siap dikirim' => 'redistribusi.php?f=keluar',
           'Stok di bawah batas minimum' => 'rekomendasi.php', 'Mendekati kedaluwarsa' => 'stok.php', 'Validasi akun' => 'verifikasi.php'];

if (is_dinkes()) {
    $items = [];
    foreach (q("SELECT a.username, a.id_fasilitas, f.nama_fasilitas, a.dibuat_pada FROM akun a LEFT JOIN fasilitas f ON f.id_fasilitas = a.id_fasilitas WHERE a.status = 'Menunggu'") as $a)
        $items[] = ['jenis' => 'Validasi akun', 'id_fasilitas' => $a['id_fasilitas'], 'id_obat' => '', 'pesan' => "{$a['nama_fasilitas']} ({$a['username']}) mendaftar " . tglwaktu($a['dibuat_pada'])];
    foreach (q("SELECT r.*, o.nama_generik FROM redistribusi r JOIN obat o ON o.id_obat = r.id_obat WHERE r.status = 'Direkomendasikan' AND r.persetujuan_dinkes = 'Menunggu'") as $r)
        $items[] = ['jenis' => 'Menunggu persetujuan', 'id_fasilitas' => $r['id_penerima'], 'id_obat' => $r['id_obat'],
                    'pesan' => "#{$r['id_redistribusi']} {$r['nama_generik']} {$r['jumlah']} unit, {$r['id_pengirim']} → {$r['id_penerima']}"];
    $ringkas = q("SELECT jenis, COUNT(*) n FROM v_notifikasi GROUP BY jenis")->fetchAll(PDO::FETCH_KEY_PAIR);
} else {
    $items = q("SELECT v.*, o.nama_generik, o.kekuatan FROM v_notifikasi v JOIN obat o ON o.id_obat = v.id_obat WHERE v.id_fasilitas = ?
                ORDER BY FIELD(v.jenis,'Obat dalam pengiriman','Menunggu persetujuan','Stok di bawah batas minimum','Mendekati kedaluwarsa'), v.id_obat", [my_fk()])->fetchAll();
    $items = array_merge(notif_siap_kirim(my_fk()), $items);
}

layout_start('Notifikasi', 'notifikasi.php', 'Dikirim saat pasangan redistribusi ditemukan, obat mendekati kedaluwarsa (90/60/30 hari), stok di bawah batas minimum, dan ada permintaan menunggu persetujuan.');
?>
<?php if (is_dinkes()): ?>
<div class="grid g4" style="margin-bottom:20px">
  <?php foreach (['Mendekati kedaluwarsa','Stok di bawah batas minimum','Menunggu persetujuan','Obat dalam pengiriman'] as $j): ?>
  <div class="stat"><div class="label"><?= e($j) ?></div><div class="value"><?= isset($ringkas[$j]) ? $ringkas[$j] : 0 ?></div><div class="hint">di seluruh fasilitas</div></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="card">
  <div class="card-head"><div><h2><?= is_dinkes() ? 'Tindakan untuk Dinas Kesehatan' : 'Untuk fasilitas Anda' ?></h2><p><?= count($items) ?> notifikasi</p></div></div>
  <?php if (!$items): ?><div class="empty">Tidak ada notifikasi.</div><?php endif; ?>
  <?php foreach ($items as $n): ?>
    <div class="notif">
      <span class="notif-dot" style="background:<?= $warna[$n['jenis']] ?>"></span>
      <div style="flex:1"><b><?= e($n['jenis']) ?></b><?= !empty($n['nama_generik']) ? ' · ' . e($n['nama_generik'] . ' ' . kek($n['kekuatan'])) : '' ?>
        <div class="sub"><?= e($n['pesan']) ?></div></div>
      <a class="btn btn-ghost btn-sm" href="<?= $tujuan[$n['jenis']] ?>">Buka</a>
    </div>
  <?php endforeach; ?>
  <p class="help" style="margin-top:12px">Di versi produksi, notifikasi yang sama juga dikirim lewat email dan SMS/WhatsApp ke nomor penanggung jawab.</p>
</div>
<?php layout_end();
