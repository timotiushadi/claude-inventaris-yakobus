<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `route.unknown`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['routes'] = ['rute.tidak.ada'];

return ['expect' => 'route.unknown'] + $base;
