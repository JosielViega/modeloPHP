<?php

declare(strict_types=1);

use TemplateTools\DocumentationGuard;

require __DIR__ . '/lib/DocumentationGuard.php';

try {
    $result = (new DocumentationGuard(dirname(__DIR__)))->check();
    fwrite($result['passed'] ? STDOUT : STDERR, DocumentationGuard::format($result));
    exit($result['passed'] ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Documentation check: FAILED' . PHP_EOL . PHP_EOL);
    fwrite(STDERR, '- ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
