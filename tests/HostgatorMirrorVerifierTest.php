<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use TemplateTools\HostgatorMirrorBuilder;
use TemplateTools\HostgatorMirrorVerifier;
use TemplateTools\Subprocess;

require_once dirname(__DIR__) . '/bin/lib/HostgatorMirrorBuilder.php';
require_once dirname(__DIR__) . '/bin/lib/Subprocess.php';

final class HostgatorMirrorVerifierTest extends TestCase
{
    private string $root;
    private string $mirror;
    private array $manifest;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-verify-' . bin2hex(random_bytes(6));
        $this->mirror = $this->root . '/deploy/hostgator/mirror';
        $this->manifest = require dirname(__DIR__) . '/deploy/hostgator/config/deploy.php';
        mkdir($this->root . '/deploy/hostgator', 0777, true);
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
            $this->write($file, 'safe-' . $file);
        }
        $this->writeFakeComposer();
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testApprovesIntactPackage(): void
    {
        $this->build();
        $result = $this->verify();

        self::assertTrue(HostgatorMirrorVerifier::passed($result));
        self::assertGreaterThan(0, $result['applicationFiles']);
        self::assertGreaterThan(0, $result['vendorFiles']);
        self::assertStringContainsString('Deploy verification: PASS', HostgatorMirrorVerifier::format($result));
    }

    public function testReportsMissingApplicationFile(): void
    {
        $this->build();
        unlink($this->mirror . '/public/index.php');

        self::assertContains('public/index.php', $this->verify()['missing']);
    }

    public function testReportsMissingRequiredCron(): void
    {
        $this->write('bin/cleanup-share-media.php', '<?php');
        $this->manifest['include'][] = 'bin/cleanup-share-media.php';
        $this->manifest['required_production'][] = 'bin/cleanup-share-media.php';
        $this->build();
        unlink($this->mirror . '/bin/cleanup-share-media.php');

        self::assertContains('bin/cleanup-share-media.php', $this->verify()['missing']);
    }

    public function testReportsModifiedApplicationContent(): void
    {
        $this->build();
        file_put_contents($this->mirror . '/public/index.php', 'changed');

        self::assertContains('public/index.php', $this->verify()['modified']);
    }

    public function testHashDetectsModificationWithSameSize(): void
    {
        $this->build();
        $path = $this->mirror . '/public/index.php';
        $content = (string) file_get_contents($path);
        file_put_contents($path, str_repeat('x', strlen($content)));

        self::assertContains('public/index.php', $this->verify()['modified']);
    }

    public function testReportsUnexpectedAndProtectedFiles(): void
    {
        $this->build();
        file_put_contents($this->mirror . '/temporary.php', '<?php');
        file_put_contents($this->mirror . '/.env', 'SECRET=not-printed');
        $result = $this->verify();

        self::assertContains('temporary.php', $result['unexpected']);
        self::assertContains('.env', $result['unexpected']);
        self::assertStringContainsString('.env', implode('\n', $result['violations']));
    }

    public function testReportsModifiedAndMissingVendorFiles(): void
    {
        $this->build();
        file_put_contents($this->mirror . '/vendor/autoload.php', '<?php changed');
        unlink($this->mirror . '/vendor/composer/installed.json');
        $result = $this->verify();

        self::assertContains('vendor/autoload.php', $result['modified']);
        self::assertContains('vendor/composer/installed.json', $result['missing']);
    }

    public function testRejectsProductionSourceChangedAfterBuild(): void
    {
        $this->build();
        file_put_contents($this->root . '/public/index.php', 'source changed');

        self::assertContains('public/index.php', $this->verify()['modified']);
    }

    public function testRejectsNewProductionSourceAfterBuild(): void
    {
        $this->build();
        $this->write('app/NewService.php', '<?php');

        self::assertContains('app/NewService.php', $this->verify()['missing']);
    }

    public function testRejectsRelevantManifestChange(): void
    {
        $this->build();
        $changed = $this->manifest;
        $changed['sensitive_name_patterns'][] = '/token/i';
        $result = (new HostgatorMirrorVerifier($this->root, $changed))->verify();

        self::assertContains('deploy/hostgator/config/deploy.php', $result['modified']);
    }

    public function testDocumentationChangeDoesNotInvalidatePackage(): void
    {
        $this->build();
        $this->write('README.md', 'documentation only');

        self::assertTrue(HostgatorMirrorVerifier::passed($this->verify()));
    }

    public function testVerificationIsReadOnly(): void
    {
        $this->build();
        $info = $this->root . '/deploy/hostgator/build-info.json';
        $before = hash_file('sha256', $info) . hash_file('sha256', $this->mirror . '/public/index.php');

        self::assertTrue(HostgatorMirrorVerifier::passed($this->verify()));
        self::assertSame($before, hash_file('sha256', $info) . hash_file('sha256', $this->mirror . '/public/index.php'));
    }

    public function testRejectsMissingCorruptAndUnknownMetadata(): void
    {
        $this->build();
        $info = $this->root . '/deploy/hostgator/build-info.json';
        unlink($info);
        $this->expectVerifierException('metadata is missing');

        file_put_contents($info, '{');
        $this->expectVerifierException('invalid JSON');

        $this->build();
        $metadata = json_decode((string) file_get_contents($info), true, 512, JSON_THROW_ON_ERROR);
        $metadata['schema_version'] = 999;
        file_put_contents($info, json_encode($metadata, JSON_THROW_ON_ERROR));
        $this->expectVerifierException('schema version');
    }

    public function testFailedBuildLeavesNoReadyMetadata(): void
    {
        $this->write('composer.phar', '<?php exit(9);');
        try {
            $this->build();
            self::fail('The build should fail.');
        } catch (RuntimeException) {
            self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
        }
    }

    public function testBuildRejectsSourceChangedDuringDependencyInstallation(): void
    {
        $this->write('composer.phar', <<<'PHP'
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
@mkdir($workingDirectory . '/vendor/composer', 0777, true);
file_put_contents($workingDirectory . '/vendor/autoload.php', '<?php');
file_put_contents($workingDirectory . '/vendor/composer/installed.json', '{"packages":[]}');
file_put_contents(dirname($workingDirectory, 3) . '/public/index.php', 'changed-during-build');
PHP);

        try {
            $this->build();
            self::fail('The source mutation should fail the build.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('changed during the build', $exception->getMessage());
            self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
            self::assertDirectoryDoesNotExist($this->mirror);
        }
    }

    public function testBuildRejectsManifestChangedDuringDependencyInstallation(): void
    {
        $this->writeManifest($this->manifest);
        $this->write('composer.phar', <<<'PHP'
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
@mkdir($workingDirectory . '/vendor/composer', 0777, true);
file_put_contents($workingDirectory . '/vendor/autoload.php', '<?php');
file_put_contents($workingDirectory . '/vendor/composer/installed.json', '{"packages":[]}');
file_put_contents(dirname($workingDirectory, 3) . '/deploy/hostgator/config/deploy.php', '<?php return [];');
PHP);

        try {
            $this->build();
            self::fail('The manifest mutation should fail the build.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('manifest file changed during the build', $exception->getMessage());
            self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
            self::assertDirectoryDoesNotExist($this->mirror);
        }
    }

    public function testDirectManifestLoaderInvalidatesReadyPackageBeforeRejectingManifest(): void
    {
        $this->build();
        $this->write('deploy/hostgator/config/deploy.php', '<?php return "invalid";');

        try {
            HostgatorMirrorBuilder::fromManifestFile($this->root, $this->root . '/composer.phar');
            self::fail('The invalid manifest should be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('must return an array', $exception->getMessage());
            self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
            self::assertDirectoryDoesNotExist($this->mirror);
        }
    }

    public function testRejectsTraversalInMetadata(): void
    {
        $this->build();
        $info = $this->root . '/deploy/hostgator/build-info.json';
        $metadata = json_decode((string) file_get_contents($info), true, 512, JSON_THROW_ON_ERROR);
        $metadata['files'][0]['path'] = '../sentinel.txt';
        file_put_contents($info, json_encode($metadata, JSON_THROW_ON_ERROR));

        $this->expectVerifierException('traversal');
    }

    public function testRejectsAbsoluteDriveRelativeAndBackslashMetadataPaths(): void
    {
        $this->build();
        $info = $this->root . '/deploy/hostgator/build-info.json';
        $original = json_decode((string) file_get_contents($info), true, 512, JSON_THROW_ON_ERROR);

        foreach (['/absolute.php', 'C:/absolute.php', 'C:relative.php', 'public\\index.php'] as $unsafe) {
            $metadata = $original;
            $metadata['files'][0]['path'] = $unsafe;
            file_put_contents($info, json_encode($metadata, JSON_THROW_ON_ERROR));
            $this->expectVerifierException('Unsafe inventory path');
        }
    }

    public function testLiteralBackslashNameCannotReplaceExpectedMirrorPath(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Literal backslashes in filenames are not supported on Windows.');
        }
        $this->build();
        $expected = $this->mirror . '/public/index.php';
        $contents = (string) file_get_contents($expected);
        unlink($expected);
        file_put_contents($this->mirror . '/public\\index.php', $contents);

        $this->expectVerifierException('Ambiguous filesystem name');
    }

    public function testDevelopmentOverrideRemainsOutsideMirrorInventory(): void
    {
        $this->write('app/AGENTS.md', 'development');
        $this->manifest['classification_overrides']['app/AGENTS.md'] = 'development';
        $this->build();
        $metadata = json_decode(
            (string) file_get_contents($this->root . '/deploy/hostgator/build-info.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertFileDoesNotExist($this->mirror . '/app/AGENTS.md');
        self::assertNotContains('app/AGENTS.md', array_column($metadata['files'], 'path'));
        self::assertTrue(HostgatorMirrorVerifier::passed($this->verify()));
    }

    public function testMirrorSymlinkAndExternalSentinelAreProtected(): void
    {
        $this->build();
        $external = sys_get_temp_dir() . '/modelo-php-sentinel-' . bin2hex(random_bytes(5));
        mkdir($external);
        file_put_contents($external . '/sentinel.txt', 'keep');
        if (!@symlink($external, $this->mirror . '/linked')) {
            $this->removeTree($external);
            self::markTestSkipped('Symbolic links are not available in this environment.');
        }

        try {
            $this->expectVerifierException('Symbolic links');
            try {
                (new HostgatorMirrorBuilder($this->root, $this->manifest, $this->root . '/composer.phar'))->invalidate();
                self::fail('Invalidation should reject the symbolic link.');
            } catch (RuntimeException) {
                self::assertFileDoesNotExist($this->root . '/deploy/hostgator/build-info.json');
                self::assertFileExists($external . '/sentinel.txt');
            }
        } finally {
            @unlink($this->mirror . '/linked');
            $this->removeTree($external);
        }
    }

    public function testRejectsSymlinkedOutputAncestorWithoutTouchingExternalFiles(): void
    {
        $root = sys_get_temp_dir() . '/modelo-php-ancestor-' . bin2hex(random_bytes(5));
        $external = sys_get_temp_dir() . '/modelo-php-external-' . bin2hex(random_bytes(5));
        mkdir($root);
        mkdir($external . '/hostgator', 0777, true);
        file_put_contents($external . '/hostgator/sentinel.txt', 'keep');
        if (!@symlink($external, $root . '/deploy')) {
            $this->removeTree($root);
            $this->removeTree($external);
            self::markTestSkipped('Symbolic links are not available in this environment.');
        }

        try {
            try {
                new HostgatorMirrorBuilder($root, $this->manifest, 'composer');
                self::fail('A symlinked output ancestor must be rejected.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Unsafe deployment directory', $exception->getMessage());
                self::assertFileExists($external . '/hostgator/sentinel.txt');
            }
        } finally {
            @unlink($root . '/deploy');
            $this->removeTree($root);
            $this->removeTree($external);
        }
    }

    public function testSourceInventoryRejectsRedirectedAncestorWithoutReadingExternalFile(): void
    {
        $external = sys_get_temp_dir() . '/modelo-php-source-external-' . bin2hex(random_bytes(6));
        mkdir($external);
        file_put_contents($external . '/index.php', 'external-production-content');
        file_put_contents($external . '/sentinel.txt', 'keep');
        @unlink($this->root . '/app/.keep');
        @rmdir($this->root . '/app');
        $link = $this->root . '/app';
        if (!$this->createDirectoryRedirect($link, $external)) {
            $this->removeDirectoryRedirect($link);
            $this->removeTree($external);
            self::markTestSkipped('Directory redirects are not available in this environment.');
        }

        try {
            try {
                (new HostgatorMirrorVerifier($this->root, $this->manifest))->sourceInventory(['app/index.php']);
                self::fail('A production source behind a redirected ancestor must be rejected.');
            } catch (RuntimeException $exception) {
                self::assertMatchesRegularExpression('/redirected|confinement/', strtolower($exception->getMessage()));
            }
            self::assertSame('external-production-content', file_get_contents($external . '/index.php'));
            self::assertSame('keep', file_get_contents($external . '/sentinel.txt'));
        } finally {
            $this->removeDirectoryRedirect($link);
            $this->removeTree($external);
        }
    }

    private function build(): void
    {
        (new HostgatorMirrorBuilder($this->root, $this->manifest, $this->root . '/composer.phar'))->build();
    }

    private function verify(): array
    {
        return (new HostgatorMirrorVerifier($this->root, $this->manifest))->verify();
    }

    private function expectVerifierException(string $message): void
    {
        try {
            $this->verify();
            self::fail('Verification should fail.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->root . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $contents);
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

    private function writeFakeComposer(): void
    {
        $this->write('composer.phar', <<<'PHP'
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

    private function writeManifest(array $manifest): void
    {
        $this->write(
            'deploy/hostgator/config/deploy.php',
            "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($manifest, true) . ";\n",
        );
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
