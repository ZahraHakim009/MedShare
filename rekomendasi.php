<?php
// Tahap "Matching": rekomendasi pasangan surplus-defisit dan permintaan obat
require __DIR__ . '/inc/app.php';
require_login();

// Simpan satu kandidat dari v_kandidat_matching sebagai transaksi redistribusi
function terbitkan($pengirim, $penerima, $obat, $penerimaSetuju) {
    $k = q('SELECT * FROM v_kandidat_matching WHERE pengirim = ? AND penerima = ? AND id_obat = ?', [$pengirim, $penerima, $obat])->fetch();
    if (!$k) throw new RuntimeException('Pasangan ini sudah tidak memenuhi syarat matching (stok mungkin berubah).');
    $aktif = q("SELECT id_redistribusi FROM redistribusi WHERE id_penerima = ? AND id_obat = ? AND status IN ('Direkomendasikan','Disetujui','Dikirim')", [$penerima, $obat])->fetchColumn();
    if ($aktif) throw new RuntimeException("Sudah ada redistribusi aktif #$aktif untuk obat ini.");
    $tolak = q("SELECT 1 FROM redistribusi WHERE id_pengirim = ? AND id_penerima = ? AND id_obat = ? AND status = 'Ditolak'", [$pengirim, $penerima, $obat])->fetch();
    if ($tolak) throw new RuntimeException('Pasangan ini pernah ditolak. Pilih fasilitas pengirim lain.');
    q('INSERT INTO redistribusi (id_pengirim, id_penerima, id_obat, no_batch, tanggal_kedaluwarsa, jumlah,
          estimasi_jarak_km, estimasi_waktu_menit, skor_matching, persetujuan_penerima)
       VALUES (?,?,?,?,?,?,?,?,?,?)',
      [$k['pengirim'], $k['penerima'], $k['id_obat'], $k['no_batch'], $k['tanggal_kedaluwarsa'], $k['jumlah_rekomendasi'],
       $k['estimasi_jarak_km'], $k['estimasi_waktu_menit'], $k['skor'], $penerimaSetuju ? 'Setuju' : 'Menunggu']);
    return db()->lastInsertId();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (is_dinkes()) {
            if (($_POST['aksi'] ?? '') === 'semua') {
                $n = 0;
                foreach (q('SELECT pengirim, penerima, id_obat FROM v_rekomendasi ORDER BY skor DESC')->fetchAll() as $r) {
                    terbitkan($r['pengirim'], $r['penerima'], $r['id_obat'], false); $n++;
                }
                flash("$n rekomendasi diterbitkan dan dikirim ke fasilitas terkait.");
            } else {
                $id = terbitkan($_POST['pengirim'], $_POST['penerima'], $_POST['id_obat'], false);
                flash("Rekomendasi #$id diterbitkan.");
            }
        } else {
            $id = terbitkan($_POST['pengirim'], my_fk(), $_POST['id_obat'], true);
            flash("Permintaan #$id terkirim ke {$_POST['pengirim']}. Menunggu persetujuan pengirim dan Dinas Kesehatan.");
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    } catch (PDOException $ex) {
        flash(db_error_message($ex), 'error');
    }
    redirect('rekomendasi.php');
}

