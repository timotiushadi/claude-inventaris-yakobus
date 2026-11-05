<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `text.html`.
$base = require dirname(__DIR__).'/base.php';

$base['texts']['steps']['s1']['body'] = 'Tekan <b>tombol</b> ini.';

return ['expect' => 'text.html'] + $base;
