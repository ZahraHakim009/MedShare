<?php
// Tahap "Input stok obat" + "Sinkronisasi": stok per batch (tabel inventaris)
require __DIR__ . '/inc/app.php';
require_login();

// Unduh templat CSV (bisa dibuka & disimpan ulang dari Excel)
if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="templat_stok_medshare.csv"');
    echo "kode_obat;no_batch;stok;tanggal_kedaluwarsa\n";
    foreach (daftar_obat() as $o) echo $o['id_obat'] . ";;;\n";
    exit;
}

function simpan_batch($fk, $obat, $batch, $stok, $exp, $sumber, $mode) {
    q('INSERT INTO inventaris (id_fasilitas, id_obat, no_batch, stok, tanggal_kedaluwarsa, sumber_input, mode_input)
       VALUES (?,?,?,?,?,?,?)
       ON DUPLICATE KEY UPDATE stok = VALUES(stok), tanggal_kedaluwarsa = VALUES(tanggal_kedaluwarsa),
                               sumber_input = VALUES(sumber_input), mode_input = VALUES(mode_input)',
      [$fk, $obat, $batch, $stok, $exp, $sumber, $mode]);
}
function tanggal_iso($s) {
    $s = trim($s);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s;
    if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $s, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (is_dinkes()) redirect('stok.php');
    $fk = my_fk();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'tambah') {
            $batch = strtoupper(trim($_POST['no_batch'] ?? ''));
            $stok = (int)($_POST['stok'] ?? -1);
            if ($batch === '') throw new RuntimeException('Nomor batch wajib diisi.');
            if ($stok < 0) throw new RuntimeException('Stok tidak boleh negatif.');
            simpan_batch($fk, $_POST['id_obat'], $batch, $stok, $_POST['tanggal_kedaluwarsa'] ?: null, 'Manual', $_POST['mode_input'] === 'Luring' ? 'Luring' : 'Daring');
            flash("Batch $batch tersimpan.");
        } elseif ($aksi === 'ubah') {
            $stok = (int)$_POST['stok'];
            if ($stok < 0) throw new RuntimeException('Stok tidak boleh negatif.');
            q("UPDATE inventaris SET stok = ?, sumber_input = 'Manual' WHERE id_inventaris = ? AND id_fasilitas = ?", [$stok, (int)$_POST['id_inventaris'], $fk]);
            flash('Stok diperbarui.');
        } elseif ($aksi === 'unggah') {
            if (empty($_FILES['berkas']['tmp_name'])) throw new RuntimeException('Pilih berkas CSV terlebih dahulu.');
            $isi = file($_FILES['berkas']['tmp_name'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $isi[0] = preg_replace('/^\xEF\xBB\xBF/', '', $isi[0]);
            $sep = substr_count($isi[0], ';') >= substr_count($isi[0], ',') ? ';' : ',';
            $ok = 0; $gagal = [];
            foreach ($isi as $i => $baris) {
                $c = array_map('trim', str_getcsv($baris, $sep));
                if (!preg_match('/^OB\d+$/i', $c[0] ?? '')) continue;          // lewati judul / baris kosong
                if (($c[1] ?? '') === '' && ($c[2] ?? '') === '') continue;     // baris templat yang tidak diisi
                $exp = tanggal_iso($c[3] ?? '');
                try {
                    if (!is_numeric($c[2] ?? '') || (int)$c[2] < 0) throw new RuntimeException('stok tidak valid');
                    if (!$exp) throw new RuntimeException('tanggal kedaluwarsa tidak valid');
                    simpan_batch($fk, strtoupper($c[0]), strtoupper($c[1]), (int)$c[2], $exp, 'Unggah Excel', 'Daring');
                    $ok++;
                } catch (Exception $ex) {
                    $gagal[] = 'baris ' . ($i + 1) . ' (' . ($ex instanceof PDOException ? db_error_message($ex) : $ex->getMessage()) . ')';
                }
            }
            flash("$ok baris tersimpan dari berkas.", $ok ? 'ok' : 'error');
            if ($gagal) flash('Ditolak: ' . implode('; ', array_slice($gagal, 0, 6)), 'error');
        }
        tandai_sinkron($fk);
    } catch (PDOException $ex) {
        flash(db_error_message($ex), 'error');
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    }
    redirect('stok.php');
}

