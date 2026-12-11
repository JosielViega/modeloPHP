<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use TemplateTools\PhpLinter;

require_once dirname(__DIR__) . '/bin/lib/PhpLinter.php';

final class PhpLinterTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-lint-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->root);
    }

    public function testLintsValidAndInvalidPhpWhileIgnoringOtherAndMissingFiles(): void
    {
        file_put_contents($this->root . '/valid.php', '<?php return 1;');
        file_put_contents($this->root . '/invalid.php', '<?php invalid syntax');
        file_put_contents($this->root . '/notes.txt', '<?php invalid syntax');

        $result = (new PhpLinter($this->root))->lint([
            'notes.txt',
            'missing.php',
            'invalid.php',
            'valid.php',
        ]);

        self::assertSame(2, $result['count']);
        self::assertSame(['invalid.php', 'valid.php'], $result['paths']);
        self::assertCount(1, $result['errors']);
        self::assertStringStartsWith('invalid.php:', $result['errors'][0]);
    }

    public function testRejectsTraversalAndAmbiguousPaths(): void
    {
        $linter = new PhpLinter($this->root);

        foreach (['../outside.php', 'nested/../outside.php', '/absolute.php', 'C:/absolute.php'] as $path) {
            try {
                $linter->lint([$path]);
                self::fail('Unsafe path was accepted: ' . $path);
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }
}
