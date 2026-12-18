<?php

$root = dirname(__DIR__);
$vendor = getenv('TRANSLATION_MANAGER_TEST_VENDOR') ?: $root.'/vendor';
$loader = require $vendor.'/autoload.php';

// Composer normally supplies these mappings. An alternate vendor directory
// lets the suite use an existing dependency installation during offline work.
if ($vendor !== $root.'/vendor') {
    $composer = json_decode(file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach (['autoload', 'autoload-dev'] as $section) {
        foreach ($composer[$section]['psr-4'] as $namespace => $path) {
            $loader->setPsr4($namespace, $root.'/'.$path);
        }
    }
}

$_ENV['COMPOSER_VENDOR_DIR'] = $vendor;
