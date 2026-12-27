<?php
// Jejak audit (tabel log_audit, diisi trigger dan aplikasi)
require __DIR__ . '/inc/app.php';
require_login();

if (is_dinkes()) {
    $rows = q('SELECT * FROM log_audit ORDER BY id_log DESC LIMIT 300')->fetchAll();
} else {
    $fk = my_fk();
    $rows = q("SELECT l.* FROM log_audit l
               WHERE (l.nama_tabel = 'inventaris' AND l.id_referensi LIKE ?)
                  OR (l.nama_tabel = 'konsumsi' AND l.id_referensi LIKE ?)
                  OR (l.nama_tabel = 'redistribusi' AND l.id_referensi IN
                        (SELECT id_redistribusi FROM redistribusi WHERE id_pengirim = ? OR id_penerima = ?))
                  OR (l.nama_tabel = 'akun' AND l.id_referensi IN (SELECT id_akun FROM akun WHERE id_fasilitas = ?))
               ORDER BY l.id_log DESC LIMIT 300", [$fk . '/%', $fk . '/%', $fk, $fk, $fk])->fetchAll();
}

layout_start('Log Audit', 'audit.php', 'Setiap aktivitas penting tercatat otomatis: registrasi, perubahan stok, persetujuan, pengiriman, dan serah terima.');
?>
<div class="card">
  <div class="table-wrap"><table>
    <tr><th>Waktu</th><th>Tabel</th><th>Referensi</th><th>Aksi</th><th>Detail</th><th>Oleh</th></tr>
    <?php foreach ($rows as $l): ?>
    <tr><td class="sub" style="white-space:nowrap"><?= tglwaktu($l['waktu']) ?></td><td><?= e($l['nama_tabel']) ?></td>
      <td><?= $l['nama_tabel'] === 'redistribusi' ? '<a href="redistribusi.php?id=' . (int)$l['id_referensi'] . '">#' . e($l['id_referensi']) . '</a>' : e($l['id_referensi']) ?></td>
      <td><b><?= e($l['aksi']) ?></b></td><td><?= e($l['detail']) ?></td><td class="sub"><?= e($l['oleh']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="empty">Belum ada aktivitas tercatat.</td></tr><?php endif; ?>
  </table></div>
</div>
<?php layout_end();
