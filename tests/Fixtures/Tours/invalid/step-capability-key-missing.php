<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `step.capability.key`.
$base = require dirname(__DIR__).'/base.php';

unset($base['structure']['steps'][1]['capability']);

return ['expect' => 'step.capability.key'] + $base;
