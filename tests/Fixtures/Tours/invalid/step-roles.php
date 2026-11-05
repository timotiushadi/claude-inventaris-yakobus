<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `step.roles`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][0]['roles'] = ['admin'];

return ['expect' => 'step.roles'] + $base;
