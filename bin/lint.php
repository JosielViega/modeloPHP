<?php

declare(strict_types=1);

use TemplateTools\DeployCoverageGuard;
use TemplateTools\HostgatorPackagePaths;
use TemplateTools\PhpLinter;

require __DIR__ . '/lib/DeployCoverageGuard.php';
require __DIR__ . '/lib/HostgatorPackagePaths.php';
require __DIR__ . '/lib/PhpLinter.php';

$root = dirname(__DIR__);

try {
    $manifestPath = (new HostgatorPackagePaths($root))->manifestFile();
    $manifestRelative = 'deploy/hostgator/config/deploy.php';
    $linter = new PhpLinter($root);
    $manifestLint = $linter->lint([$manifestRelative]);
    if ($manifestLint['errors'] !== []) {
        throw new RuntimeException(implode(PHP_EOL, $manifestLint['errors']));
    }

    $manifest = require $manifestPath;
    if (!is_array($manifest)) {
        throw new RuntimeException('Deployment manifest must return an array.');
    }
    $audit = (new DeployCoverageGuard($root, $manifest))->audit();
    if (!DeployCoverageGuard::passed($audit)) {
        throw new RuntimeException(rtrim(DeployCoverageGuard::format($audit)));
    }

    $result = $linter->lint($audit['lintPaths']);
    if ($result['errors'] !== []) {
        fwrite(STDERR, 'PHP LINT FAILED' . PHP_EOL . PHP_EOL);
        foreach ($result['errors'] as $error) {
            fwrite(STDERR, '- ' . $error . PHP_EOL);
        }
        exit(1);
    }

    fwrite(STDOUT, "PHP syntax valid in {$result['count']} classified project files." . PHP_EOL);
} catch (Throwable $exception) {
    fwrite(STDERR, 'PHP LINT FAILED' . PHP_EOL . PHP_EOL . $exception->getMessage() . PHP_EOL);
    exit(1);
}
