<?php
// Data konsumsi bulanan (pola LPLPO) - hanya jumlah keluar, tanpa data pasien
require __DIR__ . '/inc/app.php';
require_petugas();
$fk = my_fk();
$p = param();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bulan = preg_match('/^\d{4}-\d{2}$/', $_POST['bulan'] ?? '') ? $_POST['bulan'] . '-01' : null;
    if (!$bulan) { flash('Bulan tidak valid.', 'error'); redirect('konsumsi.php'); }
    $n = 0;
    try {
        db()->beginTransaction();
        foreach ((array)($_POST['jumlah'] ?? []) as $obat => $jml) {
            if ($jml === '') continue;
            if (!is_numeric($jml) || (int)$jml < 0) throw new RuntimeException("Jumlah untuk $obat tidak valid.");
            q('INSERT INTO konsumsi (id_fasilitas, id_obat, bulan, jumlah_pakai) VALUES (?,?,?,?)
               ON DUPLICATE KEY UPDATE jumlah_pakai = VALUES(jumlah_pakai)', [$fk, $obat, $bulan, (int)$jml]);
            $n++;
        }
        db()->commit();
        tandai_sinkron($fk);
        log_audit('konsumsi', $fk . '/' . substr($bulan, 0, 7), 'Konsumsi dicatat', "$n jenis obat");
        flash("Pemakaian " . bulan_label($bulan) . " tersimpan untuk $n jenis obat.");
    } catch (Exception $ex) {
        db()->rollBack();
        flash($ex instanceof PDOException ? db_error_message($ex) : $ex->getMessage(), 'error');
    }
    redirect('konsumsi.php?bulan=' . substr($bulan, 0, 7));
}

$default = date('Y-m', strtotime($p['tanggal_acuan'] . ' -1 month'));
$bulan = preg_match('/^\d{4}-\d{2}$/', $_GET['bulan'] ?? '') ? $_GET['bulan'] : $default;
$isi = q('SELECT id_obat, jumlah_pakai FROM konsumsi WHERE id_fasilitas = ? AND bulan = ?', [$fk, $bulan . '-01'])->fetchAll(PDO::FETCH_KEY_PAIR);

// Ringkasan dalam jendela perhitungan
$awal = date('Y-m-d', strtotime($p['tanggal_acuan'] . ' -' . (int)$p['hari_konsumsi'] . ' days'));
$bulanList = q('SELECT DISTINCT bulan FROM konsumsi WHERE id_fasilitas = ? AND bulan >= ? AND bulan < ? ORDER BY bulan', [$fk, $awal, $p['tanggal_acuan']])->fetchAll(PDO::FETCH_COLUMN);
$pivot = [];
foreach (q('SELECT id_obat, bulan, jumlah_pakai FROM konsumsi WHERE id_fasilitas = ? AND bulan >= ? AND bulan < ?', [$fk, $awal, $p['tanggal_acuan']]) as $r) {
    $pivot[$r['id_obat']][$r['bulan']] = $r['jumlah_pakai'];
}
$rkh = q('SELECT id_obat, rkh FROM v_analisis_stok WHERE id_fasilitas = ?', [$fk])->fetchAll(PDO::FETCH_KEY_PAIR);

layout_start('Konsumsi', 'konsumsi.php', 'Catat jumlah obat yang keluar per bulan (LPLPO). Rata-rata konsumsi harian dihitung dari ' . (int)$p['hari_konsumsi'] . ' hari terakhir sebelum tanggal acuan.');
?>
<div class="card">
  <div class="card-head"><div><h2>Catat pemakaian bulanan</h2></div>
    <form method="get" class="inline-form"><div><label>Bulan</label><input type="month" name="bulan" value="<?= e($bulan) ?>"></div><button class="btn btn-ghost btn-sm">Buka</button></form>
  </div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="bulan" value="<?= e($bulan) ?>">
    <div class="grid g3">
      <?php foreach (daftar_obat() as $o): ?>
        <div><label><?= e($o['nama_generik'] . ' ' . kek($o['kekuatan'])) ?> <span class="sub">(<?= e($o['satuan']) ?>)</span></label>
          <input type="number" min="0" name="jumlah[<?= e($o['id_obat']) ?>]" value="<?= isset($isi[$o['id_obat']]) ? (int)$isi[$o['id_obat']] : '' ?>"></div>
      <?php endforeach; ?>
    </div>
    <div style="margin-top:16px"><button class="btn">Simpan pemakaian <?= e(bulan_label($bulan . '-01')) ?></button></div>
  </form>
</div>

<div class="card">
  <div class="card-head"><div><h2>Pemakaian dalam jendela perhitungan</h2><p><?= tgl($awal) ?> s.d. sebelum <?= tgl($p['tanggal_acuan']) ?></p></div></div>
  <div class="table-wrap"><table>
    <tr><th>Obat</th><?php foreach ($bulanList as $b): ?><th class="num"><?= e(bulan_label($b)) ?></th><?php endforeach; ?><th class="num">Rata-rata / hari</th></tr>
    <?php foreach (daftar_obat() as $o): ?>
    <tr><td><b><?= e($o['nama_generik']) ?></b> <?= e(kek($o['kekuatan'])) ?></td>
      <?php foreach ($bulanList as $b): ?><td class="num"><?= num(isset($pivot[$o['id_obat']][$b]) ? $pivot[$o['id_obat']][$b] : null) ?></td><?php endforeach; ?>
      <td class="num"><b><?= num(isset($rkh[$o['id_obat']]) ? $rkh[$o['id_obat']] : null, 2) ?></b></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php layout_end();
