<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `text.orphan`.
$base = require dirname(__DIR__).'/base.php';

$base['texts']['steps']['s9'] = ['title' => 'Yatim', 'body' => 'Tidak dirujuk.'];

return ['expect' => 'text.orphan'] + $base;
