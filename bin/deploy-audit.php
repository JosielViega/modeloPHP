<?php

declare(strict_types=1);

use TemplateTools\DeployCoverageGuard;
use TemplateTools\HostgatorPackagePaths;

require __DIR__ . '/lib/DeployCoverageGuard.php';
require __DIR__ . '/lib/HostgatorPackagePaths.php';

$root = dirname(__DIR__);

try {
    $manifestPath = (new HostgatorPackagePaths($root))->manifestFile();
    $manifest = require $manifestPath;
    if (!is_array($manifest)) {
        throw new RuntimeException('Deployment manifest must return an array.');
    }
    $result = (new DeployCoverageGuard($root, $manifest))->audit();
    $output = DeployCoverageGuard::format($result);
    $stream = DeployCoverageGuard::passed($result) ? STDOUT : STDERR;
    fwrite($stream, $output);
    exit(DeployCoverageGuard::passed($result) ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'DEPLOY AUDIT FAILED' . PHP_EOL . PHP_EOL);
    fwrite(STDERR, 'Manifest or inventory error:' . PHP_EOL . '- ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
