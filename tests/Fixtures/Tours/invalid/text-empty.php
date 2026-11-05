<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `text.empty`.
$base = require dirname(__DIR__).'/base.php';

$base['texts']['steps']['s1']['title'] = '   ';

return ['expect' => 'text.empty'] + $base;
