<?php
// Tahap "Klasifikasi": hasil view v_analisis_stok / v_surplus_defisit
require __DIR__ . '/inc/app.php';
require_login();

$status = in_array($_GET['status'] ?? '', ['Aman','Surplus','Defisit','Stock out'], true) ? $_GET['status'] : '';
$fk = is_dinkes() ? (isset($_GET['fk']) ? $_GET['fk'] : '') : my_fk();

$sql = "SELECT s.*, o.nama_generik, o.kekuatan, o.satuan, f.nama_fasilitas
        FROM v_surplus_defisit s JOIN obat o ON o.id_obat = s.id_obat JOIN fasilitas f ON f.id_fasilitas = s.id_fasilitas
        WHERE 1=1";
$par = [];
if ($fk) { $sql .= ' AND s.id_fasilitas = ?'; $par[] = $fk; }
if ($status) { $sql .= ' AND s.status = ?'; $par[] = $status; }
$sql .= " ORDER BY FIELD(s.status,'Stock out','Defisit','Surplus','Aman'), s.id_fasilitas, s.id_obat";
$rows = q($sql, $par)->fetchAll();
$daftarF = is_dinkes() ? fasilitas_terverifikasi() : [];

function link_filter($st, $fk) {
    $q = [];
    if ($st) $q['status'] = $st;
    if ($fk && is_dinkes()) $q['fk'] = $fk;
    return '?' . http_build_query($q);
}

layout_start('Analisis Stok', 'analisis.php', 'Surplus bila stok diperkirakan kedaluwarsa sebelum habis dipakai; defisit bila stok habis sebelum pengadaan berikutnya.');
?>
<div class="card">
  <?php if (is_dinkes()): ?>
  <div class="tabs"><a class="<?= !$fk ? 'on' : '' ?>" href="<?= link_filter($status, '') ?>">Semua fasilitas</a>
    <?php foreach ($daftarF as $d): ?><a class="<?= $fk === $d['id_fasilitas'] ? 'on' : '' ?>" href="<?= link_filter($status, $d['id_fasilitas']) ?>" title="Akun: <?= e($d['username'] ?: '-') ?>"><?= e(label_fasilitas($d)) ?></a><?php endforeach; ?></div>
  <?= info_fasilitas_menunggu() ?>
  <?php endif; ?>
  <div class="tabs"><a class="<?= !$status ? 'on' : '' ?>" href="<?= link_filter('', $fk) ?>">Semua status</a>
    <?php foreach (['Stock out','Defisit','Surplus','Aman'] as $s): ?><a class="<?= $status === $s ? 'on' : '' ?>" href="<?= link_filter($s, $fk) ?>"><?= $s ?></a><?php endforeach; ?></div>

  <div class="table-wrap"><table>
    <tr><?php if (is_dinkes()): ?><th>Fasilitas</th><?php endif; ?><th>Obat</th><th class="num">Stok</th><th class="num">Rata-rata/hari</th><th class="num">Hari persediaan</th><th class="num">Sisa umur</th><th class="num">Pengadaan</th><th>Status</th><th class="num">Dapat dibagikan</th><th class="num">Kebutuhan</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <?php if (is_dinkes()): ?><td><b><?= e($r['id_fasilitas']) ?></b><div class="sub"><?= e($r['kategori_wilayah']) ?></div></td><?php endif; ?>
      <td><b><?= e($r['nama_generik']) ?></b> <?= e(kek($r['kekuatan'])) ?></td>
      <td class="num"><?= num($r['stok']) ?></td>
      <td class="num"><?= num($r['rkh'], 2) ?></td>
      <td class="num"><?= num($r['hari_persediaan'], 1) ?> hr</td>
      <td class="num"><?= $r['sisa_umur_hari'] === null ? '–' : num($r['sisa_umur_hari']) . ' hr' ?></td>
      <td class="num"><?= num($r['hari_menuju_pengadaan']) ?> hr</td>
      <td><?= badge($r['status']) ?></td>
      <td class="num"><?= $r['jumlah_surplus'] > 0 ? '<b>' . num($r['jumlah_surplus']) . '</b>' : '–' ?></td>
      <td class="num"><?= $r['jumlah_kebutuhan'] > 0 ? '<b style="color:var(--bad)">' . num($r['jumlah_kebutuhan']) . '</b>' : '–' ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="10" class="empty">Tidak ada data untuk filter ini.</td></tr><?php endif; ?>
  </table></div>
  <p class="help" style="margin-top:12px">Hari persediaan = stok ÷ rata-rata konsumsi harian. Sisa umur memakai batch yang paling cepat kedaluwarsa (FEFO). Jumlah dapat dibagikan = stok − (rata-rata harian × sisa umur). Kebutuhan = rata-rata harian × hari menuju pengadaan − stok.</p>
</div>
<?php layout_end();
