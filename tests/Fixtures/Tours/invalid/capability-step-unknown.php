<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `capability.unknown`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][0]['capability'] = 'asset.fiktif';

return ['expect' => 'capability.unknown'] + $base;
