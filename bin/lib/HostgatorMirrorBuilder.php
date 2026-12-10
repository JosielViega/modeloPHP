<?php

declare(strict_types=1);

namespace TemplateTools;

require_once __DIR__ . '/DeployCoverageGuard.php';
require_once __DIR__ . '/HostgatorPackagePaths.php';
require_once __DIR__ . '/HostgatorMirrorVerifier.php';

use RuntimeException;

final class HostgatorMirrorBuilder
{
    private readonly HostgatorPackagePaths $paths;
    private readonly string $root;
    private readonly string $mirror;
    private readonly ?string $manifestFile;
    private readonly ?string $manifestFileFingerprint;

    public function __construct(
        string $root,
        private readonly array $manifest,
        private readonly string $composerBinary,
        ?string $manifestFile = null,
        ?string $manifestFileFingerprint = null,
    ) {
        $this->paths = new HostgatorPackagePaths($root);
        $this->root = $this->paths->root();
        $this->mirror = $this->paths->mirror();
        $defaultManifest = $this->root . '/deploy/hostgator/config/deploy.php';
        $this->manifestFile = $manifestFile ?? (is_file($defaultManifest) || is_link($defaultManifest) ? $this->paths->manifestFile() : null);
        $this->manifestFileFingerprint = $manifestFileFingerprint
            ?? ($this->manifestFile !== null ? self::fingerprintFile($this->manifestFile) : null);
    }

    public static function fromManifestFile(string $root, string $composerBinary): self
    {
        $paths = new HostgatorPackagePaths($root);
        $paths->invalidate();
        $manifestFile = $paths->manifestFile();
        $fingerprint = self::fingerprintFile($manifestFile);
        try {
            $manifest = require $manifestFile;
        } catch (\Throwable $exception) {
            throw new RuntimeException('Unable to load the deployment manifest.', 0, $exception);
        }
        if (!is_array($manifest)) {
            throw new RuntimeException('Deployment manifest must return an array.');
        }
        if (!hash_equals($fingerprint, self::fingerprintFile($manifestFile))) {
            throw new RuntimeException('Deployment manifest changed while it was being loaded.');
        }

        return new self($root, $manifest, $composerBinary, $manifestFile, $fingerprint);
    }

