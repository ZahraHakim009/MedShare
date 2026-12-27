<?php
require __DIR__ . '/inc/app.php';
redirect(user() ? 'dashboard.php' : 'login.php');
