<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TemplateTools\DeployCoverageGuard;

require_once dirname(__DIR__) . '/bin/lib/DeployCoverageGuard.php';

final class DeployCoverageGuardTest extends TestCase
{
    private string $root;
    private array $manifest;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-audit-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0777, true);
        $this->write('app/index.php');
        $this->manifest = $this->manifest();
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->root)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if ($item->isLink() || $item->isFile()) {
                unlink($item->getPathname());
            } else {
                rmdir($item->getPathname());
            }
        }
        rmdir($this->root);
    }

    public function testAcceptsCompletelyClassifiedProject(): void
    {
        $result = $this->audit();

        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertSame(1, $result['productionFiles']);
    }

    public function testReportsNewUnclassifiedFile(): void
    {
        $this->write('worker.php');

        self::assertSame(['worker.php'], $this->audit()['unclassified']);
    }

    public function testReportsNewCronScriptInBin(): void
    {
        $this->write('bin/cleanup-share-media.php');

        self::assertSame(['bin/cleanup-share-media.php'], $this->audit()['unclassified']);
    }

    public function testAcceptsExplicitlyIncludedCronScript(): void
    {
        $this->write('bin/cleanup-share-media.php');
        $this->manifest['include'][] = 'bin/cleanup-share-media.php';
        $this->manifest['required_production'][] = 'bin/cleanup-share-media.php';

        $result = $this->audit();
        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertSame(2, $result['productionFiles']);
    }

    public function testFindsNewFileWithoutDependingOnGit(): void
    {
        $this->write('not-added-to-git.php');

        self::assertContains('not-added-to-git.php', $this->audit()['unclassified']);
    }

    public function testFindsRelevantArtifactEvenWhenGitignoreWouldIgnoreIt(): void
    {
        $this->write('.gitignore', "artifact.php\n");
        $this->write('artifact.php');

        self::assertSame(['artifact.php'], $this->audit()['unclassified']);
    }

    public function testAcceptsFileInsideProductionDirectory(): void
    {
        $this->write('app/Feature/NewService.php');

        $result = $this->audit();
        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertSame(2, $result['productionFiles']);
    }

    public function testReportsNewUnclassifiedDirectoryContents(): void
    {
        $this->write('scripts/cleanup.php');

        self::assertSame(['scripts/cleanup.php'], $this->audit()['unclassified']);
    }

    public function testDirectoryRuleRespectsSegmentBoundary(): void
    {
        $this->write('app-backup/index.php');

        self::assertSame(['app-backup/index.php'], $this->audit()['unclassified']);
    }

    public function testNormalizesWindowsAndLinuxSeparators(): void
    {
        $this->manifest['include'] = ['app\\'];

        self::assertTrue(DeployCoverageGuard::passed($this->audit()));
    }

    public function testRejectsProtectedFileInsideProductionArea(): void
    {
        $this->write('app/.env');

        $violations = $this->audit()['violations'];
        self::assertNotEmpty($violations);
        self::assertStringContainsString('app/.env', implode('\n', $violations));
    }

    public function testReportsClassificationConflict(): void
    {
        $this->manifest['classifications']['development'][] = 'app/index.php';

        self::assertSame(
            ['app/index.php' => ['production', 'development']],
            $this->audit()['conflicts'],
        );
    }

    public function testRejectsInvalidManifestRule(): void
    {
        $this->manifest['classifications']['development'][] = 'docs/*';

        $this->expectException(InvalidArgumentException::class);
        $this->audit();
    }

    #[DataProvider('unsafeRuleProvider')]
    public function testRejectsAbsolutePathOrTraversal(string $rule): void
    {
        $this->manifest['include'][] = $rule;

        $this->expectException(InvalidArgumentException::class);
        $this->audit();
    }

    public static function unsafeRuleProvider(): array
    {
        return [
            'absolute Windows path' => ['C:\\outside\\'],
            'absolute Unix path' => ['/outside/'],
            'traversal' => ['../outside/'],
        ];
    }

    public function testRejectsUnsafeSymbolicLink(): void
    {
        $link = $this->root . '/linked.php';
        if (!@symlink($this->root . '/app/index.php', $link)) {
            self::markTestSkipped('Symbolic links are not available in this environment.');
        }

        $result = $this->audit();
        self::assertFalse(DeployCoverageGuard::passed($result));
        self::assertStringContainsString('linked.php', implode('\n', $result['violations']));
    }

    public function testRejectsMissingRequiredProductionPath(): void
    {
        $this->manifest['required_production'][] = 'app/missing.php';

        self::assertStringContainsString(
            'app/missing.php',
            implode('\n', $this->audit()['violations']),
        );
    }

    public function testRejectsRequiredPathClassifiedAsDevelopment(): void
    {
        $this->write('tools/cron.php');
        $this->manifest['classifications']['development'][] = 'tools/cron.php';
        $this->manifest['required_production'][] = 'tools/cron.php';

        self::assertStringContainsString(
            'not exclusively production',
            implode('\n', $this->audit()['violations']),
        );
    }

    public function testSkipsGeneratedAndPersistentDirectoryContents(): void
    {
        $this->write('vendor/package/runtime.php');
        $this->write('uploads/customer-data.txt');

        self::assertTrue(DeployCoverageGuard::passed($this->audit()));
    }

    public function testFormatsCompactSuccessAndFailureOutput(): void
    {
        $success = DeployCoverageGuard::format($this->audit());
        self::assertStringContainsString('Deploy coverage: PASS', $success);
        self::assertStringContainsString('Unclassified files: 0', $success);

        $this->write('bin/cleanup-share-media.php');
        $failure = DeployCoverageGuard::format($this->audit());
        self::assertStringContainsString('DEPLOY AUDIT FAILED', $failure);
        self::assertStringContainsString('- bin/cleanup-share-media.php', $failure);
    }

    private function audit(): array
    {
        return (new DeployCoverageGuard($this->root, $this->manifest))->audit();
    }

    private function write(string $relativePath, string $contents = '<?php'): void
    {
        $path = $this->root . '/' . $relativePath;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $contents);
    }

    private function manifest(): array
    {
        return [
            'include' => ['app/'],
            'classifications' => [
                'development' => ['.gitignore'],
                'server-managed' => [],
                'persistent-data' => ['uploads/'],
                'generated' => ['.git/', 'build/', 'node_modules/', 'vendor/'],
                'protected' => ['.env'],
            ],
            'classification_overrides' => [],
            'required_production' => ['app/index.php'],
            'protected_names' => ['.env', '.htaccess'],
            'protected_extensions' => ['log', 'pem', 'key'],
            'protected_directories' => ['uploads', 'logs', 'cache'],
            'sensitive_name_patterns' => ['/secret/i', '/credential/i'],
        ];
    }
}
