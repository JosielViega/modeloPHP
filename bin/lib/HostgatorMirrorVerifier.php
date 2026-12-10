<?php

declare(strict_types=1);

namespace TemplateTools;

require_once __DIR__ . '/DeployCoverageGuard.php';
require_once __DIR__ . '/HostgatorPackagePaths.php';

use RuntimeException;

final class HostgatorMirrorVerifier
{
    public const SCHEMA_VERSION = 1;

    private readonly HostgatorPackagePaths $paths;
    private readonly ?string $manifestFile;
    private readonly ?string $manifestFileFingerprint;

    public function __construct(
        string $root,
        private readonly array $manifest,
        ?string $manifestFile = null,
        ?string $manifestFileFingerprint = null,
    ) {
        $this->paths = new HostgatorPackagePaths($root);
        $defaultManifest = $this->paths->root() . '/deploy/hostgator/config/deploy.php';
        if ($manifestFile === null && (file_exists($defaultManifest) || is_link($defaultManifest))) {
            $manifestFile = $this->paths->manifestFile();
        }
        $this->manifestFile = $manifestFile;
        $this->manifestFileFingerprint = $manifestFileFingerprint
            ?? ($manifestFile !== null ? $this->fingerprintManifestFile($manifestFile) : null);
    }

    public static function fromManifestFile(string $root): self
    {
        $paths = new HostgatorPackagePaths($root);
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

        return new self($root, $manifest, $manifestFile, $fingerprint);
    }

    /** @return array{applicationFiles: int, vendorFiles: int, missing: list<string>, modified: list<string>, unexpected: list<string>, violations: list<string>} */
    public function verify(): array
    {
        $path = $this->paths->buildInfo();
        if (!is_file($path)) {
            throw new RuntimeException('Deployment metadata is missing.');
        }
        try {
            $metadata = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Deployment metadata is invalid JSON.', 0, $exception);
        }
        if (!is_array($metadata)) {
            throw new RuntimeException('Deployment metadata must be a JSON object.');
        }

        return $this->compare($metadata);
    }

    public function assertCandidate(array $metadata): void
    {
        $result = $this->compare($metadata);
        if (!self::passed($result)) {
            throw new RuntimeException(rtrim(self::format($result)));
        }
    }

