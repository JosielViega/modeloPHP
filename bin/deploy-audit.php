<?php

declare(strict_types=1);

use TemplateTools\DeployCoverageGuard;

require __DIR__ . '/lib/DeployCoverageGuard.php';

$root = dirname(__DIR__);
$manifest = require $root . '/deploy/hostgator/config/deploy.php';

try {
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
