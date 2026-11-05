<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `step.id.duplicate`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][1]['id'] = 's1';
$base['texts']['steps'] = ['s1' => $base['texts']['steps']['s1']];

return ['expect' => 'step.id.duplicate'] + $base;
