<?php

// Fixture cacat: tepat satu kesalahan, kode galat yang diharapkan `target.shape`.
$base = require dirname(__DIR__).'/base.php';

$base['structure']['steps'][1]['target'] = ['desktop' => 'probe.screen.second'];

return ['expect' => 'target.shape'] + $base;
