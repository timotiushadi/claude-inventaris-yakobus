<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `schema.version`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['schema'] = 2;

return ['expect' => 'schema.version'] + $base;
