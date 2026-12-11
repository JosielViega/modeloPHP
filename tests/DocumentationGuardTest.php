<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use TemplateTools\DocumentationGuard;

require_once dirname(__DIR__) . '/bin/lib/DocumentationGuard.php';

final class DocumentationGuardTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-docs-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        $this->write('README.md', "# Derived project\n");
        $this->write('docs/project/PROJECT_STATE.md', $this->validState());
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testAcceptsCompleteDerivedProjectWithoutReviewedSha(): void
    {
        $result = $this->guard()->check();

        self::assertTrue($result['passed']);
        self::assertSame(2, $result['requiredDocuments']);
        self::assertSame('APP-01', $result['state']['current_stage']);
        self::assertArrayNotHasKey('last_reviewed_implementation_sha', $result['state']);
    }

    public function testReportsMissingRequiredDocument(): void
    {
        unlink($this->root . '/README.md');

        $result = $this->guard()->check();

        self::assertFalse($result['passed']);
        self::assertSame(['README.md'], $result['missing']);
    }

    public function testReportsEmptyAndWhitespaceOnlyDocuments(): void
    {
        file_put_contents($this->root . '/README.md', '');
        self::assertSame(['README.md'], $this->guard()->check()['empty']);

        file_put_contents($this->root . '/README.md', " \t\r\n");
        self::assertSame(['README.md'], $this->guard()->check()['empty']);
    }

    public function testRejectsUnsafeRequiredPath(): void
    {
        $result = (new DocumentationGuard(
            $this->root,
            ['../outside.md', 'docs/project/PROJECT_STATE.md'],
        ))->check();

        self::assertFalse($result['passed']);
        self::assertStringContainsString('../outside.md: non-canonical path', $result['invalidDocuments'][0]);
    }

    public function testReportsMissingAndInvalidStateFields(): void
    {
        $this->write('docs/project/PROJECT_STATE.md', <<<'MD'
# State
<!-- project-state:start -->
current_stage=stage with spaces
status=MADE_UP
base_branch=main
<!-- project-state:end -->
MD);

        $errors = $this->guard()->check()['invalidStateFields'];

        self::assertContains('current_stage: invalid value', $errors);
        self::assertContains('status: unsupported value', $errors);
        self::assertContains('manual_validation: missing', $errors);
    }

    public function testRejectsDuplicateStateBlocksAndMarkers(): void
    {
        $state = $this->validState();
        $this->write('docs/project/PROJECT_STATE.md', $state . "\n" . $state);

        self::assertContains(
            'state_block: expected exactly one complete marker pair',
            $this->guard()->check()['invalidStateFields'],
        );

        $this->write('docs/project/PROJECT_STATE.md', $state . "\n<!-- project-state:start -->\n");
        self::assertContains(
            'state_block: expected exactly one complete marker pair',
            $this->guard()->check()['invalidStateFields'],
        );
    }

    public function testRejectsIncompleteStateMarkers(): void
    {
        $this->write('docs/project/PROJECT_STATE.md', "# State\n<!-- project-state:start -->\nstatus=IMPLEMENTED\n");

        self::assertContains(
            'state_block: expected exactly one complete marker pair',
            $this->guard()->check()['invalidStateFields'],
        );
    }

    private function guard(): DocumentationGuard
    {
        return new DocumentationGuard(
            $this->root,
            ['README.md', 'docs/project/PROJECT_STATE.md'],
        );
    }

    private function validState(): string
    {
        return <<<'MD'
# State
<!-- project-state:start -->
current_stage=APP-01
status=IMPLEMENTED
base_branch=main
work_branch=feature/product
manual_validation=NOT_APPLICABLE
<!-- project-state:end -->
MD;
    }

    private function write(string $relative, string $contents): void
    {
        $directory = dirname($this->root . '/' . $relative);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($this->root . '/' . $relative, $contents);
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $this->removeTree($path . '/' . $name);
            }
        }
        @rmdir($path);
    }
}
