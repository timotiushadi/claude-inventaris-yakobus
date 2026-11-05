<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `id`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['id'] = 'tur-lain';

return ['expect' => 'id'] + $base;
