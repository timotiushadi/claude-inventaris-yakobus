<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `kind`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['kind'] = 'test';

return ['expect' => 'kind'] + $base;
