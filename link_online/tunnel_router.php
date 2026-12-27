<?php
// Router untuk server PHP bawaan saat MedShare dibagikan lewat Cloudflare Tunnel.
// Hanya halaman web yang boleh dibuka publik; folder dan file internal ditolak.
$path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('#^/(database|contoh_data|inc|link_online|docs)(/|$)#i', $path)
    || preg_match('#\.(sql|md|bat|csv)$#i', $path)
    || preg_match('#^/(config|tunnel_router|setup)\.php$#i', $path)) {
    http_response_code(403);
    echo 'Akses ditolak.';
    return true;
}
return false;   // halaman dan aset lain dilayani seperti biasa
