<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `routes`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['routes'] = [];

return ['expect' => 'routes'] + $base;
