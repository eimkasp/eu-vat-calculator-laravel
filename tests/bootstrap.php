<?php

require __DIR__.'/../vendor/autoload.php';

// `--parallel` starts its workers after this file, so they inherit the PHP settings in tests/php.
$settings = __DIR__.'/php';
$scanned = (string) getenv('PHP_INI_SCAN_DIR');

if (! str_contains($scanned, $settings)) {
    putenv('PHP_INI_SCAN_DIR='.$_SERVER['PHP_INI_SCAN_DIR'] = $_ENV['PHP_INI_SCAN_DIR'] = $scanned.PATH_SEPARATOR.$settings);
}
