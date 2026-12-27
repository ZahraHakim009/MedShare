<?php
// Verifikasi tahap 1: Dinas Kesehatan memvalidasi akun dan fasilitas baru
require __DIR__ . '/inc/app.php';
require_dinkes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = q('SELECT * FROM akun WHERE id_akun = ?', [(int)$_POST['id_akun']])->fetch();
    if ($a && $a['status'] === 'Menunggu') {
        $setuju = $_POST['aksi'] === 'setuju';
        db()->beginTransaction();
        q('UPDATE akun SET status = ?, divalidasi_oleh = ?, divalidasi_pada = NOW() WHERE id_akun = ?',
          [$setuju ? 'Aktif' : 'Ditolak', user()['username'], $a['id_akun']]);
        if ($a['id_fasilitas']) {
            q("UPDATE fasilitas SET status_verifikasi = ? WHERE id_fasilitas = ? AND status_verifikasi = 'Menunggu'",
              [$setuju ? 'Terverifikasi' : 'Ditolak', $a['id_fasilitas']]);
        }
        log_audit('akun', $a['id_akun'], $setuju ? 'Akun divalidasi' : 'Akun ditolak',
                  $a['username'] . ' / ' . $a['id_fasilitas'] . (trim($_POST['alasan'] ?? '') ? ', alasan: ' . trim($_POST['alasan']) : ''));
        db()->commit();
        flash($setuju ? "Akun {$a['username']} aktif dan fasilitas {$a['id_fasilitas']} terverifikasi." : "Pendaftaran {$a['username']} ditolak.");
    }
    redirect('verifikasi.php');
}

$menunggu = q("SELECT a.*, f.* FROM akun a LEFT JOIN fasilitas f ON f.id_fasilitas = a.id_fasilitas
               WHERE a.status = 'Menunggu' ORDER BY a.dibuat_pada")->fetchAll();
$semua = q("SELECT a.id_akun, a.username, a.nama_lengkap, a.peran, a.profesi, a.no_izin, a.status, a.id_fasilitas,
                   a.divalidasi_oleh, a.divalidasi_pada, f.nama_fasilitas
            FROM akun a LEFT JOIN fasilitas f ON f.id_fasilitas = a.id_fasilitas ORDER BY a.id_akun")->fetchAll();

layout_start('Verifikasi Akun', 'verifikasi.php', 'Periksa identitas fasilitas, lokasi, dan izin praktik penanggung jawab sebelum akun diaktifkan.');
?>
<div class="card">
  <div class="card-head"><div><h2>Menunggu validasi</h2><p><?= count($menunggu) ?> pendaftaran</p></div></div>
  <?php if (!$menunggu): ?><div class="empty">Tidak ada pendaftaran baru.</div><?php endif; ?>
  <?php foreach ($menunggu as $m): ?>
    <div class="card" style="background:#FBF9F5">
      <div class="grid g2">
        <div>
          <h3><?= e($m['id_fasilitas']) ?> · <?= e($m['nama_fasilitas']) ?></h3>
          <p class="sub" style="margin:4px 0 10px"><?= e($m['alamat']) ?></p>
          <div class="sub">
            <?= e($m['jenis']) ?> · <?= e($m['kepemilikan']) ?> · <?= e($m['kategori_wilayah']) ?><br>
            Koordinat <?= e($m['latitude']) ?>, <?= e($m['longitude']) ?>
            (<a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($m['latitude']) ?>&mlon=<?= e($m['longitude']) ?>#map=13/<?= e($m['latitude']) ?>/<?= e($m['longitude']) ?>">lihat peta</a>)<br>
            Lemari pendingin: <?= e($m['punya_lemari_pendingin']) ?> · Pengadaan berikutnya: <?= e($m['hari_menuju_pengadaan']) ?> hari
          </div>
        </div>
        <div>
          <h3><?= e($m['nama_lengkap']) ?></h3>
          <p class="sub" style="margin:4px 0 10px"><?= e($m['profesi']) ?> · izin <b><?= e($m['no_izin']) ?></b></p>
          <div class="sub">Username: <?= e($m['username']) ?><br>Email: <?= e($m['email'] ?: '–') ?> · HP: <?= e($m['no_hp'] ?: '–') ?><br>Mendaftar: <?= tglwaktu($m['dibuat_pada']) ?></div>
          <div class="btn-row" style="margin-top:14px">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id_akun" value="<?= $m['id_akun'] ?>"><input type="hidden" name="aksi" value="setuju">
              <button class="btn btn-sm" data-confirm="Aktifkan akun dan verifikasi fasilitas ini?">Validasi &amp; aktifkan</button></form>
            <details class="action"><summary class="btn btn-danger btn-sm">Tolak</summary>
              <form method="post" class="pop"><?= csrf_field() ?><input type="hidden" name="id_akun" value="<?= $m['id_akun'] ?>"><input type="hidden" name="aksi" value="tolak">
                <label>Alasan penolakan</label><input name="alasan" required placeholder="Contoh: nomor SIPA tidak valid"><button class="btn btn-danger btn-sm">Tolak pendaftaran</button></form>
            </details>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-head"><div><h2>Semua akun</h2></div></div>
  <div class="table-wrap"><table>
    <tr><th>Username</th><th>Nama</th><th>Peran</th><th>Fasilitas</th><th>Izin</th><th>Status</th><th>Divalidasi</th></tr>
    <?php foreach ($semua as $a): ?>
    <tr><td><b><?= e($a['username']) ?></b></td><td><?= e($a['nama_lengkap']) ?><div class="sub"><?= e($a['profesi']) ?></div></td>
      <td><?= e($a['peran']) ?></td><td><?= e($a['id_fasilitas'] ? $a['id_fasilitas'] . ' ' . $a['nama_fasilitas'] : '–') ?></td>
      <td><?= e($a['no_izin'] ?: '–') ?></td><td><?= badge($a['status']) ?></td>
      <td class="sub"><?= e($a['divalidasi_oleh'] ?: '–') ?><br><?= tglwaktu($a['divalidasi_pada']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php layout_end();
