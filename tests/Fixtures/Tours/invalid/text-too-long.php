<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `text.length`.
$base = require dirname(__DIR__).'/base.php';

$base['texts']['steps']['s1']['body'] = str_repeat('a', 401);

return ['expect' => 'text.length'] + $base;
