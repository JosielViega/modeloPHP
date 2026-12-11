<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use TemplateTools\DocumentationGuard;
use TemplateTools\ProjectStatus;

require_once dirname(__DIR__) . '/bin/lib/DocumentationGuard.php';
require_once dirname(__DIR__) . '/bin/lib/ProjectStatus.php';

final class ProjectStatusTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-status-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        $this->write('composer.json', "{\"name\":\"derived/example\"}\n");
        $this->write('README.md', "# Example\n");
        $this->write('docs/project/PROJECT_STATE.md', $this->state());
        $this->git(['init', '--quiet']);
        $this->git(['config', 'user.name', 'Fixture']);
        $this->git(['config', 'user.email', 'fixture@example.test']);
        $this->git(['add', '.']);
        $this->git(['commit', '--quiet', '-m', 'fixture']);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testReportsCleanRepositoryAndInformativeBranchDifferenceWithoutAudit(): void
    {
        $result = $this->projectStatus()->collect();
        $output = ProjectStatus::format($result);

        self::assertTrue($result['passed']);
        self::assertSame(0, $result['git']['changes']);
        self::assertFalse($result['git']['detached']);
        self::assertNull($result['deploy']);
        self::assertStringContainsString('Audit: NOT RUN', $output);
        self::assertStringContainsString('differs from current Git state', $output);
    }

    public function testReportsDirtyRepository(): void
    {
        $this->write('README.md', "# Changed\n");

        $result = $this->projectStatus()->collect();

        self::assertSame(1, $result['git']['changes']);
        self::assertStringContainsString('DIRTY (1 changes)', ProjectStatus::format($result));
    }

    public function testReportsDetachedHead(): void
    {
        $this->git(['checkout', '--detach', '--quiet', 'HEAD']);

        $result = $this->projectStatus()->collect();

        self::assertTrue($result['git']['detached']);
        self::assertStringContainsString('Branch: DETACHED', ProjectStatus::format($result));
    }

    public function testRejectsInvalidGitRepository(): void
    {
        $invalid = sys_get_temp_dir() . '/modelo-php-no-git-' . bin2hex(random_bytes(6));
        mkdir($invalid);
        file_put_contents($invalid . '/composer.json', "{\"name\":\"derived/invalid\"}\n");
        try {
            $guard = new DocumentationGuard($invalid, [], 'state.md');
            $this->expectException(RuntimeException::class);
            (new ProjectStatus($invalid, $guard, 'git', PHP_BINARY))->collect();
        } finally {
            @unlink($invalid . '/composer.json');
            @rmdir($invalid);
        }
    }

    public function testRunsApprovedAuditOnlyWhenRequested(): void
    {
        $result = $this->projectStatus($this->manifest())->collect(true);

        self::assertTrue($result['passed']);
        self::assertNotNull($result['deploy']);
        self::assertStringContainsString('Audit: PASS', ProjectStatus::format($result));
    }

    public function testReportsRejectedAudit(): void
    {
        $this->write('unclassified.txt', "unclassified\n");

        $result = $this->projectStatus($this->manifest())->collect(true);

        self::assertFalse($result['passed']);
        self::assertSame(['unclassified.txt'], $result['deploy']['unclassified']);
        self::assertStringContainsString('Audit: FAILED', ProjectStatus::format($result));
    }

    public function testCollectionDoesNotModifyProjectFiles(): void
    {
        $before = $this->fileHashes();
        $indexBefore = hash_file('sha256', $this->root . '/.git/index');

        $this->projectStatus()->collect();

        self::assertSame($before, $this->fileHashes());
        self::assertSame($indexBefore, hash_file('sha256', $this->root . '/.git/index'));
    }

    public function testRejectsAncestorRepositoryInsteadOfTreatingSubdirectoryAsRoot(): void
    {
        $subdirectory = $this->root . '/nested-project';
        mkdir($subdirectory);
        file_put_contents($subdirectory . '/composer.json', "{\"name\":\"derived/nested\"}\n");
        $guard = new DocumentationGuard($subdirectory, [], 'state.md');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('exact Git repository root');
        (new ProjectStatus($subdirectory, $guard, 'git', PHP_BINARY))->collect();
    }

    public function testRejectsComposerJsonSymlinkOutsideProject(): void
    {
        $external = sys_get_temp_dir() . '/modelo-php-composer-' . bin2hex(random_bytes(6)) . '.json';
        file_put_contents($external, "{\"name\":\"outside/project\"}\n");
        unlink($this->root . '/composer.json');
        if (!@symlink($external, $this->root . '/composer.json')) {
            @unlink($external);
            self::markTestSkipped('Symbolic links are not available in this environment.');
        }
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('composer.json is missing or unsafe');
            $this->projectStatus()->collect();
        } finally {
            @unlink($this->root . '/composer.json');
            @unlink($external);
        }
    }

    public function testDoesNotPrintInvalidDocumentedStateValues(): void
    {
        $invalid = str_replace('status=IMPLEMENTED', 'status=UNTRUSTED_VALUE', $this->state());
        $this->write('docs/project/PROJECT_STATE.md', $invalid);

        $output = ProjectStatus::format($this->projectStatus()->collect());

        self::assertStringContainsString('Documented status: Unavailable', $output);
        self::assertStringNotContainsString('UNTRUSTED_VALUE', $output);
    }

    private function projectStatus(?array $manifest = null): ProjectStatus
    {
        $guard = new DocumentationGuard(
            $this->root,
            ['README.md', 'docs/project/PROJECT_STATE.md'],
        );

        return new ProjectStatus($this->root, $guard, 'git', PHP_BINARY, $manifest);
    }

    private function manifest(): array
    {
        return [
            'include' => ['composer.json'],
            'classifications' => [
                'development' => ['README.md', 'docs/'],
                'server-managed' => [],
                'persistent-data' => [],
                'generated' => ['.git', '.git/'],
                'protected' => [],
            ],
            'classification_overrides' => [],
            'required_production' => ['composer.json'],
            'protected_names' => [],
            'protected_extensions' => [],
            'protected_directories' => [],
            'sensitive_name_patterns' => [],
        ];
    }

    /** @return array<string, string> */
    private function fileHashes(): array
    {
        return [
            'composer.json' => hash_file('sha256', $this->root . '/composer.json'),
            'README.md' => hash_file('sha256', $this->root . '/README.md'),
            'PROJECT_STATE.md' => hash_file('sha256', $this->root . '/docs/project/PROJECT_STATE.md'),
        ];
    }

    private function state(): string
    {
        return <<<'MD'
# State
<!-- project-state:start -->
current_stage=APP-02
status=IMPLEMENTED
base_branch=main
work_branch=feature/planned
manual_validation=PENDING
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

    private function git(array $arguments): string
    {
        $process = proc_open(
            array_merge(['git', '-C', $this->root], $arguments),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->root,
            null,
            ['bypass_shell' => true],
        );
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stderr);

        return $stdout;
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
