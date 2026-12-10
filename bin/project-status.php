<?php

declare(strict_types=1);

use TemplateTools\DocumentationGuard;
use TemplateTools\ProjectStatus;

require __DIR__ . '/lib/DocumentationGuard.php';
require __DIR__ . '/lib/ProjectStatus.php';

$audit = false;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--audit') {
        $audit = true;
        continue;
    }
    fwrite(STDERR, 'Project status: FAILED' . PHP_EOL . '- Unsupported argument: ' . $argument . PHP_EOL);
    exit(2);
}

try {
    $root = dirname(__DIR__);
    $result = (new ProjectStatus($root, new DocumentationGuard($root)))->collect($audit);
    fwrite($result['passed'] ? STDOUT : STDERR, ProjectStatus::format($result));
    exit($result['passed'] ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Project status: FAILED' . PHP_EOL . '- ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
