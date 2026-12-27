<?php
// Koneksi database. Default XAMPP: user root tanpa password.
// Ubah nilai di bawah bila MySQL Anda memakai user/password lain.
return [
    'db_host' => getenv('MS_DB_HOST') !== false ? getenv('MS_DB_HOST') : 'localhost',
    'db_port' => getenv('MS_DB_PORT') !== false ? getenv('MS_DB_PORT') : '3306',
    'db_name' => 'medshare',
    'db_user' => getenv('MS_DB_USER') !== false ? getenv('MS_DB_USER') : 'root',
    'db_pass' => getenv('MS_DB_PASS') !== false ? getenv('MS_DB_PASS') : '',
];