    /** @return list<array{path: string, origin: string, size: int, sha256: string}> */
    public function sourceInventory(array $productionPaths): array
    {
        $inventory = [];
        foreach ($productionPaths as $relative) {
            $relative = $this->normalizeRelative((string) $relative);
            $path = $this->paths->root() . '/' . $relative;
            if (is_link($path) || !is_file($path)) {
                throw new RuntimeException('Production source file is unavailable or unsafe: ' . $relative);
            }
            $inventory[] = $this->fileRecord($path, $relative, 'application');
        }
        usort($inventory, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        return $inventory;
    }

    /** @return list<array{path: string, origin: string, size: int, sha256: string}> */
    public function mirrorInventory(): array
    {
        $this->paths->assertPackageSafe();
        $mirror = $this->paths->mirror();
        if (!is_dir($mirror)) {
            throw new RuntimeException('Deployment mirror is missing.');
        }
        $inventory = [];
        $this->inventoryDirectory($mirror, '', $inventory);
        usort($inventory, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        return $inventory;
    }

    public function manifestHash(): string
    {
        $normalized = $this->canonicalize($this->manifest);
        $json = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash('sha256', $json);
    }

    public function assertManifestFileStable(): void
    {
        if ($this->manifestFile === null) {
            return;
        }
        $safePath = $this->paths->manifestFile();
        if (!$this->sameFilesystemPath($safePath, $this->manifestFile)) {
            throw new RuntimeException('Deployment manifest path changed during the build.');
        }
        $fingerprint = $this->fingerprintManifestFile($safePath);
        if ($this->manifestFileFingerprint === null || !hash_equals($this->manifestFileFingerprint, $fingerprint)) {
            throw new RuntimeException('Deployment manifest file changed during the build.');
        }

        try {
            $loaded = require $safePath;
        } catch (\Throwable $exception) {
            throw new RuntimeException('Deployment manifest became invalid during the build.', 0, $exception);
        }
        if (!is_array($loaded) || !hash_equals($this->manifestHash(), $this->semanticManifestHash($loaded))) {
            throw new RuntimeException('Deployment manifest snapshot does not match the loaded configuration.');
        }
    }

    public static function passed(array $result): bool
    {
        return $result['missing'] === []
            && $result['modified'] === []
            && $result['unexpected'] === []
            && $result['violations'] === [];
    }

    public static function format(array $result): string
    {
        if (self::passed($result)) {
            return implode(PHP_EOL, [
                'Deploy verification: PASS',
                '',
                'Application files: ' . $result['applicationFiles'],
                'Vendor files: ' . $result['vendorFiles'],
                'Missing: 0',
                'Modified: 0',
                'Unexpected: 0',
            ]) . PHP_EOL;
        }

        $lines = ['DEPLOY VERIFICATION FAILED'];
        foreach (['missing' => 'Missing', 'modified' => 'Modified', 'unexpected' => 'Unexpected', 'violations' => 'Violations'] as $key => $label) {
            if ($result[$key] === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = $label . ':';
            foreach ($result[$key] as $item) {
                $lines[] = '- ' . $item;
            }
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function compare(array $metadata): array
    {
        $this->assertManifestFileStable();
        $this->assertMetadata($metadata);
        $this->paths->assertPackageSafe();

        $audit = (new DeployCoverageGuard($this->paths->root(), $this->manifest))->audit();
        if (!DeployCoverageGuard::passed($audit)) {
            throw new RuntimeException(rtrim(DeployCoverageGuard::format($audit)));
        }

        $source = $this->index($this->sourceInventory($audit['productionPaths']));
        $mirror = $this->index($this->mirrorInventory());
        $recorded = $this->index($metadata['files']);
        $missing = [];
        $modified = [];
        $unexpected = [];
        $violations = [];

        if (!hash_equals((string) $metadata['deployment_manifest_sha256'], $this->manifestHash())) {
            $modified[] = 'deploy/hostgator/config/deploy.php';
        }

        foreach ($recorded as $path => $record) {
            if (!isset($mirror[$path])) {
                $missing[] = $path;
                continue;
            }
            if (!$this->sameFile($record, $mirror[$path]) || $record['origin'] !== $mirror[$path]['origin']) {
                $modified[] = $path;
            }
        }
        foreach ($mirror as $path => $record) {
            if (!isset($recorded[$path])) {
                $unexpected[] = $path;
            }
            $security = $this->securityIssue($path);
            if ($security !== null) {
                $violations[] = $security;
            }
        }

        foreach ($source as $path => $record) {
            if (!isset($recorded[$path]) || ($recorded[$path]['origin'] ?? null) !== 'application') {
                $missing[] = $path;
                continue;
            }
            if (!$this->sameFile($record, $recorded[$path])) {
                $modified[] = $path;
            }
        }
        foreach ($recorded as $path => $record) {
            if ($record['origin'] === 'application' && !isset($source[$path])) {
                $unexpected[] = $path;
            }
        }

        foreach ($this->manifest['required_production'] as $required) {
            $required = rtrim(str_replace('\\', '/', (string) $required), '/');
            $found = isset($mirror[$required]);
            if (!$found) {
                foreach (array_keys($mirror) as $path) {
                    if (str_starts_with($path, $required . '/')) {
                        $found = true;
                        break;
                    }
                }
            }
            if (!$found) {
                $missing[] = $required;
            }
        }

        foreach (['vendor/autoload.php', 'vendor/composer/installed.json'] as $required) {
            if (!isset($mirror[$required])) {
                $missing[] = $required;
            }
        }

        $missing = $this->uniqueSorted($missing);
        $modified = $this->uniqueSorted($modified);
        $unexpected = $this->uniqueSorted($unexpected);
        $violations = $this->uniqueSorted($violations);

        $result = [
            'applicationFiles' => count(array_filter($recorded, static fn (array $file): bool => $file['origin'] === 'application')),
            'vendorFiles' => count(array_filter($recorded, static fn (array $file): bool => $file['origin'] === 'vendor')),
            'missing' => $missing,
            'modified' => $modified,
            'unexpected' => $unexpected,
            'violations' => $violations,
        ];
        $this->assertManifestFileStable();

        return $result;
    }

    private function assertMetadata(array $metadata): void
    {
        if (($metadata['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            throw new RuntimeException('Unsupported deployment metadata schema version.');
        }
        if (($metadata['status'] ?? null) !== 'ready') {
            throw new RuntimeException('Deployment metadata does not describe a ready package.');
        }
        if (!isset($metadata['deployment_manifest_sha256']) || !is_string($metadata['deployment_manifest_sha256'])) {
            throw new RuntimeException('Deployment metadata has no manifest hash.');
        }
        if (!isset($metadata['files']) || !is_array($metadata['files'])) {
            throw new RuntimeException('Deployment metadata has no file inventory.');
        }
        foreach ($metadata['files'] as $record) {
            if (!is_array($record)
                || !isset($record['path'], $record['origin'], $record['size'], $record['sha256'])
                || !is_string($record['path'])
                || !in_array($record['origin'], ['application', 'vendor'], true)
                || !is_int($record['size'])
                || !is_string($record['sha256'])
                || preg_match('/^[a-f0-9]{64}$/', $record['sha256']) !== 1
            ) {
                throw new RuntimeException('Deployment metadata contains an invalid file record.');
            }
            $this->normalizeRelative($record['path']);
        }
        $application = count(array_filter($metadata['files'], static fn (array $file): bool => ($file['origin'] ?? null) === 'application'));
        $vendor = count(array_filter($metadata['files'], static fn (array $file): bool => ($file['origin'] ?? null) === 'vendor'));
        if (($metadata['file_count'] ?? null) !== count($metadata['files'])
            || ($metadata['application_file_count'] ?? null) !== $application
            || ($metadata['vendor_file_count'] ?? null) !== $vendor
        ) {
            throw new RuntimeException('Deployment metadata file counts are inconsistent.');
        }
    }

    private function inventoryDirectory(string $directory, string $prefix, array &$inventory): void
    {
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $this->assertCanonicalFilesystemName($name);
            $path = $directory . '/' . $name;
            $relative = ltrim($prefix . '/' . $name, '/');
            if (is_link($path)) {
                throw new RuntimeException('Symbolic link detected in mirror: ' . $relative);
            }
            if (is_dir($path)) {
                $this->inventoryDirectory($path, $relative, $inventory);
            } elseif (is_file($path)) {
                $origin = str_starts_with($relative, 'vendor/') ? 'vendor' : 'application';
                $inventory[] = $this->fileRecord($path, $relative, $origin);
            } else {
                throw new RuntimeException('Special file detected in mirror: ' . $relative);
            }
        }
    }

    private function fileRecord(string $path, string $relative, string $origin): array
    {
        $relative = $this->normalizeRelative($relative);
        $size = filesize($path);
        $hash = hash_file('sha256', $path);
        if ($size === false || $hash === false) {
            throw new RuntimeException('Unable to inventory deployment file: ' . $relative);
        }

        return ['path' => $relative, 'origin' => $origin, 'size' => $size, 'sha256' => $hash];
    }

    private function index(array $records): array
    {
        $indexed = [];
        foreach ($records as $record) {
            $path = $this->normalizeRelative((string) $record['path']);
            if (isset($indexed[$path])) {
                throw new RuntimeException('Duplicate deployment inventory path: ' . $path);
            }
            $indexed[$path] = $record;
        }
        ksort($indexed, SORT_STRING);

        return $indexed;
    }

    private function sameFile(array $left, array $right): bool
    {
        return $left['size'] === $right['size'] && hash_equals((string) $left['sha256'], (string) $right['sha256']);
    }

    private function normalizeRelative(string $path): string
    {
        if ($path === ''
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || str_ends_with($path, '/')
            || str_contains($path, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
        ) {
            throw new RuntimeException('Unsafe inventory path.');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Inventory path traversal is not allowed.');
            }
        }

        return $path;
    }

    private function assertCanonicalFilesystemName(string $name): void
    {
        if ($name === ''
            || str_contains($name, '/')
            || str_contains($name, '\\')
            || str_contains($name, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $name) === 1
        ) {
            throw new RuntimeException('Ambiguous filesystem name in deployment inventory.');
        }
    }

    private function fingerprintManifestFile(string $path): string
    {
        return self::fingerprintFile($path);
    }

    private static function fingerprintFile(string $path): string
    {
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('Deployment manifest disappeared or became unsafe.');
        }
        $fingerprint = hash_file('sha256', $path);
        if ($fingerprint === false) {
            throw new RuntimeException('Unable to fingerprint the deployment manifest.');
        }

        return $fingerprint;
    }

    private function semanticManifestHash(array $manifest): string
    {
        $normalized = $this->canonicalize($manifest);
        $json = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash('sha256', $json);
    }

    private function sameFilesystemPath(string $left, string $right): bool
    {
        $left = str_replace('\\', '/', $left);
        $right = str_replace('\\', '/', $right);
        if (DIRECTORY_SEPARATOR === '\\') {
            $left = strtolower($left);
            $right = strtolower($right);
        }

        return $left === $right;
    }

    private function securityIssue(string $path): ?string
    {
        $segments = explode('/', strtolower($path));
        $basename = (string) end($segments);
        $extension = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
        if (str_starts_with($basename, '.env') || in_array($basename, array_map('strtolower', $this->manifest['protected_names']), true)) {
            return 'Protected server file detected: ' . $path;
        }
        if ($extension !== '' && in_array($extension, $this->manifest['protected_extensions'], true)) {
            return 'Protected file extension detected: ' . $path;
        }
        foreach ($segments as $segment) {
            if (in_array($segment, $this->manifest['protected_directories'], true)) {
                return 'Protected directory detected: ' . $path;
            }
        }
        foreach ($this->manifest['sensitive_name_patterns'] as $pattern) {
            if (preg_match($pattern, $basename) === 1) {
                return 'Sensitive-looking filename detected: ' . $path;
            }
        }

        return null;
    }

    private function canonicalize(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        return $value;
    }

    private function uniqueSorted(array $items): array
    {
        $items = array_values(array_unique($items));
        sort($items, SORT_STRING);

        return $items;
    }
}
