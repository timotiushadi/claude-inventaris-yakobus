<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `status`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['status'] = 'draft';

return ['expect' => 'status'] + $base;
