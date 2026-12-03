<?php

declare(strict_types=1);

$files = [
    ...(glob(__DIR__.'/*.test.php') ?: []),
    ...(glob(__DIR__.'/*-test.php') ?: []),
    ...(glob(__DIR__.'/*-test.mjs') ?: []),
];

sort($files);

foreach ($files as $file) {
    $command = str_ends_with($file, '.php')
        ? [PHP_BINARY, '-d', 'phar.readonly='.(int) ini_get('phar.readonly'), $file]
        : ['node', $file];
    printf("Running %s\n", basename($file));
    passthru(implode(' ', array_map('escapeshellarg', $command)), $status);
    if ($status !== 0) {
        exit($status);
    }
}
