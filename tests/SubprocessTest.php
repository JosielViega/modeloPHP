<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use TemplateTools\Subprocess;

require_once dirname(__DIR__) . '/bin/lib/Subprocess.php';

final class SubprocessTest extends TestCase
{
    public function testCapturesLargeStdoutAndStderrAndPreservesExitCode(): void
    {
        $script = <<<'PHP'
for ($index = 0; $index < 10000; ++$index) {
    echo "stdout-{$index}\n";
    fwrite(STDERR, "stderr-{$index}\n");
}
exit(17);
PHP;

        $result = Subprocess::run([PHP_BINARY, '-r', $script], sys_get_temp_dir());

        self::assertSame(17, $result['exitCode']);
        self::assertStringContainsString('stdout-9999', $result['stdout']);
        self::assertStringContainsString('stderr-9999', $result['stderr']);
    }
}
