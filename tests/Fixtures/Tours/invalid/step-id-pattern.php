<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `step.id`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][0]['id'] = 'langkah1';
unset($base['texts']['steps']['s1']);

return ['expect' => 'step.id'] + $base;
