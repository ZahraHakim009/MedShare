<?php
// Data fasilitas + peta + estimasi jarak/waktu dari koordinat (view v_jarak)
require __DIR__ . '/inc/app.php';
require_login();

$semua = q("SELECT * FROM fasilitas ORDER BY id_fasilitas")->fetchAll();
$asal = isset($_GET['dari']) ? $_GET['dari'] : (my_fk() ?: 'FK01');
$jarak = q("SELECT j.*, f.nama_fasilitas, f.kategori_wilayah FROM v_jarak j JOIN fasilitas f ON f.id_fasilitas = j.id_tujuan
            WHERE j.id_asal = ? AND f.status_verifikasi = 'Terverifikasi' ORDER BY j.estimasi_jarak_km", [$asal])->fetchAll();
$p = param();
$titik = [];
foreach ($semua as $f) if ($f['status_verifikasi'] === 'Terverifikasi')
    $titik[] = ['id' => $f['id_fasilitas'], 'nama' => $f['nama_fasilitas'], 'alamat' => $f['alamat'], 'lat' => (float)$f['latitude'], 'lng' => (float)$f['longitude']];

layout_start('Fasilitas & Jarak', 'fasilitas.php', 'Jarak dihitung dari koordinat dengan rumus Haversine, lalu dikali faktor jalan ' . num($p['faktor_jalan'], 2) . ' dan dibagi kecepatan rata-rata ' . (int)$p['kecepatan_rata_kmj'] . ' km/jam.');
?>
<div class="grid g2">
  <div class="card">
    <div class="card-head"><div><h2>Peta fasilitas</h2><p>Koordinat simulasi. Titik terisi = fasilitas asal yang dipilih.</p></div></div>
    <div id="map"></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h2>Estimasi dari <?= e($asal) ?></h2></div>
      <form method="get" class="inline-form"><div><select name="dari" onchange="this.form.submit()">
        <?php foreach ($semua as $f): if ($f['status_verifikasi'] !== 'Terverifikasi') continue; ?><option value="<?= e($f['id_fasilitas']) ?>" <?= $f['id_fasilitas'] === $asal ? 'selected' : '' ?>><?= e($f['id_fasilitas'] . ' ' . $f['nama_fasilitas']) ?></option><?php endforeach; ?>
      </select></div></form></div>
    <div class="table-wrap"><table>
      <tr><th>Tujuan</th><th class="num">Garis lurus</th><th class="num">Est. jarak jalan</th><th class="num">Est. waktu</th></tr>
      <?php foreach ($jarak as $j): ?>
      <tr><td><b><?= e($j['id_tujuan']) ?></b> <?= e($j['nama_fasilitas']) ?><div class="sub"><?= e($j['kategori_wilayah']) ?></div></td>
        <td class="num"><?= num($j['jarak_lurus_km'], 1) ?> km</td><td class="num"><b><?= num($j['estimasi_jarak_km'], 1) ?> km</b></td>
        <td class="num"><?= floor($j['estimasi_waktu_menit'] / 60) ? floor($j['estimasi_waktu_menit'] / 60) . ' j ' : '' ?><?= $j['estimasi_waktu_menit'] % 60 ?> m</td></tr>
      <?php endforeach; ?>
    </table></div>
  </div>
</div>

<div class="card">
  <div class="card-head"><div><h2>Daftar fasilitas</h2></div></div>
  <div class="table-wrap"><table>
    <tr><th>Kode</th><th>Nama & alamat</th><th>Jenis</th><th>Wilayah</th><th>Koordinat</th><th>Pendingin</th><th class="num">Pengadaan</th><th>Verifikasi</th><th>Sinkron terakhir</th></tr>
    <?php foreach ($semua as $f): ?>
    <tr><td><b><?= e($f['id_fasilitas']) ?></b></td><td><?= e($f['nama_fasilitas']) ?><div class="sub"><?= e($f['alamat']) ?></div></td>
      <td><?= e($f['jenis']) ?><div class="sub"><?= e($f['kepemilikan']) ?></div></td><td><?= e($f['kategori_wilayah']) ?></td>
      <td class="sub"><?= e($f['latitude']) ?>,<br><?= e($f['longitude']) ?></td><td><?= e($f['punya_lemari_pendingin']) ?></td>
      <td class="num"><?= (int)$f['hari_menuju_pengadaan'] ?> hr</td><td><?= badge($f['status_verifikasi']) ?></td><td class="sub"><?= tglwaktu($f['terakhir_sinkron']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php
layout_end('<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">'
         . '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>'
         . '<script>msFacilityMap("map", ' . json_encode($titik) . ', ' . json_encode($asal) . ');</script>');
