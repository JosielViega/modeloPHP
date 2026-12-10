<?php

declare(strict_types=1);

use TemplateTools\ChangedFiles;
use TemplateTools\PhpLinter;

require __DIR__ . '/lib/ChangedFiles.php';
require __DIR__ . '/lib/PhpLinter.php';

$base = null;
foreach (array_slice($argv, 1) as $argument) {
    if (!str_starts_with($argument, '--base=') || $base !== null) {
        fwrite(STDERR, 'Changed files check: FAILED' . PHP_EOL . PHP_EOL . 'Invalid argument: ' . $argument . PHP_EOL);
        exit(1);
    }
    $base = substr($argument, strlen('--base='));
    if ($base === '') {
        fwrite(STDERR, 'Changed files check: FAILED' . PHP_EOL . PHP_EOL . 'The --base value cannot be empty.' . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__);

try {
    $changes = (new ChangedFiles($root))->collect($base);
    if ($changes['paths'] === []) {
        fwrite(STDOUT, 'Changed files check: PASS' . PHP_EOL . 'No changed files found.' . PHP_EOL . PHP_EOL);
        fwrite(STDOUT, 'Targeted validation only; run composer check for the full regression suite.' . PHP_EOL);
        exit(0);
    }

    $lint = (new PhpLinter($root))->lint($changes['existing']);
    $failed = $changes['whitespaceErrors'] !== [] || $lint['errors'] !== [];
    fwrite($failed ? STDERR : STDOUT, 'Changed files check: ' . ($failed ? 'FAILED' : 'PASS') . PHP_EOL);

    if ($changes['whitespaceErrors'] !== []) {
        fwrite(STDERR, PHP_EOL . 'Whitespace errors:' . PHP_EOL);
        foreach ($changes['whitespaceErrors'] as $error) {
            fwrite(STDERR, '- ' . $error . PHP_EOL);
        }
    }
    if ($lint['errors'] !== []) {
        fwrite(STDERR, PHP_EOL . 'PHP syntax errors:' . PHP_EOL);
        foreach ($lint['errors'] as $error) {
            fwrite(STDERR, '- ' . $error . PHP_EOL);
        }
    }

    $stream = $failed ? STDERR : STDOUT;
    fwrite($stream, PHP_EOL . 'Base: ' . substr($changes['base'], 0, 7) . PHP_EOL);
    fwrite($stream, 'Changed files: ' . count($changes['paths']) . PHP_EOL);
    fwrite($stream, 'PHP files linted: ' . $lint['count'] . PHP_EOL);
    fwrite($stream, 'Deleted files: ' . count($changes['deleted']) . PHP_EOL);
    fwrite($stream, 'Whitespace: ' . ($changes['whitespaceErrors'] === [] ? 'PASS' : 'FAILED') . PHP_EOL . PHP_EOL);
    fwrite($stream, 'Targeted validation only; run composer check for the full regression suite.' . PHP_EOL);
    exit($failed ? 1 : 0);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Changed files check: FAILED' . PHP_EOL . PHP_EOL . $exception->getMessage() . PHP_EOL);
    exit(1);
}
