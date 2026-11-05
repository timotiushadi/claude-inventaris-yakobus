<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `text.missing`.
$base = require dirname(__DIR__).'/base.php';

unset($base['texts']['steps']['s2']['body']);

return ['expect' => 'text.missing'] + $base;
