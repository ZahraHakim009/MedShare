<?php
// Tahap 1 alur kerja: fasilitas mendaftar -> menunggu validasi Dinas Kesehatan
require __DIR__ . '/inc/app.php';
if (user()) redirect('dashboard.php');

$v = $_POST;
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wajib = ['nama_fasilitas','jenis','alamat','latitude','longitude','kategori_wilayah','kepemilikan',
              'hari_menuju_pengadaan','punya_lemari_pendingin','nama_lengkap','profesi','no_izin','username','password'];
    foreach ($wajib as $k) {
        if (trim($v[$k] ?? '') !== '') continue;
        if ($k === 'longitude') continue;   // cukup satu pesan untuk lokasi
        $errors[] = $k === 'latitude' ? 'Lokasi fasilitas belum ditentukan. Klik "Cari lokasi dari alamat" atau klik langsung di peta.'
                                      : 'Kolom ' . str_replace('_', ' ', $k) . ' wajib diisi.';
    }
    $lat = (float)($v['latitude'] ?? 0); $lng = (float)($v['longitude'] ?? 0);
    if (trim($v['latitude'] ?? '') !== '' && ($lat < -11.5 || $lat > 6.5 || $lng < 94 || $lng > 141.5)) $errors[] = 'Titik lokasi berada di luar wilayah Indonesia.';
    if (trim($v['latitude'] ?? '') !== '' && empty($v['cek_lokasi'])) $errors[] = 'Centang konfirmasi bahwa titik lokasi di peta sudah tepat.';
    if (strlen($v['password'] ?? '') < 8) $errors[] = 'Password minimal 8 karakter.';
    if (($v['password'] ?? '') !== ($v['password2'] ?? '')) $errors[] = 'Konfirmasi password tidak sama.';
    if (!preg_match('/^[a-z0-9_.]{4,30}$/', $v['username'] ?? '')) $errors[] = 'Username 4–30 karakter: huruf kecil, angka, titik, atau garis bawah.';
    if (q('SELECT 1 FROM akun WHERE username = ?', [$v['username'] ?? ''])->fetch()) $errors[] = 'Username sudah dipakai.';

    if (!$errors) {
        try {
            db()->beginTransaction();
            // kode fasilitas baru: FK + nomor urut berikutnya
            $max = (int)q("SELECT COALESCE(MAX(CAST(SUBSTRING(id_fasilitas, 3) AS UNSIGNED)), 0) FROM fasilitas")->fetchColumn();
            $id = 'FK' . str_pad((string)($max + 1), 2, '0', STR_PAD_LEFT);
            q('INSERT INTO fasilitas (id_fasilitas, nama_fasilitas, jenis, alamat, latitude, longitude, kategori_wilayah,
                 kepemilikan, hari_menuju_pengadaan, punya_lemari_pendingin, penanggung_jawab, status_verifikasi)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,\'Menunggu\')',
              [$id, trim($v['nama_fasilitas']), $v['jenis'], trim($v['alamat']), $lat, $lng, $v['kategori_wilayah'],
               $v['kepemilikan'], (int)$v['hari_menuju_pengadaan'], $v['punya_lemari_pendingin'],
               $v['profesi'] === 'Apoteker' ? 'Apoteker' : 'TTK']);
            q('INSERT INTO akun (id_fasilitas, nama_lengkap, username, password_hash, peran, profesi, no_izin, email, no_hp, status)
               VALUES (?,?,?,?,\'Petugas Farmasi\',?,?,?,?,\'Menunggu\')',
              [$id, trim($v['nama_lengkap']), $v['username'], password_hash($v['password'], PASSWORD_DEFAULT),
               $v['profesi'], trim($v['no_izin']), trim($v['email'] ?? ''), trim($v['no_hp'] ?? '')]);
            log_audit('akun', db()->lastInsertId(), 'Registrasi', "Fasilitas $id ({$v['nama_fasilitas']}) mendaftar");
            db()->commit();
            flash("Pendaftaran terkirim dengan kode fasilitas $id. Anda bisa masuk setelah akun divalidasi Dinas Kesehatan.", 'info');
            redirect('login.php');
        } catch (PDOException $ex) {
            db()->rollBack();
            $errors[] = db_error_message($ex);
        }
    }
}

function opt($name, $val, $label = null) {
    global $v;
    $sel = (isset($v[$name]) && $v[$name] === $val) ? ' selected' : '';
    return '<option value="' . e($val) . '"' . $sel . '>' . e($label ?: $val) . '</option>';
}

