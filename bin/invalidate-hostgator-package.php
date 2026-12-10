<?php

declare(strict_types=1);

use TemplateTools\HostgatorMirrorBuilder;

require __DIR__ . '/lib/HostgatorMirrorBuilder.php';

try {
    (new HostgatorMirrorBuilder(dirname(__DIR__), [], ''))->invalidate();
    fwrite(STDOUT, 'Previous HostGator package invalidated.' . PHP_EOL);
} catch (Throwable $exception) {
    fwrite(STDERR, 'DEPLOY INVALIDATION FAILED' . PHP_EOL);
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