$p = param();
if (is_dinkes()) {
    $daftarF = fasilitas_terverifikasi();
    $fk = isset($_GET['fk']) ? $_GET['fk'] : $daftarF[0]['id_fasilitas'];
} else {
    $fk = my_fk();
}
$rows = q("SELECT i.*, o.nama_generik, o.kekuatan, o.satuan, o.rantai_dingin, a.status,
                  DATEDIFF(i.tanggal_kedaluwarsa, ?) AS sisa_umur
           FROM inventaris i JOIN obat o ON o.id_obat = i.id_obat
           LEFT JOIN v_analisis_stok a ON a.id_fasilitas = i.id_fasilitas AND a.id_obat = i.id_obat
           WHERE i.id_fasilitas = ?
             AND NOT (i.no_batch IS NULL AND i.stok = 0 AND EXISTS (SELECT 1 FROM inventaris x
                      WHERE x.id_fasilitas = i.id_fasilitas AND x.id_obat = i.id_obat AND x.no_batch IS NOT NULL))
           ORDER BY i.id_obat, i.tanggal_kedaluwarsa", [$p['tanggal_acuan'], $fk])->fetchAll();
$f = fasilitas($fk);

layout_start(is_dinkes() ? 'Stok Fasilitas' : 'Stok Obat', 'stok.php',
    'Stok dicatat per nomor batch. Data disimpan di tabel inventaris dan langsung dipakai untuk klasifikasi dan matching.');

if (is_dinkes()): ?>
  <?= info_fasilitas_menunggu() ?>
  <div class="tabs"><?php foreach ($daftarF as $d): ?><a class="<?= $d['id_fasilitas'] === $fk ? 'on' : '' ?>" href="?fk=<?= e($d['id_fasilitas']) ?>" title="Akun: <?= e($d['username'] ?: '-') ?>"><?= e(label_fasilitas($d)) ?></a><?php endforeach; ?></div>
<?php else: ?>
<div class="grid g2">
  <div class="card">
    <div class="card-head"><div><h2>Input manual</h2><p>Batch yang sama akan diperbarui, batch baru akan ditambahkan.</p></div></div>
    <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
      <div class="fields">
        <div class="full"><label>Obat (daftar baku Fornas)</label><select name="id_obat">
          <?php foreach (daftar_obat() as $o): ?><option value="<?= e($o['id_obat']) ?>"><?= e($o['id_obat'] . ' · ' . $o['nama_generik'] . ' ' . kek($o['kekuatan']) . ' (' . $o['bentuk_sediaan'] . ')') ?></option><?php endforeach; ?>
        </select></div>
        <div><label>Nomor batch</label><input name="no_batch" required placeholder="B2712xxx"></div>
        <div><label>Jumlah stok</label><input type="number" name="stok" min="0" required></div>
        <div><label>Tanggal kedaluwarsa</label><input type="date" name="tanggal_kedaluwarsa" required></div>
        <div><label>Mode input</label><select name="mode_input"><option>Daring</option><option value="Luring">Luring (disinkronkan kemudian)</option></select></div>
      </div>
      <div><button class="btn">Simpan stok</button></div>
      <p class="help" style="margin:0">Obat yang dibutuhkan belum ada di daftar? Daftar obat adalah daftar baku yang dikelola Dinas Kesehatan. Ajukan penambahan ke Dinas Kesehatan.</p>
    </form>
  </div>
  <div class="card">
    <div class="card-head"><div><h2>Unggah dari Excel</h2><p>Simpan lembar Excel sebagai CSV, lalu unggah di sini.</p></div></div>
    <form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="aksi" value="unggah">
      <div><label>Berkas CSV</label><input type="file" name="berkas" accept=".csv,text/csv" required>
        <div class="help">Kolom: kode_obat; no_batch; stok; tanggal_kedaluwarsa (YYYY-MM-DD atau DD/MM/YYYY). Pemisah titik koma atau koma.</div></div>
      <div class="btn-row"><button class="btn">Unggah</button><a class="btn btn-ghost" href="?template=1">Unduh templat</a></div>
    </form>
    <p class="help" style="margin-top:14px">Baris yang tidak wajar (stok negatif, kode obat tidak dikenal, tanggal kosong) otomatis ditolak sistem.</p>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><div><h2>Stok per batch · <?= e($f['nama_fasilitas']) ?></h2><p>Sinkron terakhir <?= tglwaktu($f['terakhir_sinkron']) ?></p></div></div>
  <div class="table-wrap"><table>
    <tr><th>Obat</th><th>Batch</th><th class="num">Stok</th><th>Kedaluwarsa</th><th class="num">Sisa umur</th><th>Status obat</th><th>Input</th><?php if (!is_dinkes()): ?><th>Perbarui</th><?php endif; ?></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><b><?= e($r['nama_generik']) ?></b> <?= e(kek($r['kekuatan'])) ?><div class="sub"><?= e($r['id_obat']) ?><?= $r['rantai_dingin'] === 'Ya' ? ' · rantai dingin' : '' ?></div></td>
      <td><?= e($r['no_batch'] ?: '–') ?></td>
      <td class="num"><?= num($r['stok']) ?> <span class="sub"><?= e($r['satuan']) ?></span></td>
      <td><?= tgl($r['tanggal_kedaluwarsa']) ?></td>
      <td class="num"><?php if ($r['sisa_umur'] !== null && $r['stok'] > 0): ?>
        <span style="color:<?= $r['sisa_umur'] <= 30 ? 'var(--out)' : ($r['sisa_umur'] <= 90 ? 'var(--warn)' : 'inherit') ?>;font-weight:<?= $r['sisa_umur'] <= 90 ? 700 : 400 ?>"><?= num($r['sisa_umur']) ?> hari</span>
      <?php else: ?>–<?php endif; ?></td>
      <td><?= $r['status'] ? badge($r['status']) : '<span class="sub">belum ada data konsumsi</span>' ?></td>
      <td class="sub"><?= e($r['sumber_input']) ?> · <?= e($r['mode_input']) ?><br><?= tglwaktu($r['diperbarui_pada']) ?></td>
      <?php if (!is_dinkes()): ?>
      <td><?php if ($r['no_batch']): ?>
        <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="aksi" value="ubah"><input type="hidden" name="id_inventaris" value="<?= $r['id_inventaris'] ?>">
          <input type="number" name="stok" min="0" value="<?= (int)$r['stok'] ?>" style="width:100px"><button class="btn btn-ghost btn-sm">Simpan</button></form>
      <?php endif; ?></td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada data stok.</td></tr><?php endif; ?>
  </table></div>
</div>
<?php layout_end();
