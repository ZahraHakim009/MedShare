// MedShare - skrip kecil untuk interaksi halaman
document.addEventListener('click', function (ev) {
  var el = ev.target.closest('[data-confirm]');
  if (el && !window.confirm(el.getAttribute('data-confirm'))) ev.preventDefault();
});

// ---------------------------------------------------------------------
// Pemilih lokasi fasilitas (halaman registrasi)
// Alamat -> koordinat otomatis (geocoding OpenStreetMap Nominatim),
// titik bisa digeser, dan alamat dari titik ditampilkan untuk pengecekan.
// ---------------------------------------------------------------------
function msLocationPicker() {
  var $ = function (id) { return document.getElementById(id); };
  var latEl = $('lat'), lngEl = $('lng'), info = $('geo-info'), hasil = $('geo-hasil');
  var btnCari = $('geo-cari'), btnSaya = $('geo-saya'), tampil = $('geo-koordinat');
  var NOMINATIM = 'https://nominatim.openstreetmap.org/';

  function pesan(teks, jenis) { info.textContent = teks; info.className = 'geo-info geo-' + (jenis || 'info'); }
  function tulisKoordinat() {
    tampil.textContent = latEl.value && lngEl.value ? latEl.value + ', ' + lngEl.value : 'belum ditentukan';
  }

  // Tanpa internet Leaflet tidak termuat: koordinat diisi manual
  if (typeof L === 'undefined') {
    $('geo-manual').open = true;
    btnCari.disabled = true; btnSaya.disabled = true;
    pesan('Peta tidak dapat dimuat (periksa koneksi internet). Isi latitude dan longitude secara manual.', 'warn');
    latEl.addEventListener('input', tulisKoordinat); lngEl.addEventListener('input', tulisKoordinat);
    tulisKoordinat();
    return;
  }

  var peta = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' });
  var satelit = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    { maxZoom: 19, attribution: 'Citra &copy; Esri' });
  var map = L.map('map', { layers: [peta] }).setView([-2.5, 117.5], 5);   // seluruh Indonesia
  L.control.layers({ 'Peta': peta, 'Satelit': satelit }).addTo(map);
  var marker = null;

  // Nominatim membatasi 1 permintaan per detik
  var terakhir = 0;
  function ambil(url) {
    var tunggu = Math.max(0, 1100 - (Date.now() - terakhir));
    return new Promise(function (ok) { setTimeout(ok, tunggu); }).then(function () {
      terakhir = Date.now();
      return fetch(url, { headers: { 'Accept-Language': 'id' } }).then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      });
    });
  }

  function cekAlamatTitik(lat, lng) {
    pesan('Membaca alamat di titik ini…');
    ambil(NOMINATIM + 'reverse?format=jsonv2&zoom=18&lat=' + lat + '&lon=' + lng)
      .then(function (d) {
        pesan(d && d.display_name ? 'Titik ini terbaca sebagai: ' + d.display_name + '. Pastikan sudah tepat di gedung fasilitas; geser penanda bila perlu.'
                                  : 'Titik dipilih. Pastikan penanda tepat di gedung fasilitas.', 'ok');
      })
      .catch(function () { pesan('Titik dipilih. Alamat titik tidak dapat dibaca, periksa secara visual (gunakan tampilan Satelit).', 'ok'); });
  }

  function pasangTitik(lat, lng, zoom, baca) {
    lat = +lat; lng = +lng;
    if (marker) marker.setLatLng([lat, lng]);
    else {
      marker = L.marker([lat, lng], { draggable: true, title: 'Geser ke gedung fasilitas' }).addTo(map);
      marker.on('dragend', function () { var p = marker.getLatLng(); pasangTitik(p.lat, p.lng, null, true); });
    }
    latEl.value = lat.toFixed(6); lngEl.value = lng.toFixed(6);
    tulisKoordinat();
    $('geo-cek').checked = false;
    if (zoom) map.setView([lat, lng], zoom); else map.panTo([lat, lng]);
    if (baca) cekAlamatTitik(lat.toFixed(6), lng.toFixed(6));
  }

  // Alamat Indonesia sering terlalu rinci untuk OpenStreetMap: coba bertahap dari yang paling lengkap
  function variasiAlamat(teks) {
    var t = teks.replace(/\s+/g, ' ').replace(/\bKec\.\s*/gi, 'Kecamatan ').replace(/\bKab\.\s*/gi, 'Kabupaten ')
                .replace(/\bKel\.\s*/gi, 'Kelurahan ').replace(/\bDs\.\s*/gi, 'Desa ').replace(/\bNo\.?\s*\d+[A-Za-z]?/gi, '').trim();
    var bagian = t.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    var hasilV = [];
    for (var i = 0; i < bagian.length && hasilV.length < 3; i++) hasilV.push(bagian.slice(i).join(', '));
    return hasilV;
  }

  function cari() {
    var teks = $('alamat').value.trim();
    if (teks.length < 5) { pesan('Tulis alamat terlebih dahulu (minimal nama jalan/desa, kecamatan, dan kabupaten/kota).', 'warn'); return; }
    var daftar = variasiAlamat(teks);
    hasil.innerHTML = ''; btnCari.disabled = true;
    pesan('Mencari lokasi alamat…');
    (function coba(i) {
      if (i >= daftar.length) {
        btnCari.disabled = false;
        pesan('Alamat tidak ditemukan di peta. Coba tulis lebih umum (desa/kelurahan, kecamatan, kabupaten), atau klik langsung lokasi fasilitas di peta.', 'warn');
        return;
      }
      ambil(NOMINATIM + 'search?format=jsonv2&countrycodes=id&limit=5&q=' + encodeURIComponent(daftar[i]))
        .then(function (r) {
          if (!r.length) return coba(i + 1);
          btnCari.disabled = false;
          var kasar = i > 0;
          if (r.length === 1) {
            pasangTitik(r[0].lat, r[0].lon, kasar ? 15 : 18, false);
            pesan((kasar ? 'Alamat lengkap tidak ditemukan; titik diletakkan di area "' + daftar[i] + '". ' : 'Lokasi ditemukan: ' + r[0].display_name + '. ')
                  + 'Periksa di peta dan geser penanda tepat ke gedung fasilitas.', kasar ? 'warn' : 'ok');
            return;
          }
          pesan('Ditemukan ' + r.length + ' kemungkinan lokasi. Pilih yang sesuai:', 'info');
          r.forEach(function (x) {
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'geo-pilihan'; b.textContent = x.display_name;
            b.onclick = function () {
              hasil.innerHTML = '';
              pasangTitik(x.lat, x.lon, kasar ? 15 : 18, false);
              pesan('Dipilih: ' + x.display_name + '. Periksa di peta dan geser penanda tepat ke gedung fasilitas.', 'ok');
            };
            hasil.appendChild(b);
          });
        })
        .catch(function () {
          btnCari.disabled = false;
          pesan('Layanan pencarian alamat tidak dapat dihubungi. Klik langsung lokasi fasilitas di peta, atau isi koordinat manual.', 'warn');
        });
    })(0);
  }

  btnCari.addEventListener('click', cari);
  $('alamat').addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); cari(); } });
  map.on('click', function (e) { hasil.innerHTML = ''; pasangTitik(e.latlng.lat, e.latlng.lng, null, true); });

  btnSaya.addEventListener('click', function () {
    if (!navigator.geolocation) { pesan('Browser tidak mendukung lokasi perangkat.', 'warn'); return; }
    pesan('Meminta lokasi perangkat… izinkan akses lokasi di browser.');
    navigator.geolocation.getCurrentPosition(
      function (p) { hasil.innerHTML = ''; pasangTitik(p.coords.latitude, p.coords.longitude, 18, true); },
      function () { pesan('Lokasi perangkat tidak dapat diambil (izin ditolak atau GPS mati).', 'warn'); },
      { enableHighAccuracy: true, timeout: 15000 });
  });

  // Koordinat manual tetap bisa diketik; penanda ikut berpindah
  function dariManual() {
    var a = parseFloat(latEl.value), b = parseFloat(lngEl.value);
    if (!isNaN(a) && !isNaN(b)) pasangTitik(a, b, 17, true);
  }
  latEl.addEventListener('change', dariManual); lngEl.addEventListener('change', dariManual);

  // Setelah formulir ditolak server, tampilkan lagi titik yang sudah dipilih
  if (latEl.value && lngEl.value) pasangTitik(latEl.value, lngEl.value, 17, false);
  tulisKoordinat();
}

// Peta seluruh fasilitas (halaman fasilitas)
function msFacilityMap(id, points, focus) {
  if (typeof L === 'undefined') return;
  var map = L.map(id);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 18, attribution: '&copy; OpenStreetMap'
  }).addTo(map);
  var bounds = [];
  points.forEach(function (p) {
    var isFocus = p.id === focus;
    var m = L.circleMarker([p.lat, p.lng], {
      radius: isFocus ? 10 : 7, color: '#2C365A', weight: 2,
      fillColor: isFocus ? '#2C365A' : '#EEE8DF', fillOpacity: 1
    }).addTo(map);
    m.bindPopup('<b>' + p.id + '</b> ' + p.nama + '<br>' + p.alamat);
    bounds.push([p.lat, p.lng]);
  });
  if (bounds.length) map.fitBounds(bounds, { padding: [30, 30] });
}
