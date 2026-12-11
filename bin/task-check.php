<?php

declare(strict_types=1);

use TemplateTools\TaskChecker;
use TemplateTools\TaskContract;

require_once __DIR__ . '/lib/TaskChecker.php';
require_once __DIR__ . '/lib/TaskContract.php';

$taskPath = null;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--task=') && strlen($argument) > 7 && $taskPath === null) {
        $taskPath = substr($argument, 7);
        continue;
    }
    fwrite(STDERR, 'Task check: FAILED' . PHP_EOL . '- Use exactly one --task=<relative-json-path> argument.' . PHP_EOL);
    exit(2);
}
if ($taskPath === null) {
    fwrite(STDERR, 'Task check: FAILED' . PHP_EOL . '- Missing --task=<relative-json-path> argument.' . PHP_EOL);
    exit(2);
}

try {
    $root = dirname(__DIR__);
    $contract = TaskContract::load($root, $taskPath);
    $result = (new TaskChecker($root, $contract))->check();
    fwrite($result['passed'] ? STDOUT : STDERR, TaskChecker::format($result));
    exit($result['passed'] ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Task check: FAILED' . PHP_EOL . '- ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