auth_start('Daftar Fasilitas', 'auth-body register-body');
?>
<section class="auth-panel">
  <div class="auth-card wide">
    <a href="login.php" class="sub">← Kembali ke halaman masuk</a>
    <h2 style="margin-top:10px">Daftarkan fasilitas</h2>
    <p class="lead">Data fasilitas dan penanggung jawab farmasi akan diperiksa Dinas Kesehatan sebelum akun aktif. Lokasi fasilitas ditentukan otomatis dari alamat dan dipakai untuk menghitung estimasi jarak dan waktu tempuh antarfasilitas.</p>
    <?php foreach ($errors as $er): ?><div class="flash flash-error"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?>
      <fieldset>
        <legend>Data fasilitas</legend>
        <div class="fields">
          <div class="full"><label>Nama fasilitas</label><input id="nama_fasilitas" name="nama_fasilitas" value="<?= e($v['nama_fasilitas'] ?? '') ?>" placeholder="Contoh: Puskesmas Sungai Baru"></div>
          <div><label>Jenis</label><select name="jenis">
            <?= opt('jenis','Puskesmas Rawat Inap') ?><?= opt('jenis','Puskesmas Non Rawat Inap') ?><?= opt('jenis','RSUD') ?><?= opt('jenis','Apotek') ?>
          </select></div>
          <div><label>Kepemilikan</label><select name="kepemilikan">
            <?= opt('kepemilikan','Pemerintah') ?><?= opt('kepemilikan','Swasta') ?>
          </select><div class="help">Redistribusi hanya antarfasilitas dengan kepemilikan sama.</div></div>
          <div class="full">
            <label for="alamat">Alamat lengkap</label>
            <textarea id="alamat" name="alamat" rows="2" placeholder="Contoh: Jl. Ahmad Yani No. 10, Kel. Sukamaju, Kec. Kota, Kabupaten Kotawaringin Timur"><?= e($v['alamat'] ?? '') ?></textarea>
            <div class="help">Koordinat diisi otomatis dari alamat. Tidak perlu mengetik latitude/longitude.</div>
            <div class="btn-row" style="margin-top:10px">
              <button type="button" class="btn btn-sm" id="geo-cari">Cari lokasi dari alamat</button>
              <button type="button" class="btn btn-ghost btn-sm" id="geo-saya">Gunakan lokasi saya saat ini</button>
            </div>
          </div>
          <div class="full">
            <div id="geo-info" class="geo-info">Ketik alamat lalu klik <b>Cari lokasi dari alamat</b>, atau klik langsung lokasi fasilitas di peta.</div>
            <div id="geo-hasil" class="geo-hasil"></div>
            <div id="map"></div>
            <div class="geo-bawah">
              <span class="sub">Koordinat: <b id="geo-koordinat">belum ditentukan</b> · geser penanda untuk memperbaiki · pilih <b>Satelit</b> di pojok kanan atas peta untuk melihat gedungnya</span>
              <details id="geo-manual" class="geo-manual"><summary>Isi koordinat manual</summary>
                <div class="fields" style="margin-top:10px">
                  <div><label for="lat">Latitude</label><input id="lat" name="latitude" value="<?= e($v['latitude'] ?? '') ?>" placeholder="-2.539100"></div>
                  <div><label for="lng">Longitude</label><input id="lng" name="longitude" value="<?= e($v['longitude'] ?? '') ?>" placeholder="112.951200"></div>
                </div>
              </details>
            </div>
            <label class="check geo-konfirmasi"><input type="checkbox" id="geo-cek" name="cek_lokasi" value="1" <?= !empty($v['cek_lokasi']) ? 'checked' : '' ?>> Saya sudah memeriksa bahwa penanda di peta tepat berada di lokasi fasilitas.</label>
          </div>
          <div><label>Kategori wilayah</label><select name="kategori_wilayah">
            <?= opt('kategori_wilayah','Perkotaan') ?><?= opt('kategori_wilayah','Perdesaan') ?><?= opt('kategori_wilayah','Terpencil') ?><?= opt('kategori_wilayah','Sangat Terpencil') ?>
          </select></div>
          <div><label>Hari menuju pengadaan berikutnya</label><input type="number" min="1" name="hari_menuju_pengadaan" value="<?= e($v['hari_menuju_pengadaan'] ?? '30') ?>"></div>
          <div><label>Punya lemari pendingin obat (2–8 °C)?</label><select name="punya_lemari_pendingin">
            <?= opt('punya_lemari_pendingin','Ya') ?><?= opt('punya_lemari_pendingin','Tidak') ?>
          </select></div>
        </div>
      </fieldset>
      <fieldset>
        <legend>Penanggung jawab farmasi</legend>
        <div class="fields">
          <div><label>Nama lengkap</label><input name="nama_lengkap" value="<?= e($v['nama_lengkap'] ?? '') ?>"></div>
          <div><label>Profesi</label><select name="profesi">
            <?= opt('profesi','Apoteker') ?><?= opt('profesi','Tenaga Teknis Kefarmasian') ?>
          </select></div>
          <div><label>Nomor izin praktik (SIPA / SIPTTK)</label><input name="no_izin" value="<?= e($v['no_izin'] ?? '') ?>"></div>
          <div><label>Email</label><input type="email" name="email" value="<?= e($v['email'] ?? '') ?>"></div>
          <div><label>No. HP (untuk notifikasi SMS/WhatsApp)</label><input name="no_hp" value="<?= e($v['no_hp'] ?? '') ?>"></div>
          <div><label>Username</label><input name="username" value="<?= e($v['username'] ?? '') ?>" autocomplete="username"></div>
          <div><label>Password</label><input type="password" name="password" autocomplete="new-password"></div>
          <div><label>Ulangi password</label><input type="password" name="password2" autocomplete="new-password"></div>
        </div>
      </fieldset>
      <button class="btn" type="submit">Kirim pendaftaran</button>
    </form>
  </div>
</section>
<?php
auth_end('<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">'
       . '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>'
       . '<script>msLocationPicker();</script>');
