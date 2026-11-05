<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `schema.keys`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['revision'] = 'x';

return ['expect' => 'schema.keys'] + $base;
