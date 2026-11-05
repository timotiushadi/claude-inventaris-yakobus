<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `steps`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'] = [];
unset($base['texts']['steps']);

return ['expect' => 'steps'] + $base;
