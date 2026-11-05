<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `step.keys`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][0]['extra'] = true;

return ['expect' => 'step.keys'] + $base;
