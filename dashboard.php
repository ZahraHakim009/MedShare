<?php
require __DIR__ . '/inc/app.php';
require_login();

$warna = ['Aman' => 'var(--ok)', 'Surplus' => 'var(--warn)', 'Defisit' => 'var(--bad)', 'Stock out' => 'var(--out)'];

if (is_dinkes()) {
    $rekap = q("SELECT a.id_fasilitas, f.nama_fasilitas, a.kategori_wilayah,
                       SUM(a.status='Aman') aman, SUM(a.status='Surplus') surplus,
                       SUM(a.status='Defisit') defisit, SUM(a.status='Stock out') stock_out, f.terakhir_sinkron
                FROM v_analisis_stok a JOIN fasilitas f ON f.id_fasilitas = a.id_fasilitas
                GROUP BY a.id_fasilitas, f.nama_fasilitas, a.kategori_wilayah, f.terakhir_sinkron
                ORDER BY a.id_fasilitas")->fetchAll();
    $sebaran = q("SELECT status, COUNT(*) n FROM v_analisis_stok GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
    $total = array_sum($sebaran);
    $acuan = ['Aman' => 56.0, 'Surplus' => 29.1, 'Defisit' => 10.5, 'Stock out' => 4.4];
    $verif = q("SELECT COUNT(*) FROM akun WHERE status='Menunggu'")->fetchColumn();
    $setuju = q("SELECT COUNT(*) FROM redistribusi WHERE status='Direkomendasikan' AND persetujuan_dinkes='Menunggu'")->fetchColumn();
    $jalan = q("SELECT COUNT(*) FROM redistribusi WHERE status IN ('Disetujui','Dikirim')")->fetchColumn();
    $selesai = q("SELECT COUNT(*), COALESCE(SUM(jumlah),0) FROM redistribusi WHERE status='Diterima'")->fetch(PDO::FETCH_NUM);

    layout_start('Beranda', 'dashboard.php', 'Ringkasan ketersediaan obat di seluruh fasilitas wilayah kabupaten.');
    ?>
    <div class="grid g4" style="margin-bottom:20px">
      <a class="stat dark" href="verifikasi.php" style="text-decoration:none"><div class="label">Akun menunggu validasi</div><div class="value"><?= (int)$verif ?></div><div class="hint">Verifikasi tahap 1</div></a>
      <a class="stat" href="redistribusi.php?f=dinkes" style="text-decoration:none"><div class="label">Perlu persetujuan dinkes</div><div class="value"><?= (int)$setuju ?></div><div class="hint">Rekomendasi redistribusi</div></a>
      <div class="stat"><div class="label">Sedang berjalan</div><div class="value"><?= (int)$jalan ?></div><div class="hint">Disetujui / dikirim</div></div>
      <div class="stat"><div class="label">Redistribusi selesai</div><div class="value"><?= (int)$selesai[0] ?></div><div class="hint"><?= num($selesai[1]) ?> unit obat berpindah</div></div>
    </div>

    <div class="grid g2">
      <div class="card">
        <div class="card-head"><div><h2>Sebaran status stok</h2><p><?= $total ?> pasangan fasilitas–obat, dibandingkan acuan penelitian Kab. Enrekang</p></div></div>
        <div class="table-wrap"><table>
          <tr><th>Status</th><th class="num">Jumlah</th><th class="num">Persen</th><th class="num">Acuan</th></tr>
          <?php foreach ($acuan as $st => $ac): $n = isset($sebaran[$st]) ? $sebaran[$st] : 0; ?>
          <tr><td><?= badge($st) ?></td><td class="num"><?= $n ?></td><td class="num"><?= $total ? num(100 * $n / $total, 1) : '0' ?>%</td><td class="num sub"><?= num($ac, 1) ?>%</td></tr>
          <?php endforeach; ?>
        </table></div>
        <div style="display:flex;height:12px;border-radius:999px;overflow:hidden;margin-top:16px">
          <?php foreach ($acuan as $st => $ac): $n = isset($sebaran[$st]) ? $sebaran[$st] : 0; if (!$n) continue; ?>
            <span title="<?= e($st) ?>" style="width:<?= 100 * $n / $total ?>%;background:<?= $warna[$st] ?>"></span>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h2>Alur kerja MedShare</h2><p>Siklus berulang dari pencatatan stok hingga stok diperbarui</p></div></div>
        <div class="flow">
          <span>Input stok</span><i>→</i><span>Sinkronisasi</span><i>→</i><span>Klasifikasi</span><i>→</i><span>Matching</span><i>→</i>
          <span>Notifikasi</span><i>→</i><span>Persetujuan</span><i>→</i><span>Pengiriman (CDOB)</span><i>→</i><span>Serah terima + audit</span>
        </div>
        <p class="sub" style="margin-top:16px">Peran Dinas Kesehatan: memvalidasi akun fasilitas, menyetujui redistribusi obat milik pemerintah, dan memantau ketersediaan obat di wilayah.</p>
        <div class="btn-row" style="margin-top:8px"><a class="btn" href="rekomendasi.php">Lihat rekomendasi</a><a class="btn btn-ghost" href="analisis.php">Analisis stok</a></div>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><div><h2>Rekap per fasilitas</h2><p>Jumlah obat per status dan waktu sinkronisasi terakhir</p></div></div>
      <div class="table-wrap"><table>
        <tr><th>Fasilitas</th><th>Wilayah</th><th class="num">Aman</th><th class="num">Surplus</th><th class="num">Defisit</th><th class="num">Stock out</th><th>Sinkron terakhir</th></tr>
        <?php foreach ($rekap as $r): ?>
        <tr>
          <td><b><?= e($r['id_fasilitas']) ?></b> <?= e($r['nama_fasilitas']) ?></td>
          <td><?= e($r['kategori_wilayah']) ?></td>
          <td class="num"><?= $r['aman'] ?></td><td class="num"><?= $r['surplus'] ?></td>
          <td class="num"><?= $r['defisit'] ? '<b style="color:var(--bad)">' . $r['defisit'] . '</b>' : 0 ?></td>
          <td class="num"><?= $r['stock_out'] ? '<b style="color:var(--out)">' . $r['stock_out'] . '</b>' : 0 ?></td>
          <td class="sub"><?= tglwaktu($r['terakhir_sinkron']) ?></td>
        </tr>
        <?php endforeach; ?>
      </table></div>
    </div>
    <?php
    layout_end();
    exit;
}

// ----------------------------- Petugas farmasi -----------------------------
$fk = my_fk();
$f = fasilitas($fk);
$st = q("SELECT status, COUNT(*) n FROM v_analisis_stok WHERE id_fasilitas = ? GROUP BY status", [$fk])->fetchAll(PDO::FETCH_KEY_PAIR);
$notif = q("SELECT v.*, o.nama_generik, o.kekuatan FROM v_notifikasi v JOIN obat o ON o.id_obat = v.id_obat WHERE v.id_fasilitas = ? ORDER BY FIELD(jenis,'Obat dalam pengiriman','Menunggu persetujuan','Stok di bawah batas minimum','Mendekati kedaluwarsa') LIMIT 6", [$fk])->fetchAll();
$notif = array_slice(array_merge(notif_siap_kirim($fk), $notif), 0, 6);
$aktif = q("SELECT r.*, o.nama_generik, o.kekuatan FROM redistribusi r JOIN obat o ON o.id_obat = r.id_obat
            WHERE (r.id_pengirim = ? OR r.id_penerima = ?) AND r.status IN ('Direkomendasikan','Disetujui','Dikirim')
            ORDER BY r.tanggal_dibuat DESC LIMIT 6", [$fk, $fk])->fetchAll();

layout_start('Beranda', 'dashboard.php', $f['nama_fasilitas'] . ' · ' . $f['alamat']);
?>
<div class="grid g4" style="margin-bottom:20px">
  <?php foreach (['Aman','Surplus','Defisit','Stock out'] as $s): ?>
  <a class="stat" href="analisis.php?status=<?= urlencode($s) ?>" style="text-decoration:none">
    <div class="label"><span class="dot" style="background:<?= $warna[$s] ?>"></span><?= $s ?></div>
    <div class="value"><?= isset($st[$s]) ? $st[$s] : 0 ?></div>
    <div class="hint">jenis obat</div>
  </a>
  <?php endforeach; ?>
</div>

<div class="grid g2">
  <div class="card">
    <div class="card-head"><div><h2>Notifikasi terbaru</h2></div><a class="btn btn-ghost btn-sm" href="notifikasi.php">Semua</a></div>
    <?php if (!$notif): ?><div class="empty">Tidak ada notifikasi.</div><?php endif; ?>
    <?php foreach ($notif as $n): ?>
      <div class="notif"><span class="notif-dot" style="background:<?= strpos($n['jenis'], 'kedaluwarsa') !== false ? 'var(--warn)' : (strpos($n['jenis'], 'Stok') === 0 ? 'var(--bad)' : 'var(--ocean)') ?>"></span>
        <div><b><?= e($n['jenis']) ?></b> · <?= e($n['nama_generik'] . ' ' . kek($n['kekuatan'])) ?><div class="sub"><?= e($n['pesan']) ?></div></div></div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h2>Redistribusi aktif</h2></div><a class="btn btn-ghost btn-sm" href="redistribusi.php">Kelola</a></div>
    <?php if (!$aktif): ?><div class="empty">Belum ada redistribusi berjalan. <a href="rekomendasi.php">Cari obat untuk stok yang kurang</a>.</div><?php endif; ?>
    <?php foreach ($aktif as $r): $keluar = $r['id_pengirim'] === $fk; ?>
      <div class="notif"><span class="notif-dot" style="background:var(--ocean)"></span>
        <div style="flex:1"><b>#<?= $r['id_redistribusi'] ?> <?= e($r['nama_generik'] . ' ' . kek($r['kekuatan'])) ?></b> · <?= num($r['jumlah']) ?> unit
          <div class="sub"><?= $keluar ? 'Dikirim ke ' . e($r['id_penerima']) : 'Diterima dari ' . e($r['id_pengirim']) ?> · ±<?= num($r['estimasi_jarak_km'], 1) ?> km</div>
          <div class="sub" style="color:var(--ocean)"><?= e(langkah_berikut($r)) ?></div></div>
        <div><?= badge($r['status']) ?></div></div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="card-head"><div><h2>Langkah cepat</h2><p>Sinkron terakhir: <?= tglwaktu($f['terakhir_sinkron']) ?></p></div></div>
  <div class="btn-row">
    <a class="btn" href="stok.php">Perbarui stok obat</a>
    <a class="btn btn-ghost" href="konsumsi.php">Catat pemakaian bulanan</a>
    <a class="btn btn-ghost" href="rekomendasi.php">Ajukan permintaan obat</a>
  </div>
</div>
<?php layout_end();
