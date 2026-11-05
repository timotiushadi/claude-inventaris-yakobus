<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `target.pattern`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][0]['target'] = 'Probe.Screen';

return ['expect' => 'target.pattern'] + $base;
