<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use TemplateTools\DeployCoverageGuard;

require_once dirname(__DIR__) . '/bin/lib/DeployCoverageGuard.php';

final class HostgatorDeployManifestTest extends TestCase
{
    private array $manifest;

    protected function setUp(): void
    {
        $this->manifest = require dirname(__DIR__) . '/deploy/hostgator/config/deploy.php';
    }

    public function testProductionAllowlistContainsRequiredApplicationItems(): void
    {
        foreach (['app/', 'bootstrap/', 'config/', 'public/index.php', 'resources/', 'routes/', 'composer.json', 'composer.lock'] as $item) {
            self::assertContains($item, $this->manifest['include']);
        }
    }

    public function testSensitiveAndServerOwnedItemsAreProtected(): void
    {
        foreach (['.env', '.env.example', '.htaccess', '.user.ini', 'php.ini', 'error_log'] as $item) {
            self::assertContains($item, $this->manifest['protected_names']);
        }

        self::assertContains('tests/', $this->manifest['classifications']['development']);
        self::assertContains('public/uploads/', $this->manifest['classifications']['persistent-data']);
        self::assertContains('storage/logs/', $this->manifest['classifications']['persistent-data']);
        self::assertContains('storage/cache/', $this->manifest['classifications']['persistent-data']);
        self::assertContains('vendor/', $this->manifest['classifications']['generated']);
        self::assertArrayNotHasKey('ignore', $this->manifest);
    }

    public function testCertificateAndLogExtensionsAreProtected(): void
    {
        foreach (['log', 'pem', 'key', 'crt', 'p12', 'pfx'] as $extension) {
            self::assertContains($extension, $this->manifest['protected_extensions']);
        }
    }

    public function testEveryCurrentBinToolIsClassifiedIndividually(): void
    {
        $development = $this->manifest['classifications']['development'];
        foreach (glob(dirname(__DIR__) . '/bin/*.php') ?: [] as $file) {
            self::assertContains('bin/' . basename($file), $development);
        }
        foreach (glob(dirname(__DIR__) . '/bin/lib/*.php') ?: [] as $file) {
            self::assertContains('bin/lib/' . basename($file), $development);
        }

        self::assertNotContains('bin/', $development);
        self::assertContains('public/index.php', $this->manifest['required_production']);
    }

    public function testDeployInvalidatesPreviousPackageBeforeAnyGate(): void
    {
        $composer = json_decode(
            (string) file_get_contents(dirname(__DIR__) . '/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertSame('@deploy:invalidate', $composer['scripts']['deploy:hostgator'][0]);
        self::assertSame('@check', $composer['scripts']['deploy:hostgator'][1]);
        self::assertSame('@php bin/verify-hostgator-mirror.php', $composer['scripts']['deploy:verify']);
        self::assertContains('bin/invalidate-hostgator-package.php', $this->manifest['classifications']['development']);
        self::assertContains('bin/verify-hostgator-mirror.php', $this->manifest['classifications']['development']);
        self::assertContains('bin/lib/HostgatorMirrorVerifier.php', $this->manifest['classifications']['development']);
        self::assertContains('bin/lib/HostgatorPackagePaths.php', $this->manifest['classifications']['development']);
    }

    public function testValidationCommandContractsRemainSeparated(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('@php bin/check-changed.php', $composer['scripts']['check:changed']);
        self::assertSame(['@composer validate --strict', '@check:changed', '@deploy:audit'], $composer['scripts']['check:quick']);
        self::assertSame('@php bin/docs-check.php', $composer['scripts']['docs:check']);
        self::assertSame('@php bin/project-status.php', $composer['scripts']['project:status']);
        self::assertSame('@php bin/task-check.php', $composer['scripts']['task:check']);
        self::assertSame(['@composer validate --strict', '@docs:check', '@lint', '@test', '@deploy:audit'], $composer['scripts']['check']);
        self::assertNotContains('@test', $composer['scripts']['check:quick']);
        self::assertNotContains('@docs:check', $composer['scripts']['check:quick']);
        self::assertNotContains('@project:status', $composer['scripts']['check']);
        self::assertNotContains('@task:check', $composer['scripts']['check']);
        self::assertNotContains('@php bin/build-hostgator-mirror.php', $composer['scripts']['check:quick']);
    }

    public function testFullLintInventoryCoversManifestAndExcludesGeneratedDependencies(): void
    {
        $result = (new DeployCoverageGuard(dirname(__DIR__), $this->manifest))->audit();

        self::assertTrue(DeployCoverageGuard::passed($result));
        self::assertContains('deploy/hostgator/config/deploy.php', $result['lintPaths']);
        self::assertNotContains('vendor/autoload.php', $result['lintPaths']);
    }
}
