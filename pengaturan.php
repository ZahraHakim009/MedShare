<?php
// Parameter perhitungan (tabel parameter) - khusus Dinas Kesehatan
require __DIR__ . '/inc/app.php';
require_dinkes();

$kolom = [
    'tanggal_acuan'      => ['Tanggal acuan', 'date', 'Tanggal "hari ini" untuk menghitung sisa umur dan jendela konsumsi.'],
    'hari_konsumsi'      => ['Periode konsumsi (hari)', 'number', 'Panjang data pemakaian yang dirata-rata. 92 = Agustus–Oktober.'],
    'min_sisa_umur_hari' => ['Sisa umur minimal untuk matching (hari)', 'number', 'Obat dengan sisa umur di bawah ini tidak direkomendasikan.'],
    'peringatan_1_hari'  => ['Peringatan kedaluwarsa tahap 1', 'number', ''],
    'peringatan_2_hari'  => ['Peringatan kedaluwarsa tahap 2', 'number', ''],
    'peringatan_3_hari'  => ['Peringatan kedaluwarsa tahap 3', 'number', ''],
    'faktor_jalan'       => ['Faktor jalan', 'number', 'Pengali jarak garis lurus menjadi estimasi jarak jalan (asumsi 1,3).'],
    'kecepatan_rata_kmj' => ['Kecepatan rata-rata (km/jam)', 'number', 'Untuk estimasi waktu tempuh pengiriman.'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $set = []; $par = [];
    foreach ($kolom as $k => $c) { $set[] = "$k = ?"; $par[] = $_POST[$k]; }
    try {
        q('UPDATE parameter SET ' . implode(', ', $set) . ' WHERE id = 1', $par);
        log_audit('parameter', 1, 'Parameter diubah', 'Tanggal acuan ' . $_POST['tanggal_acuan']);
        flash('Parameter tersimpan. Semua perhitungan langsung memakai nilai baru.');
    } catch (PDOException $ex) { flash(db_error_message($ex), 'error'); }
    redirect('pengaturan.php');
}
$p = param();
layout_start('Pengaturan', 'pengaturan.php', 'Nilai acuan yang dipakai seluruh view perhitungan MedShare.');
?>
<div class="card" style="max-width:760px">
  <form method="post" class="stack"><?= csrf_field() ?>
    <div class="fields">
      <?php foreach ($kolom as $k => $c): ?>
      <div><label><?= e($c[0]) ?></label><input type="<?= $c[1] ?>" name="<?= $k ?>" value="<?= e($p[$k]) ?>" <?= $k === 'faktor_jalan' ? 'step="0.01" min="1"' : ($c[1] === 'number' ? 'min="1"' : '') ?> required>
        <?php if ($c[2]): ?><div class="help"><?= e($c[2]) ?></div><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
    <div><button class="btn">Simpan parameter</button></div>
  </form>
</div>
<?php layout_end();