    /** @return array{files: int, composerVersion: string, commit: ?string} */
    public function build(): array
    {
        $this->invalidate();
        $verifier = $this->verifier();
        $verifier->assertManifestFileStable();
        $audit = (new DeployCoverageGuard($this->root, $this->manifest))->audit();
        if (!DeployCoverageGuard::passed($audit)) {
            throw new RuntimeException(rtrim(DeployCoverageGuard::format($audit)));
        }

        $this->assertProjectInputs();
        $sourceBefore = $verifier->sourceInventory($audit['productionPaths']);
        $this->paths->createMirrorDirectory();

        try {
            foreach ($audit['productionPaths'] as $relativePath) {
                $this->copyProductionFile($relativePath);
            }

            fwrite(STDOUT, 'Application files copied.' . PHP_EOL);
            $composerVersion = $this->installProductionDependencies();
            fwrite(STDOUT, 'Production Composer dependencies installed.' . PHP_EOL);

            $this->validate($audit['productionPaths']);
            $auditAfter = (new DeployCoverageGuard($this->root, $this->manifest))->audit();
            if (!DeployCoverageGuard::passed($auditAfter)) {
                throw new RuntimeException('Production source classification changed during the build.');
            }
            $sourceAfter = $verifier->sourceInventory($auditAfter['productionPaths']);
            if ($sourceBefore !== $sourceAfter) {
                throw new RuntimeException('Production source content changed during the build.');
            }

            $mirrorInventory = $verifier->mirrorInventory();
            $vendorInventory = array_values(array_filter(
                $mirrorInventory,
                static fn (array $file): bool => $file['origin'] === 'vendor',
            ));
            $inventory = array_merge($sourceBefore, $vendorInventory);
            usort($inventory, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));
            $commit = $this->currentCommit();
            $metadata = [
                'schema_version' => HostgatorMirrorVerifier::SCHEMA_VERSION,
                'status' => 'ready',
                'built_at' => gmdate(DATE_ATOM),
                'commit' => $commit,
                'working_tree_dirty' => $this->workingTreeDirty(),
                'php_version' => PHP_VERSION,
                'composer_version' => $composerVersion,
                'install_mode' => 'no-dev, classmap-authoritative',
                'file_count' => count($inventory),
                'application_file_count' => count(array_filter($inventory, static fn (array $file): bool => $file['origin'] === 'application')),
                'vendor_file_count' => count(array_filter($inventory, static fn (array $file): bool => $file['origin'] === 'vendor')),
                'deployment_manifest_sha256' => $verifier->manifestHash(),
                'files' => $inventory,
            ];

            $verifier->assertManifestFileStable();
            $verifier->assertCandidate($metadata);
            $this->writeBuildInfo($metadata);
            $published = $verifier->verify();
            if (!HostgatorMirrorVerifier::passed($published)) {
                throw new RuntimeException(rtrim(HostgatorMirrorVerifier::format($published)));
            }

            fwrite(STDOUT, 'Mirror inventory and SHA-256 verification passed.' . PHP_EOL);
            fwrite(STDOUT, 'Protected server files, uploads, logs, cache and secrets excluded.' . PHP_EOL);

            return ['files' => count($inventory), 'composerVersion' => $composerVersion, 'commit' => $commit];
        } catch (\Throwable $exception) {
            try {
                $this->invalidate();
            } catch (\Throwable $cleanup) {
                throw new RuntimeException(
                    $exception->getMessage() . ' Package invalidation also failed: ' . $cleanup->getMessage(),
                    0,
                    $exception,
                );
            }
            throw $exception;
        }
    }

    /** @param list<string> $expectedProduction */
    public function validate(array $expectedProduction = []): void
    {
        $this->paths->assertPackageSafe();
        $required = array_merge($this->manifest['required_production'], [
            'vendor/autoload.php',
            'vendor/composer/installed.json',
        ]);

        foreach ($required as $path) {
            $normalized = rtrim(str_replace('\\', '/', (string) $path), '/');
            if (!file_exists($this->mirror . '/' . $normalized)) {
                throw new RuntimeException('Required production item is missing: ' . $normalized);
            }
        }
        foreach ($expectedProduction as $path) {
            if (!is_file($this->mirror . '/' . $path) || is_link($this->mirror . '/' . $path)) {
                throw new RuntimeException('Audited production file is missing from mirror: ' . $path);
            }
        }

        $verifier = $this->verifier();
        foreach ($verifier->mirrorInventory() as $file) {
            $this->assertSafeRelativePath($file['path']);
        }

        $installed = json_decode(
            (string) file_get_contents($this->mirror . '/vendor/composer/installed.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $packages = $installed['packages'] ?? $installed;
        foreach ($packages as $package) {
            $name = strtolower((string) ($package['name'] ?? ''));
            if (str_starts_with($name, 'phpunit/') || str_starts_with($name, 'sebastian/')) {
                throw new RuntimeException('Development dependency found in production vendor: ' . $name);
            }
        }
    }

    public function invalidate(): void
    {
        $this->paths->invalidate();
    }

    private function assertProjectInputs(): void
    {
        foreach ($this->manifest['include'] as $relativePath) {
            $normalized = rtrim(str_replace('\\', '/', (string) $relativePath), '/');
            if (!file_exists($this->root . '/' . $normalized)) {
                throw new RuntimeException('Manifest include does not exist: ' . $normalized);
            }
        }
        if (!is_file($this->root . '/composer.lock')) {
            throw new RuntimeException('composer.lock is required for a reproducible production build.');
        }
    }

    private function copyProductionFile(string $relativePath): void
    {
        $relativePath = rtrim(str_replace('\\', '/', $relativePath), '/');
        $source = $this->root . '/' . $relativePath;
        if (is_link($source) || !is_file($source)) {
            throw new RuntimeException('Symbolic links are not allowed in deployment sources: ' . $relativePath);
        }
        $canonical = realpath($source);
        if ($canonical === false || !$this->isWithinRoot($canonical)) {
            throw new RuntimeException('Production source confinement could not be proven: ' . $relativePath);
        }

        $this->assertSafeRelativePath($relativePath);
        $destination = $this->paths->mirrorFile($relativePath);
        if (!copy($source, $destination)) {
            throw new RuntimeException('Unable to copy production file: ' . $relativePath);
        }
    }

    private function installProductionDependencies(): string
    {
        $command = $this->composerCommand()
            . ' install --working-dir=' . escapeshellarg($this->mirror)
            . ' --no-dev --classmap-authoritative --no-interaction --prefer-dist --no-progress';
        passthru($command, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Composer could not install production dependencies in the mirror.');
        }

        $output = [];
        exec($this->composerCommand() . ' --version --no-ansi 2>&1', $output, $versionExitCode);
        if ($versionExitCode !== 0) {
            throw new RuntimeException('Unable to determine the Composer version.');
        }
        $versionOutput = trim(implode(' ', $output));
        if (preg_match('/Composer version ([0-9]+\.[0-9]+\.[0-9]+(?:[-+][^\s]+)?)/', $versionOutput, $matches) !== 1) {
            throw new RuntimeException('Composer returned an unrecognized version string.');
        }

        return $matches[1];
    }

    private function composerCommand(): string
    {
        if (str_ends_with(strtolower($this->composerBinary), '.phar')) {
            return escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->composerBinary);
        }

        return escapeshellarg($this->composerBinary);
    }

    private function assertSafeRelativePath(string $relativePath): void
    {
        $normalized = str_replace('\\', '/', $relativePath);
        $segments = explode('/', strtolower($normalized));
        $basename = (string) end($segments);
        $extension = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
        if (str_starts_with($basename, '.env') || in_array($basename, array_map('strtolower', $this->manifest['protected_names']), true)) {
            throw new RuntimeException('Protected server file detected: ' . $normalized);
        }
        if ($extension !== '' && in_array($extension, $this->manifest['protected_extensions'], true)) {
            throw new RuntimeException('Protected file extension detected: ' . $normalized);
        }
        foreach ($segments as $segment) {
            if (in_array($segment, $this->manifest['protected_directories'], true)) {
                throw new RuntimeException('Protected directory detected: ' . $normalized);
            }
        }
        foreach ($this->manifest['sensitive_name_patterns'] as $pattern) {
            if (preg_match($pattern, $basename) === 1) {
                throw new RuntimeException('Sensitive-looking filename detected: ' . $normalized);
            }
        }
    }

    private function currentCommit(): ?string
    {
        $output = [];
        exec('git -C ' . escapeshellarg($this->root) . ' rev-parse HEAD 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            return null;
        }
        foreach ($output as $line) {
            $commit = trim($line);
            if (preg_match('/^[a-f0-9]{40}$/', $commit) === 1) {
                return $commit;
            }
        }

        return null;
    }

    private function workingTreeDirty(): ?bool
    {
        $output = [];
        exec('git -C ' . escapeshellarg($this->root) . ' status --porcelain --untracked-files=all 2>&1', $output, $exitCode);

        return $exitCode === 0 ? $output !== [] : null;
    }

    private function writeBuildInfo(array $information): void
    {
        $json = json_encode($information, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->paths->writeBuildInfoAtomically($json . PHP_EOL);
    }

    private function isWithinRoot(string $path): bool
    {
        $normalized = str_replace('\\', '/', $path);
        $root = rtrim(str_replace('\\', '/', $this->root), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $normalized = strtolower($normalized);
            $root = strtolower($root);
        }

        return str_starts_with($normalized, $root . '/');
    }

    private function verifier(): HostgatorMirrorVerifier
    {
        return new HostgatorMirrorVerifier(
            $this->root,
            $this->manifest,
            $this->manifestFile,
            $this->manifestFileFingerprint,
        );
    }

    private static function fingerprintFile(string $path): string
    {
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('Deployment manifest is missing or unsafe.');
        }
        $fingerprint = hash_file('sha256', $path);
        if ($fingerprint === false) {
            throw new RuntimeException('Unable to fingerprint the deployment manifest.');
        }

        return $fingerprint;
    }
}
