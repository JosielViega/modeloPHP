<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TemplateTools\HostgatorMirrorBuilder;
use TemplateTools\HostgatorPackagePaths;
use TemplateTools\Subprocess;

require_once dirname(__DIR__) . '/bin/lib/HostgatorMirrorBuilder.php';
require_once dirname(__DIR__) . '/bin/lib/Subprocess.php';

final class HostgatorMirrorBuilderTest extends TestCase
{
    private string $root;
    private string $mirror;
    private array $manifest;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-mirror-' . bin2hex(random_bytes(6));
        $this->mirror = $this->root . '/deploy/hostgator/mirror';
        $this->manifest = require dirname(__DIR__) . '/deploy/hostgator/config/deploy.php';

        foreach ([
            'app/.keep',
            'bootstrap/app.php',
            'config/app.php',
            'config/database.php',
            'public/index.php',
            'resources/views/.keep',
            'routes/web.php',
            'composer.json',
            'composer.lock',
            'vendor/autoload.php',
        ] as $file) {
            $this->write($file, 'safe');
        }
        $this->write('vendor/composer/installed.json', json_encode(['packages' => []], JSON_THROW_ON_ERROR));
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
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    public function testAcceptsCompleteProductionMirror(): void
    {
        $this->builder()->validate();
        self::assertFileExists($this->mirror . '/vendor/autoload.php');
        self::assertFileExists($this->mirror . '/composer.lock');
    }

    #[DataProvider('protectedPathProvider')]
    public function testRejectsProtectedPaths(string $path): void
    {
        $this->write($path, 'must not deploy');

        $this->expectException(RuntimeException::class);
        $this->builder()->validate();
    }

    public static function protectedPathProvider(): array
    {
        return [
            'environment' => ['.env'],
            'environment example' => ['.env.example'],
            'Apache rules' => ['public/.htaccess'],
            'user ini' => ['.user.ini'],
            'PHP ini' => ['php.ini'],
            'uploads' => ['public/uploads/user-file.txt'],
            'logs' => ['storage/logs/production.txt'],
            'cache' => ['storage/cache/item.txt'],
        ];
    }

    public function testRejectsPhpUnitInProductionVendor(): void
    {
        $this->write('vendor/composer/installed.json', json_encode([
            'packages' => [['name' => 'phpunit/phpunit']],
        ], JSON_THROW_ON_ERROR));

        $this->expectException(RuntimeException::class);
        $this->builder()->validate();
    }

    public function testRejectsRequiredProductionFileMissingFromMirror(): void
    {
        unlink($this->mirror . '/public/index.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Required production item is missing: public/index.php');
        $this->builder()->validate();
    }

