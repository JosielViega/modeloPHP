<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TemplateTools\DeployCoverageGuard;
use TemplateTools\Subprocess;

require_once dirname(__DIR__) . '/bin/lib/DeployCoverageGuard.php';
require_once dirname(__DIR__) . '/bin/lib/Subprocess.php';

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
        self::assertSame(['app/index.php'], $result['productionPaths']);
        self::assertContains('app/index.php', $result['lintPaths']);
    }

    public function testAcceptsLegitimateNonCanonicalRootRepresentation(): void
    {
        $rootAlias = $this->root . '/app/..';
        $result = (new DeployCoverageGuard($rootAlias, $this->manifest))->audit();

        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertSame(['app/index.php'], $result['productionPaths']);
    }

    public function testRejectsExternalInternalAndCyclicDirectoryRedirects(): void
    {
        $external = sys_get_temp_dir() . '/modelo-php-audit-external-' . bin2hex(random_bytes(6));
        mkdir($external);
        file_put_contents($external . '/sentinel.txt', 'keep');
        try {
            foreach ([
                'external-link' => $external,
                'internal-link' => $this->root . '/app',
                'cycle-link' => $this->root,
            ] as $name => $target) {
                $link = $this->root . '/' . $name;
                if (!$this->createDirectoryRedirect($link, $target)) {
                    $this->removeDirectoryRedirect($link);
                    self::markTestSkipped('Directory redirects are not available in this environment.');
                }
                try {
                    $result = $this->audit();
                    self::assertFalse(DeployCoverageGuard::passed($result));
                    self::assertStringContainsString($name, implode('\n', $result['violations']));
                    self::assertFileExists($external . '/sentinel.txt');
                } finally {
                    $this->removeDirectoryRedirect($link);
                }
            }
            self::assertSame('keep', file_get_contents($external . '/sentinel.txt'));
        } finally {
            @unlink($external . '/sentinel.txt');
            @rmdir($external);
        }
    }

    public function testPrunesExcludedDirectoryWithoutFollowingRedirectInsideIt(): void
    {
        $external = sys_get_temp_dir() . '/modelo-php-pruned-' . bin2hex(random_bytes(6));
        mkdir($external);
        file_put_contents($external . '/sentinel.txt', 'keep');
        mkdir($this->root . '/vendor');
        $link = $this->root . '/vendor/redirected';
        if (!$this->createDirectoryRedirect($link, $external)) {
            @rmdir($this->root . '/vendor');
            @unlink($external . '/sentinel.txt');
            @rmdir($external);
            self::markTestSkipped('Directory redirects are not available in this environment.');
        }

        try {
            self::assertTrue(DeployCoverageGuard::passed($this->audit()));
            self::assertSame('keep', file_get_contents($external . '/sentinel.txt'));
        } finally {
            $this->removeDirectoryRedirect($link);
            @rmdir($this->root . '/vendor');
            @unlink($external . '/sentinel.txt');
            @rmdir($external);
        }
    }

    public function testDevelopmentOverrideInsideProductionDirectoryChangesEffectiveInventory(): void
    {
        $this->write('app/AGENTS.md', 'development instructions');
        $this->manifest['classification_overrides']['app/AGENTS.md'] = 'development';

        $result = $this->audit();
        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertSame(['app/index.php'], $result['productionPaths']);
    }

    public function testRejectsProductionOverrideOutsideAllowlist(): void
    {
        $this->write('ops/cron.php');
        $this->manifest['classification_overrides']['ops/cron.php'] = 'production';

        $result = $this->audit();
        self::assertFalse(DeployCoverageGuard::passed($result));
        self::assertStringContainsString('outside the include allowlist', implode('\n', $result['violations']));
    }

    public function testProtectedFileCannotBypassSecurityWithDevelopmentOverride(): void
    {
        $this->write('app/.env', 'SECRET=value');
        $this->manifest['classification_overrides']['app/.env'] = 'development';

        $result = $this->audit();
        self::assertFalse(DeployCoverageGuard::passed($result));
        self::assertStringContainsString('app/.env', implode('\n', $result['violations']));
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

    public function testLintInventoryIncludesNewClassifiedDevelopmentAreaAndExcludesGeneratedFiles(): void
    {
        $this->write('tools/check.php', '<?php');
        $this->write('vendor/package/generated.php', '<?php invalid');
        $this->manifest['classifications']['development'][] = 'tools/';

        $result = $this->audit();
        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertContains('tools/check.php', $result['lintPaths']);
        self::assertNotContains('vendor/package/generated.php', $result['lintPaths']);
        self::assertSame($result['lintPaths'], array_values(array_unique($result['lintPaths'])));
        $sorted = $result['lintPaths'];
        sort($sorted, SORT_STRING);
        self::assertSame($sorted, $result['lintPaths']);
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

    public function testRejectsLiteralBackslashFilesystemNameWithoutPathCollision(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Literal backslashes in filenames are not supported on Windows.');
        }
        $this->write('app\\index.php', 'ambiguous');

        $result = $this->audit();
        self::assertFalse(DeployCoverageGuard::passed($result));
        self::assertStringContainsString('Ambiguous filesystem name', implode('\n', $result['violations']));
        self::assertSame(['app/index.php'], $result['productionPaths']);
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

    public function testDetectsProductionRuleInsidePrunedGeneratedDirectory(): void
    {
        $this->write('build/app.js', 'generated');
        $this->manifest['include'][] = 'build/app.js';

        $result = $this->audit();
        self::assertSame(['production', 'generated'], $result['conflicts']['build/app.js']);
    }

    public function testDetectsProductionRuleInsidePrunedPersistentDirectory(): void
    {
        $this->write('uploads/cron.php');
        $this->manifest['include'][] = 'uploads/cron.php';

        $result = $this->audit();
        self::assertSame(['production', 'persistent-data'], $result['conflicts']['uploads/cron.php']);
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

    public function testRejectsSpecialFilesystemEntryWithoutReadingIt(): void
    {
        if (!function_exists('posix_mkfifo')) {
            self::markTestSkipped('FIFO fixtures are not supported on this platform.');
        }
        $fifo = $this->root . '/unexpected.pipe';
        if (!posix_mkfifo($fifo, 0600)) {
            self::markTestSkipped('The temporary filesystem could not create a FIFO fixture.');
        }

        try {
            $result = $this->audit();
            self::assertFalse(DeployCoverageGuard::passed($result));
            self::assertStringContainsString('Special filesystem entry', implode('\n', $result['violations']));
            self::assertStringContainsString('unexpected.pipe', implode('\n', $result['violations']));
        } finally {
            @unlink($fifo);
        }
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

    public function testAcceptsGitMetadataFileUsedByWorktrees(): void
    {
        $this->write('.git', 'gitdir: ../.git/worktrees/example');

        $result = $this->audit();
        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertNotContains('.git', $result['productionPaths']);
    }

    public function testFileRuleDoesNotAuthorizeDirectoryRecursively(): void
    {
        $this->write('assets/app.js', 'asset');
        $this->manifest['include'][] = 'assets';

        $result = $this->audit();
        self::assertFalse(DeployCoverageGuard::passed($result));
        self::assertStringContainsString(
            'Production file rule references a directory: assets',
            implode('\n', $result['violations']),
        );
        self::assertContains('assets/app.js', $result['unclassified']);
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

    private function createDirectoryRedirect(string $link, string $target): bool
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return @symlink($target, $link);
        }

        $result = Subprocess::run([
            'powershell.exe', '-NoLogo', '-NoProfile', '-NonInteractive', '-Command',
            '& { param($link, $target) New-Item -ItemType Junction -Path $link -Target $target -ErrorAction Stop | Out-Null }',
            $link, $target,
        ], $this->root);

        return $result['exitCode'] === 0 && is_dir($link);
    }

    private function removeDirectoryRedirect(string $link): void
    {
        if (DIRECTORY_SEPARATOR === '\\' && is_dir($link)) {
            @rmdir($link);
        } elseif (is_link($link)) {
            @unlink($link);
        }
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
                'generated' => ['.git', '.git/', 'build/', 'node_modules/', 'vendor/'],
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