// ------------------------------- Dinas Kesehatan -------------------------------
if (is_dinkes()) {
    $rows = q('SELECT r.*, o.nama_generik, o.kekuatan, fp.nama_fasilitas AS nama_pengirim, fd.nama_fasilitas AS nama_penerima
               FROM v_rekomendasi r JOIN obat o ON o.id_obat = r.id_obat
               JOIN fasilitas fp ON fp.id_fasilitas = r.pengirim JOIN fasilitas fd ON fd.id_fasilitas = r.penerima
               ORDER BY r.skor DESC')->fetchAll();
    layout_start('Rekomendasi', 'rekomendasi.php', 'Pasangan terbaik untuk setiap fasilitas yang kekurangan obat. Pasangan yang pernah ditolak otomatis diganti pasangan berikutnya.');
    ?>
    <div class="card">
      <div class="card-head"><div><h2>Rekomendasi terbaik</h2><p>Skor = urgensi 35% + sisa umur 25% + jarak 20% + kecocokan jumlah 20%</p></div>
        <?php if ($rows): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="semua"><button class="btn" data-confirm="Terbitkan semua rekomendasi dan kirim notifikasi ke fasilitas?">Terbitkan semua</button></form><?php endif; ?></div>
      <div class="table-wrap"><table>
        <tr><th>Penerima</th><th>Obat</th><th>Pengirim</th><th>Batch</th><th class="num">Jumlah</th><th class="num">Est. jarak</th><th class="num">Est. waktu</th><th class="num">Skor</th><th></th></tr>
        <?php foreach ($rows as $r): ?>
        <tr><td><b><?= e($r['penerima']) ?></b><div class="sub"><?= e($r['nama_penerima']) ?></div></td>
          <td><?= e($r['nama_generik'] . ' ' . kek($r['kekuatan'])) ?></td>
          <td><b><?= e($r['pengirim']) ?></b><div class="sub"><?= e($r['nama_pengirim']) ?></div></td>
          <td><?= e($r['no_batch']) ?><div class="sub">ED <?= tgl($r['tanggal_kedaluwarsa']) ?></div></td>
          <td class="num"><?= num($r['jumlah_rekomendasi']) ?></td>
          <td class="num"><?= num($r['estimasi_jarak_km'], 1) ?> km</td>
          <td class="num"><?= num($r['estimasi_waktu_menit']) ?> mnt</td>
          <td class="num"><b><?= num($r['skor'], 1) ?></b></td>
          <td><form method="post"><?= csrf_field() ?><input type="hidden" name="pengirim" value="<?= e($r['pengirim']) ?>"><input type="hidden" name="penerima" value="<?= e($r['penerima']) ?>"><input type="hidden" name="id_obat" value="<?= e($r['id_obat']) ?>"><button class="btn btn-ghost btn-sm">Terbitkan</button></form></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="9" class="empty">Tidak ada rekomendasi baru. Semua kekurangan sudah tertangani atau tidak ada pengirim yang memenuhi syarat.</td></tr><?php endif; ?>
      </table></div>
    </div>
    <?php
    layout_end();
    exit;
}

// ------------------------------- Petugas farmasi -------------------------------
$fk = my_fk();
$kurang = q("SELECT s.*, o.nama_generik, o.kekuatan, o.satuan, o.rantai_dingin
             FROM v_surplus_defisit s JOIN obat o ON o.id_obat = s.id_obat
             WHERE s.id_fasilitas = ? AND s.status IN ('Defisit','Stock out')
             ORDER BY FIELD(s.status,'Stock out','Defisit'), s.hari_persediaan", [$fk])->fetchAll();
$lebih = q("SELECT s.*, o.nama_generik, o.kekuatan, o.satuan FROM v_surplus_defisit s JOIN obat o ON o.id_obat = s.id_obat
            WHERE s.id_fasilitas = ? AND s.status = 'Surplus' ORDER BY s.sisa_umur_hari", [$fk])->fetchAll();

layout_start('Permintaan Obat', 'rekomendasi.php', 'Sistem mencarikan fasilitas yang punya surplus untuk obat yang Anda kekurangan. Pilih pengirim, lalu ajukan permintaan.');

foreach ($kurang as $k):
    $kandidat = q('SELECT k.*, f.nama_fasilitas, f.kategori_wilayah,
                          (SELECT 1 FROM redistribusi r WHERE r.id_pengirim = k.pengirim AND r.id_penerima = k.penerima AND r.id_obat = k.id_obat AND r.status = \'Ditolak\' LIMIT 1) AS pernah_ditolak
                   FROM v_kandidat_matching k JOIN fasilitas f ON f.id_fasilitas = k.pengirim
                   WHERE k.penerima = ? AND k.id_obat = ? ORDER BY k.skor DESC, k.estimasi_jarak_km', [$fk, $k['id_obat']])->fetchAll();
    $aktif = q("SELECT * FROM redistribusi WHERE id_penerima = ? AND id_obat = ? AND status IN ('Direkomendasikan','Disetujui','Dikirim') LIMIT 1", [$fk, $k['id_obat']])->fetch();
    $pertama = true;
    ?>
    <div class="card">
      <div class="card-head">
        <div><h2><?= e($k['nama_generik']) ?> <?= e(kek($k['kekuatan'])) ?></h2>
          <p>Stok <?= num($k['stok']) ?> <?= e($k['satuan']) ?> · cukup <?= num($k['hari_persediaan'], 1) ?> hari · pengadaan <?= num($k['hari_menuju_pengadaan']) ?> hari lagi · kebutuhan <b><?= num($k['jumlah_kebutuhan']) ?></b></p></div>
        <?= badge($k['status']) ?>
      </div>
      <?php if ($aktif): ?>
        <div class="flash flash-info" style="margin:0">Sudah ada redistribusi <b>#<?= $aktif['id_redistribusi'] ?></b> dari <?= e($aktif['id_pengirim']) ?> (<?= e($aktif['status']) ?>). <a href="redistribusi.php?id=<?= $aktif['id_redistribusi'] ?>">Lihat detail</a></div>
      <?php elseif (!$kandidat): ?>
        <div class="empty">Belum ada fasilitas yang memenuhi syarat (surplus, sisa umur ≥ <?= (int)param()['min_sisa_umur_hari'] ?> hari, kepemilikan sama<?= $k['rantai_dingin'] === 'Ya' ? ', dan Anda memiliki lemari pendingin' : '' ?>).</div>
      <?php else: ?>
      <div class="table-wrap"><table>
        <tr><th>Pengirim</th><th>Batch</th><th class="num">Bisa dibagikan</th><th class="num">Direkomendasikan</th><th class="num">Est. jarak</th><th class="num">Est. waktu</th><th class="num">Skor</th><th></th></tr>
        <?php foreach ($kandidat as $c): ?>
        <tr>
          <td><b><?= e($c['pengirim']) ?></b> <?= e($c['nama_fasilitas']) ?> <?php if ($pertama && !$c['pernah_ditolak']): $pertama = false; ?><span class="badge badge-ocean">Terbaik</span><?php endif; ?><div class="sub"><?= e($c['kategori_wilayah']) ?></div></td>
          <td><?= e($c['no_batch']) ?><div class="sub">ED <?= tgl($c['tanggal_kedaluwarsa']) ?></div></td>
          <td class="num"><?= num($c['jumlah_surplus']) ?></td>
          <td class="num"><b><?= num($c['jumlah_rekomendasi']) ?></b></td>
          <td class="num"><?= num($c['estimasi_jarak_km'], 1) ?> km</td>
          <td class="num"><?= num($c['estimasi_waktu_menit']) ?> mnt</td>
          <td class="num"><b><?= num($c['skor'], 1) ?></b></td>
          <td><?php if ($c['pernah_ditolak']): ?><span class="sub">pernah ditolak</span><?php else: ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="pengirim" value="<?= e($c['pengirim']) ?>"><input type="hidden" name="id_obat" value="<?= e($c['id_obat']) ?>">
              <button class="btn btn-sm" data-confirm="Ajukan permintaan <?= num($c['jumlah_rekomendasi']) ?> unit ke <?= e($c['pengirim']) ?>?">Ajukan permintaan</button></form><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
      </table></div>
      <?php endif; ?>
    </div>
<?php endforeach; ?>
<?php if (!$kurang): ?><div class="card"><div class="empty">Tidak ada obat yang defisit atau kosong di fasilitas Anda saat ini.</div></div><?php endif; ?>

<div class="card">
  <div class="card-head"><div><h2>Stok Anda yang bisa dibagikan</h2><p>Obat surplus yang diperkirakan kedaluwarsa sebelum habis terpakai. Fasilitas lain dapat meminta obat ini.</p></div></div>
  <div class="table-wrap"><table>
    <tr><th>Obat</th><th class="num">Stok</th><th class="num">Sisa umur</th><th class="num">Dapat dibagikan</th></tr>
    <?php foreach ($lebih as $l): ?>
    <tr><td><b><?= e($l['nama_generik']) ?></b> <?= e(kek($l['kekuatan'])) ?></td><td class="num"><?= num($l['stok']) ?></td><td class="num"><?= num($l['sisa_umur_hari']) ?> hari</td><td class="num"><b><?= num($l['jumlah_surplus']) ?></b> <?= e($l['satuan']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$lebih): ?><tr><td colspan="4" class="empty">Tidak ada stok surplus.</td></tr><?php endif; ?>
  </table></div>
</div>
<?php layout_end();