    public function testAuditFailurePreventsBuildAndRemovesPreviousMirror(): void
    {
        $this->prepareBuildSource();
        $this->writeSource('bin/cleanup-share-media.php', '<?php');

        try {
            $this->builder()->build();
            self::fail('The build should have been blocked by the deployment audit.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('DEPLOY AUDIT FAILED', $exception->getMessage());
            self::assertStringContainsString('bin/cleanup-share-media.php', $exception->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->mirror);
    }

    public function testExplicitlyIncludedCronScriptIsCopiedToMirror(): void
    {
        $this->prepareBuildSource();
        $this->writeSource('bin/cleanup-share-media.php', '<?php');
        $this->manifest['include'][] = 'bin/cleanup-share-media.php';
        $this->manifest['required_production'][] = 'bin/cleanup-share-media.php';
        $this->writeFakeComposer();

        $result = $this->builder($this->root . '/composer.phar')->build();

        self::assertFileExists($this->mirror . '/bin/cleanup-share-media.php');
        self::assertGreaterThan(0, $result['files']);
    }

    public function testDevelopmentOverrideIsNotCopiedFromProductionDirectory(): void
    {
        $this->prepareBuildSource();
        $this->writeSource('app/AGENTS.md', 'development only');
        $this->manifest['classification_overrides']['app/AGENTS.md'] = 'development';
        $this->writeFakeComposer();

        $this->builder($this->root . '/composer.phar')->build();

        self::assertFileExists($this->mirror . '/app/.keep');
        self::assertFileDoesNotExist($this->mirror . '/app/AGENTS.md');
    }

    public function testInvalidationRemovesPreviousMirrorAndBuildInfo(): void
    {
        $this->writeSource('deploy/hostgator/build-info.json', '{"old":true}');

        $this->builder()->invalidate();

        self::assertDirectoryDoesNotExist($this->mirror);
        self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
    }

    public function testUnsafeMirrorRootInvalidatesReadinessWithoutTouchingRedirectedTarget(): void
    {
        $this->builder()->invalidate();
        $external = sys_get_temp_dir() . '/modelo-php-junction-' . bin2hex(random_bytes(6));
        mkdir($external);
        file_put_contents($external . '/sentinel.txt', 'keep');
        $this->writeSource('deploy/hostgator/build-info.json', '{"old":true}');
        if (!$this->createDirectoryLink($this->mirror, $external)) {
            @unlink($external . '/sentinel.txt');
            @rmdir($external);
            self::markTestSkipped('Directory links or junctions are not available in this environment.');
        }

        try {
            try {
                (new HostgatorPackagePaths($this->root))->invalidate();
                self::fail('An unsafe mirror root must be rejected.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('mirror', strtolower($exception->getMessage()));
            }
            self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
            self::assertFileExists($external . '/sentinel.txt');
            self::assertSame('keep', file_get_contents($external . '/sentinel.txt'));
        } finally {
            if (DIRECTORY_SEPARATOR === '\\' && is_dir($this->mirror)) {
                @rmdir($this->mirror);
            } elseif (is_link($this->mirror)) {
                @unlink($this->mirror);
            } elseif (is_dir($this->mirror)) {
                @rmdir($this->mirror);
            }
            @unlink($external . '/sentinel.txt');
            @rmdir($external);
        }
    }

    public function testInvalidManifestDoesNotLeavePreviousPackageReady(): void
    {
        $this->prepareBuildSource();
        $this->writeSource('deploy/hostgator/build-info.json', '{"old":true}');
        unset($this->manifest['classifications']);

        try {
            $this->builder()->build();
            self::fail('Invalid manifest should prevent the build.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('classifications', $exception->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->mirror);
        self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
    }

    public function testGitWorktreeMetadataFileIsNotCopied(): void
    {
        $this->prepareBuildSource();
        $this->writeSource('.git', 'gitdir: ../.git/worktrees/example');
        $this->writeFakeComposer();

        $this->builder($this->root . '/composer.phar')->build();

        self::assertFileDoesNotExist($this->mirror . '/.git');
    }

    public function testPackagePathsRejectAmbiguousRelativePaths(): void
    {
        $paths = new HostgatorPackagePaths($this->root);
        foreach (['/absolute.php', 'C:relative.php', 'public\\index.php', 'public//index.php', '../outside.php'] as $unsafe) {
            try {
                $paths->mirrorFile($unsafe);
                self::fail('Unsafe package path should be rejected: ' . $unsafe);
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    private function builder(string $composerBinary = 'composer'): HostgatorMirrorBuilder
    {
        return new HostgatorMirrorBuilder($this->root, $this->manifest, $composerBinary);
    }

    private function createDirectoryLink(string $link, string $target): bool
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

    private function write(string $relativePath, string $contents): void
    {
        $path = $this->mirror . '/' . $relativePath;
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, $contents);
    }

    private function writeSource(string $relativePath, string $contents): void
    {
        $path = $this->root . '/' . $relativePath;
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, $contents);
    }

    private function prepareBuildSource(): void
    {
        foreach ([
            'app/.keep',
            'bootstrap/app.php',
            'config/app.php',
            'config/database.php',
            'database/migrations/README.md',
            'public/assets/app.css',
            'public/index.php',
            'resources/views/.keep',
            'routes/web.php',
            'composer.json',
            'composer.lock',
        ] as $file) {
            $this->writeSource($file, 'safe');
        }
    }

    private function writeFakeComposer(): void
    {
        $this->writeSource('composer.phar', <<<'PHP'
<?php
if (in_array('--version', $argv, true)) {
    echo "Composer version 2.8.0 2026-01-01 00:00:00\n";
    exit(0);
}
$workingDirectory = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--working-dir=')) {
        $workingDirectory = substr($argument, strlen('--working-dir='));
    }
}
if ($workingDirectory === null) {
    exit(1);
}
@mkdir($workingDirectory . '/vendor/composer', 0777, true);
file_put_contents($workingDirectory . '/vendor/autoload.php', '<?php');
file_put_contents($workingDirectory . '/vendor/composer/installed.json', '{"packages":[]}');
PHP);
    }
}
