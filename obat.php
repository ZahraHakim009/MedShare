<?php
// Master obat (tabel obat): daftar baku mengacu Formularium Nasional, dikelola Dinas Kesehatan
require __DIR__ . '/inc/app.php';
require_dinkes();

$golongan = ['Obat Bebas', 'Obat Bebas Terbatas', 'Obat Keras', 'Narkotika', 'Psikotropika', 'Prekursor Farmasi'];
$dikecualikan = ['Narkotika', 'Psikotropika', 'Prekursor Farmasi'];

function dipakai($id) {
    return (int)q('SELECT (SELECT COUNT(*) FROM inventaris WHERE id_obat = ?) + (SELECT COUNT(*) FROM konsumsi WHERE id_obat = ?)
                        + (SELECT COUNT(*) FROM redistribusi WHERE id_obat = ?)', [$id, $id, $id])->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'hapus') {
            $id = $_POST['id_obat'];
            if (dipakai($id)) throw new RuntimeException("Obat $id sudah dipakai di data stok/konsumsi/redistribusi, jadi tidak bisa dihapus.");
            q('DELETE FROM obat WHERE id_obat = ?', [$id]);
            log_audit('obat', $id, 'Obat dihapus', 'Dihapus dari master obat');
            flash("Obat $id dihapus dari daftar.");
            redirect('obat.php');
        }
        $d = [
            'nama_generik'   => trim($_POST['nama_generik'] ?? ''),
            'bentuk_sediaan' => trim($_POST['bentuk_sediaan'] ?? ''),
            'kekuatan'       => trim($_POST['kekuatan'] ?? '') ?: '-',
            'satuan'         => trim($_POST['satuan'] ?? ''),
            'golongan'       => $_POST['golongan'] ?? '',
            'rantai_dingin'  => ($_POST['rantai_dingin'] ?? '') === 'Ya' ? 'Ya' : 'Tidak',
        ];
        $batas = ['nama_generik' => 60, 'bentuk_sediaan' => 30, 'kekuatan' => 20, 'satuan' => 15];
        foreach ($batas as $k => $n) {
            if ($d[$k] === '') throw new RuntimeException('Kolom ' . str_replace('_', ' ', $k) . ' wajib diisi.');
            if (mb_strlen($d[$k]) > $n) throw new RuntimeException('Kolom ' . str_replace('_', ' ', $k) . " maksimal $n karakter.");
        }
        if (!in_array($d['golongan'], $golongan, true)) throw new RuntimeException('Pilih golongan obat.');
        $id = $aksi === 'ubah' ? $_POST['id_obat'] : null;
        $kembar = q('SELECT id_obat FROM obat WHERE LOWER(nama_generik) = LOWER(?) AND LOWER(bentuk_sediaan) = LOWER(?) AND LOWER(kekuatan) = LOWER(?) AND id_obat <> ?',
                    [$d['nama_generik'], $d['bentuk_sediaan'], $d['kekuatan'], (string)$id])->fetchColumn();
        if ($kembar) throw new RuntimeException("Obat dengan nama, sediaan, dan kekuatan yang sama sudah ada ($kembar).");

        if ($aksi === 'ubah') {
            q('UPDATE obat SET nama_generik=?, bentuk_sediaan=?, kekuatan=?, satuan=?, golongan=?, rantai_dingin=? WHERE id_obat=?',
              array_merge(array_values($d), [$id]));
            log_audit('obat', $id, 'Obat diubah', $d['nama_generik'] . ' ' . $d['kekuatan'] . ' (' . $d['bentuk_sediaan'] . ')');
            flash("Data obat $id diperbarui.");
        } else {
            $max = (int)q("SELECT COALESCE(MAX(CAST(SUBSTRING(id_obat, 3) AS UNSIGNED)), 0) FROM obat")->fetchColumn();
            $id = 'OB' . str_pad((string)($max + 1), 2, '0', STR_PAD_LEFT);
            q('INSERT INTO obat (id_obat, nama_generik, bentuk_sediaan, kekuatan, satuan, golongan, rantai_dingin) VALUES (?,?,?,?,?,?,?)',
              array_merge([$id], array_values($d)));
            log_audit('obat', $id, 'Obat ditambahkan', $d['nama_generik'] . ' ' . $d['kekuatan'] . ' (' . $d['bentuk_sediaan'] . ')');
            flash("Obat baru $id ditambahkan. Sekarang obat ini bisa dipilih petugas di menu Stok Obat dan Konsumsi.");
        }
        redirect('obat.php');
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    } catch (PDOException $ex) {
        flash(db_error_message($ex), 'error');
    }
    redirect('obat.php' . (($aksi === 'ubah' && !empty($_POST['id_obat'])) ? '?ubah=' . urlencode($_POST['id_obat']) : ''));
}

