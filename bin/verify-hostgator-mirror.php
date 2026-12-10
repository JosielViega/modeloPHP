<?php

declare(strict_types=1);

use TemplateTools\HostgatorMirrorVerifier;

require __DIR__ . '/lib/HostgatorMirrorVerifier.php';

$root = dirname(__DIR__);
$manifest = require $root . '/deploy/hostgator/config/deploy.php';

try {
    $result = (new HostgatorMirrorVerifier($root, $manifest))->verify();
    $output = HostgatorMirrorVerifier::format($result);
    fwrite(HostgatorMirrorVerifier::passed($result) ? STDOUT : STDERR, $output);
    exit(HostgatorMirrorVerifier::passed($result) ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'DEPLOY VERIFICATION FAILED' . PHP_EOL . PHP_EOL);
    fwrite(STDERR, 'Verification error:' . PHP_EOL . '- ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
