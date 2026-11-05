<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `step.shape`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][1] = 'bukan larik';
unset($base['texts']['steps']['s2']);

return ['expect' => 'step.shape'] + $base;
