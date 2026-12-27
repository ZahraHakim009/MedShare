<?php
// Tahap "Disetujui?" -> "Pengiriman obat (CDOB)" -> "Serah terima (konfirmasi + audit)"
// Aturan perpindahan status dijaga trigger database; halaman ini hanya mengirim perintah.
require __DIR__ . '/inc/app.php';
require_login();
$fk = my_fk();

function pihak_saya($r) {
    if (is_dinkes()) return 'dinkes';
    if ($r['id_pengirim'] === my_fk()) return 'pengirim';
    if ($r['id_penerima'] === my_fk()) return 'penerima';
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $r = q('SELECT * FROM redistribusi WHERE id_redistribusi = ?', [$id])->fetch();
    $pihak = $r ? pihak_saya($r) : null;
    $aksi = $_POST['aksi'] ?? '';
    try {
        if (!$pihak) throw new RuntimeException('Anda tidak terlibat dalam redistribusi ini.');
        if ($aksi === 'setuju' || $aksi === 'tolak') {
            $kolom = 'persetujuan_' . $pihak;
            if ($r['status'] !== 'Direkomendasikan' || $r[$kolom] !== 'Menunggu') throw new RuntimeException('Persetujuan Anda sudah tercatat.');
            if ($aksi === 'tolak' && trim($_POST['alasan'] ?? '') === '') throw new RuntimeException('Tuliskan alasan penolakan.');
            q("UPDATE redistribusi SET $kolom = ?, catatan = COALESCE(?, catatan) WHERE id_redistribusi = ?",
              [$aksi === 'setuju' ? 'Setuju' : 'Tolak', $aksi === 'tolak' ? 'Ditolak ' . $pihak . ': ' . trim($_POST['alasan']) : null, $id]);
            $baru = q('SELECT status FROM redistribusi WHERE id_redistribusi = ?', [$id])->fetchColumn();
            flash($aksi === 'tolak' ? "Redistribusi #$id ditolak. Sistem akan menampilkan pasangan lain."
                 : ($baru === 'Disetujui' ? "Semua pihak setuju. Redistribusi #$id siap dikirim." : "Persetujuan Anda untuk #$id tercatat."));
        } elseif ($aksi === 'kirim') {
            if ($pihak !== 'pengirim') throw new RuntimeException('Hanya fasilitas pengirim yang dapat mengirim obat.');
            if (empty($_POST['cdob'])) throw new RuntimeException('Centang konfirmasi CDOB sebelum mengirim.');
            q("UPDATE redistribusi SET status = 'Dikirim', catatan = ? WHERE id_redistribusi = ?",
              [trim($_POST['catatan'] ?? '') ?: 'Dikirim sesuai CDOB', $id]);
            flash("Redistribusi #$id dikirim. Penerima diminta melakukan serah terima.");
        } elseif ($aksi === 'terima') {
            if ($pihak !== 'penerima') throw new RuntimeException('Hanya fasilitas penerima yang dapat mengonfirmasi serah terima.');
            $cek = (array)($_POST['cek'] ?? []);
            $sesuai = ($_POST['hasil'] ?? '') === 'Sesuai';
            if ($sesuai && count($cek) < 5) throw new RuntimeException('Centang semua butir pemeriksaan sebelum menyatakan sesuai.');
            if ($sesuai) {
                q("UPDATE redistribusi SET hasil_pemeriksaan = 'Sesuai', status = 'Diterima', catatan = COALESCE(NULLIF(?, ''), catatan) WHERE id_redistribusi = ?",
                  [trim($_POST['catatan'] ?? ''), $id]);
                flash("Serah terima #$id dikonfirmasi. Stok kedua fasilitas sudah diperbarui.");
            } else {
                if (trim($_POST['catatan'] ?? '') === '') throw new RuntimeException('Jelaskan ketidaksesuaian pada catatan.');
                q("UPDATE redistribusi SET hasil_pemeriksaan = 'Tidak sesuai', status = 'Ditolak', catatan = ? WHERE id_redistribusi = ?",
                  ['Tidak sesuai saat serah terima: ' . trim($_POST['catatan']), $id]);
                flash("Redistribusi #$id dicatat tidak sesuai dan ditolak. Stok tidak berubah.", 'info');
            }
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    } catch (PDOException $ex) {
        flash(db_error_message($ex), 'error');
    }
    redirect('redistribusi.php' . (isset($_POST['kembali']) ? '?id=' . $id : ''));
}

$base = "SELECT r.*, o.nama_generik, o.kekuatan, o.satuan, o.rantai_dingin,
                fp.nama_fasilitas AS nama_pengirim, fd.nama_fasilitas AS nama_penerima, fd.alamat AS alamat_penerima
         FROM redistribusi r JOIN obat o ON o.id_obat = r.id_obat
         JOIN fasilitas fp ON fp.id_fasilitas = r.id_pengirim JOIN fasilitas fd ON fd.id_fasilitas = r.id_penerima";

function chip($label, $v) {
    $c = $v === 'Setuju' ? 'ok' : ($v === 'Tolak' ? 'out' : 'muted');
    return '<span class="badge badge-' . $c . '" title="' . e($label . ': ' . $v) . '">' . e($label) . ' ' . ($v === 'Setuju' ? '✓' : ($v === 'Tolak' ? '✕' : '…')) . '</span>';
}

// Tombol aksi sesuai peran dan status
function tombol_aksi($r, $kembali = false) {
    $pihak = pihak_saya($r);
    $hidden = csrf_field() . '<input type="hidden" name="id" value="' . $r['id_redistribusi'] . '">' . ($kembali ? '<input type="hidden" name="kembali" value="1">' : '');
    $out = '';
    if ($pihak && $r['status'] === 'Direkomendasikan' && $r['persetujuan_' . $pihak] === 'Menunggu') {
        $out .= '<form method="post">' . $hidden . '<input type="hidden" name="aksi" value="setuju"><button class="btn btn-sm">Setujui</button></form>'
              . '<details class="action"><summary class="btn btn-danger btn-sm">Tolak</summary><form method="post" class="pop">' . $hidden
              . '<input type="hidden" name="aksi" value="tolak"><label>Alasan</label><input name="alasan" required placeholder="Contoh: stok dibutuhkan untuk program">'
              . '<button class="btn btn-danger btn-sm">Tolak</button></form></details>';
    }
    if ($pihak === 'pengirim' && $r['status'] === 'Disetujui') {
        $out .= '<details class="action"><summary class="btn btn-sm">Kirim obat</summary><form method="post" class="pop">' . $hidden
              . '<input type="hidden" name="aksi" value="kirim">'
              . '<label class="check"><input type="checkbox" name="cdob" value="1" required> Dikemas & dikirim sesuai CDOB' . ($r['rantai_dingin'] === 'Ya' ? ' (suhu 2–8 °C terjaga)' : '') . ', dokumen pengiriman disertakan</label>'
              . '<label>Catatan pengiriman</label><input name="catatan" placeholder="Kurir, kendaraan, perkiraan tiba">'
              . '<button class="btn btn-sm">Tandai dikirim</button></form></details>';
    }
    if ($pihak === 'penerima' && $r['status'] === 'Dikirim') {
        $item = ['Jenis obat sesuai', 'Jumlah sesuai (' . num($r['jumlah']) . ')', 'Nomor batch ' . $r['no_batch'], 'Tanggal kedaluwarsa ' . tgl($r['tanggal_kedaluwarsa']), 'Kondisi & suhu baik'];
        $cek = '';
        foreach ($item as $i => $t) $cek .= '<label class="check"><input type="checkbox" name="cek[]" value="' . $i . '"> ' . e($t) . '</label>';
        $out .= '<details class="action"><summary class="btn btn-sm">Serah terima</summary><form method="post" class="pop">' . $hidden
              . '<input type="hidden" name="aksi" value="terima">' . $cek
              . '<label>Hasil pemeriksaan</label><select name="hasil"><option>Sesuai</option><option>Tidak sesuai</option></select>'
              . '<label>Catatan</label><input name="catatan" placeholder="Wajib diisi bila tidak sesuai">'
              . '<button class="btn btn-sm">Konfirmasi</button></form></details>';
    }
    return $out ? '<div class="btn-row">' . $out . '</div>' : '';
}

// ------------------------------- Detail -------------------------------
if (isset($_GET['id'])) {
    $r = q($base . ' WHERE r.id_redistribusi = ?', [(int)$_GET['id']])->fetch();
    if (!$r || (!is_dinkes() && $r['id_pengirim'] !== $fk && $r['id_penerima'] !== $fk)) { flash('Data tidak ditemukan.', 'error'); redirect('redistribusi.php'); }
    $log = q("SELECT * FROM log_audit WHERE (nama_tabel = 'redistribusi' AND id_referensi = ?)
              OR (nama_tabel = 'inventaris' AND id_referensi IN (?, ?) AND waktu >= ?) ORDER BY id_log",
             [$r['id_redistribusi'], $r['id_pengirim'] . '/' . $r['id_obat'] . '/' . $r['no_batch'], $r['id_penerima'] . '/' . $r['id_obat'] . '/' . $r['no_batch'], $r['tanggal_dibuat']])->fetchAll();
    $tahap = [
        ['Direkomendasikan', $r['tanggal_dibuat'], 'Pasangan ditemukan sistem, notifikasi ke kedua fasilitas'],
        ['Disetujui', $r['tanggal_disetujui'], 'Pengirim, penerima, dan Dinas Kesehatan setuju'],
        ['Dikirim', $r['tanggal_dikirim'], 'Obat dikirim sesuai CDOB'],
        ['Diterima', $r['tanggal_diterima'], 'Serah terima dikonfirmasi, stok diperbarui'],
    ];
    layout_start('Redistribusi #' . $r['id_redistribusi'], 'redistribusi.php', $r['nama_generik'] . ' ' . kek($r['kekuatan']) . ' · ' . $r['id_pengirim'] . ' → ' . $r['id_penerima']);
    ?>
    <p><a href="redistribusi.php">← Semua redistribusi</a></p>
    <div class="grid g2">
      <div class="card">
        <div class="card-head"><h2>Rincian</h2><?= badge($r['status']) ?></div>
        <div class="table-wrap"><table>
          <tr><td>Obat</td><td><b><?= e($r['nama_generik'] . ' ' . kek($r['kekuatan'])) ?></b><?= $r['rantai_dingin'] === 'Ya' ? ' · rantai dingin' : '' ?></td></tr>
          <tr><td>Batch / kedaluwarsa</td><td><?= e($r['no_batch']) ?> · <?= tgl($r['tanggal_kedaluwarsa']) ?></td></tr>
          <tr><td>Jumlah</td><td><?= num($r['jumlah']) ?> <?= e($r['satuan']) ?></td></tr>
          <tr><td>Pengirim</td><td><?= e($r['id_pengirim'] . ' ' . $r['nama_pengirim']) ?></td></tr>
          <tr><td>Penerima</td><td><?= e($r['id_penerima'] . ' ' . $r['nama_penerima']) ?><div class="sub"><?= e($r['alamat_penerima']) ?></div></td></tr>
          <tr><td>Estimasi perjalanan</td><td><?= num($r['estimasi_jarak_km'], 1) ?> km · ±<?= num($r['estimasi_waktu_menit']) ?> menit</td></tr>
          <tr><td>Skor matching</td><td><?= num($r['skor_matching'], 1) ?></td></tr>
          <tr><td>Persetujuan</td><td class="btn-row"><?= chip('Pengirim', $r['persetujuan_pengirim']) ?><?= chip('Penerima', $r['persetujuan_penerima']) ?><?= chip('Dinkes', $r['persetujuan_dinkes']) ?></td></tr>
          <tr><td>Pemeriksaan</td><td><?= e($r['hasil_pemeriksaan'] ?: '–') ?></td></tr>
          <tr><td>Catatan</td><td><?= e($r['catatan'] ?: '–') ?></td></tr>
        </table></div>
        <div style="margin-top:14px"><?= tombol_aksi($r, true) ?: '<div class="flash flash-info" style="margin:0">' . e(langkah_berikut($r)) . '</div>' ?></div>
      </div>
      <div class="card">
        <div class="card-head"><h2>Perjalanan</h2></div>
        <ul class="timeline">
          <?php foreach ($tahap as $t): ?>
            <li class="<?= $t[1] ? 'done' : '' ?>"><b><?= e($t[0]) ?></b> <span class="sub"><?= tglwaktu($t[1]) ?></span><div class="sub"><?= e($t[2]) ?></div></li>
          <?php endforeach; ?>
          <?php if ($r['status'] === 'Ditolak'): ?><li class="done"><b style="color:var(--out)">Ditolak</b><div class="sub"><?= e($r['catatan']) ?></div></li><?php endif; ?>
        </ul>
        <h3 style="margin:10px 0 8px">Jejak audit</h3>
        <div class="table-wrap"><table>
          <?php foreach ($log as $l): ?><tr><td class="sub" style="white-space:nowrap"><?= tglwaktu($l['waktu']) ?></td><td><b><?= e($l['aksi']) ?></b><?= $l['nama_tabel'] === 'inventaris' ? ' <span class="sub">' . e($l['id_referensi']) . '</span>' : '' ?><div class="sub"><?= e($l['detail']) ?></div></td><td class="sub"><?= e($l['oleh']) ?></td></tr><?php endforeach; ?>
        </table></div>
      </div>
    </div>
    <?php
    layout_end();
    exit;
}

// ------------------------------- Daftar -------------------------------
$tab = $_GET['f'] ?? 'aktif';
$where = []; $par = [];
if (!is_dinkes()) { $where[] = '(r.id_pengirim = ? OR r.id_penerima = ?)'; $par[] = $fk; $par[] = $fk; }
if ($tab === 'aktif') $where[] = "r.status IN ('Direkomendasikan','Disetujui','Dikirim')";
if ($tab === 'masuk') { $where[] = "r.id_penerima = ? AND r.status IN ('Direkomendasikan','Disetujui','Dikirim')"; $par[] = $fk; }
if ($tab === 'keluar') { $where[] = "r.id_pengirim = ? AND r.status IN ('Direkomendasikan','Disetujui','Dikirim')"; $par[] = $fk; }
if ($tab === 'dinkes') $where[] = "r.status = 'Direkomendasikan' AND r.persetujuan_dinkes = 'Menunggu'";
if ($tab === 'selesai') $where[] = "r.status = 'Diterima'";
if ($tab === 'ditolak') $where[] = "r.status = 'Ditolak'";
$rows = q($base . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY r.id_redistribusi DESC', $par)->fetchAll();

$tabs = is_dinkes()
    ? ['dinkes' => 'Perlu persetujuan dinkes', 'aktif' => 'Berjalan', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'semua' => 'Semua']
    : ['aktif' => 'Berjalan', 'masuk' => 'Permintaan masuk ke saya', 'keluar' => 'Saya kirim', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'semua' => 'Semua'];

layout_start('Redistribusi', 'redistribusi.php', 'Setiap redistribusi butuh persetujuan pengirim, penerima, dan Dinas Kesehatan sebelum obat dikirim. Stok berubah setelah penerima mengonfirmasi serah terima.');
?>
<div class="card">
  <div class="tabs"><?php foreach ($tabs as $k => $t): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="?f=<?= $k ?>"><?= e($t) ?></a><?php endforeach; ?></div>
  <div class="table-wrap"><table>
    <tr><th>#</th><th>Obat</th><th>Dari → Ke</th><th class="num">Jumlah</th><th class="num">Est. jarak</th><th>Persetujuan</th><th>Status</th><th>Aksi</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="?id=<?= $r['id_redistribusi'] ?>"><b>#<?= $r['id_redistribusi'] ?></b></a><div class="sub"><?= tgl($r['tanggal_dibuat']) ?></div></td>
      <td><b><?= e($r['nama_generik']) ?></b> <?= e(kek($r['kekuatan'])) ?><div class="sub">Batch <?= e($r['no_batch']) ?> · ED <?= tgl($r['tanggal_kedaluwarsa']) ?></div></td>
      <td><?= e($r['id_pengirim']) ?> → <?= e($r['id_penerima']) ?><div class="sub"><?= $r['id_penerima'] === $fk ? 'masuk ke Anda' : ($r['id_pengirim'] === $fk ? 'keluar dari Anda' : e($r['nama_penerima'])) ?></div></td>
      <td class="num"><?= num($r['jumlah']) ?></td>
      <td class="num"><?= num($r['estimasi_jarak_km'], 1) ?> km<div class="sub">±<?= num($r['estimasi_waktu_menit']) ?> mnt</div></td>
      <td><div class="btn-row"><?= chip('P', $r['persetujuan_pengirim']) ?><?= chip('T', $r['persetujuan_penerima']) ?><?= chip('D', $r['persetujuan_dinkes']) ?></div></td>
      <td><?= badge($r['status']) ?></td>
      <td><?= tombol_aksi($r) ?: '<div class="sub" style="margin-bottom:6px;max-width:220px">' . e(langkah_berikut($r)) . '</div><a class="btn btn-ghost btn-sm" href="?id=' . $r['id_redistribusi'] . '">Detail</a>' ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada data. <?= is_dinkes() ? 'Terbitkan rekomendasi dari menu Rekomendasi.' : 'Ajukan permintaan dari menu Permintaan Obat.' ?></td></tr><?php endif; ?>
  </table></div>
  <p class="help" style="margin-top:10px">P = pengirim, T = penerima (tujuan), D = Dinas Kesehatan. ✓ setuju · … menunggu · ✕ menolak.</p>
</div>
<?php layout_end();