$ubah = isset($_GET['ubah']) ? q('SELECT * FROM obat WHERE id_obat = ?', [$_GET['ubah']])->fetch() : null;
$rows = q('SELECT o.*, (SELECT COUNT(DISTINCT i.id_fasilitas) FROM inventaris i WHERE i.id_obat = o.id_obat AND i.stok > 0) AS jml_fasilitas,
                  (SELECT COALESCE(SUM(i.stok), 0) FROM inventaris i WHERE i.id_obat = o.id_obat) AS total_stok
           FROM obat o ORDER BY o.id_obat')->fetchAll();
$f = $ubah ?: ['nama_generik' => '', 'bentuk_sediaan' => '', 'kekuatan' => '', 'satuan' => '', 'golongan' => 'Obat Keras', 'rantai_dingin' => 'Tidak'];

layout_start('Master Obat', 'obat.php', 'Daftar baku obat yang bisa dipilih petugas saat mencatat stok dan konsumsi. Gunakan nama generik sesuai Formularium Nasional.');
?>
<div class="grid g2">
  <div class="card">
    <div class="card-head"><div><h2><?= $ubah ? 'Ubah ' . e($ubah['id_obat']) : 'Tambah obat baru' ?></h2>
      <p><?= $ubah ? 'Perubahan langsung berlaku di semua fasilitas.' : 'Kode obat dibuat otomatis (OB13, OB14, …).' ?></p></div>
      <?php if ($ubah): ?><a class="btn btn-ghost btn-sm" href="obat.php">Batal</a><?php endif; ?></div>
    <form method="post" class="stack"><?= csrf_field() ?>
      <input type="hidden" name="aksi" value="<?= $ubah ? 'ubah' : 'tambah' ?>">
      <?php if ($ubah): ?><input type="hidden" name="id_obat" value="<?= e($ubah['id_obat']) ?>"><?php endif; ?>
      <div class="fields">
        <div class="full"><label>Nama generik</label><input name="nama_generik" maxlength="60" required value="<?= e($f['nama_generik']) ?>" placeholder="Contoh: Ibuprofen"></div>
        <div><label>Bentuk sediaan</label><input name="bentuk_sediaan" list="dl-sediaan" maxlength="30" required value="<?= e($f['bentuk_sediaan']) ?>" placeholder="Tablet"></div>
        <div><label>Kekuatan</label><input name="kekuatan" maxlength="20" value="<?= e($f['kekuatan'] === '-' ? '' : $f['kekuatan']) ?>" placeholder="400 mg"><div class="help">Kosongkan bila tidak ada kekuatan (mis. antasida kombinasi).</div></div>
        <div><label>Satuan terkecil</label><input name="satuan" list="dl-satuan" maxlength="15" required value="<?= e($f['satuan']) ?>" placeholder="Tablet"></div>
        <div><label>Golongan</label><select name="golongan">
          <?php foreach ($golongan as $g): ?><option <?= $f['golongan'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
        </select></div>
        <div class="full"><label>Perlu rantai dingin (disimpan 2–8 °C)?</label><select name="rantai_dingin">
          <option value="Tidak" <?= $f['rantai_dingin'] === 'Tidak' ? 'selected' : '' ?>>Tidak</option>
          <option value="Ya" <?= $f['rantai_dingin'] === 'Ya' ? 'selected' : '' ?>>Ya — hanya dikirim ke fasilitas yang punya lemari pendingin</option>
        </select></div>
      </div>
      <p class="help" style="margin:0">Obat golongan Narkotika, Psikotropika, dan Prekursor Farmasi tetap bisa dicatat stoknya, tetapi tidak ikut matching redistribusi (proposal 2.5.4).</p>
      <div><button class="btn"><?= $ubah ? 'Simpan perubahan' : 'Tambahkan ke daftar' ?></button></div>
    </form>
    <datalist id="dl-sediaan"><?php foreach (['Tablet','Tablet salut','Tablet kunyah','Kapsul','Sirup','Suspensi','Serbuk','Injeksi','Salep','Krim','Tetes mata','Tetes telinga','Infus','Supositoria','Inhaler'] as $x) echo '<option value="' . e($x) . '">'; ?></datalist>
    <datalist id="dl-satuan"><?php foreach (['Tablet','Kapsul','Botol','Ampul','Vial','Tube','Sachet','Flakon','Kolf','Pcs'] as $x) echo '<option value="' . e($x) . '">'; ?></datalist>
  </div>
  <div class="card">
    <div class="card-head"><div><h2>Setelah obat ditambahkan</h2></div></div>
    <ol class="sub" style="padding-left:18px;margin:0;display:grid;gap:8px">
      <li>Obat langsung muncul di pilihan <b>Stok Obat</b> dan formulir <b>Konsumsi</b> semua fasilitas, serta di templat CSV.</li>
      <li>Petugas mencatat stok per batch dan pemakaian bulanannya.</li>
      <li>Status (aman/surplus/defisit) baru terhitung setelah ada data konsumsi. Sebelum itu tertulis "belum ada data konsumsi".</li>
      <li>Setelah ada fasilitas yang surplus dan defisit, obat ini otomatis ikut rekomendasi redistribusi.</li>
    </ol>
  </div>
</div>

<div class="card">
  <div class="card-head"><div><h2>Daftar obat</h2><p><?= count($rows) ?> obat</p></div></div>
  <div class="table-wrap"><table>
    <tr><th>Kode</th><th>Nama generik</th><th>Sediaan</th><th>Satuan</th><th>Golongan</th><th>Rantai dingin</th><th class="num">Fasilitas punya stok</th><th class="num">Total stok</th><th></th></tr>
    <?php foreach ($rows as $o): $bisaHapus = !dipakai($o['id_obat']); ?>
    <tr>
      <td><b><?= e($o['id_obat']) ?></b></td>
      <td><b><?= e($o['nama_generik']) ?></b> <?= e(kek($o['kekuatan'])) ?></td>
      <td><?= e($o['bentuk_sediaan']) ?></td><td><?= e($o['satuan']) ?></td>
      <td><?= e($o['golongan']) ?><?= in_array($o['golongan'], $dikecualikan, true) ? '<div class="sub">tidak ikut matching</div>' : '' ?></td>
      <td><?= $o['rantai_dingin'] === 'Ya' ? '<span class="badge badge-info">2–8 °C</span>' : '–' ?></td>
      <td class="num"><?= (int)$o['jml_fasilitas'] ?></td><td class="num"><?= num($o['total_stok']) ?></td>
      <td><div class="btn-row"><a class="btn btn-ghost btn-sm" href="?ubah=<?= urlencode($o['id_obat']) ?>">Ubah</a>
        <?php if ($bisaHapus): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id_obat" value="<?= e($o['id_obat']) ?>">
          <button class="btn btn-danger btn-sm" data-confirm="Hapus <?= e($o['nama_generik']) ?> dari daftar obat?">Hapus</button></form><?php endif; ?></div></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <p class="help" style="margin-top:10px">Tombol Hapus hanya muncul untuk obat yang belum pernah dipakai di data stok, konsumsi, atau redistribusi, supaya riwayat data tidak rusak.</p>
</div>
<?php layout_end();
