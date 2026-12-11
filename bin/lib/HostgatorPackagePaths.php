<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;

final class HostgatorPackagePaths
{
    private readonly string $root;
    private readonly string $hostgator;

    public function __construct(string $root)
    {
        $canonical = realpath($root);
        if ($canonical === false || !is_dir($canonical) || is_link($root)) {
            throw new RuntimeException('The project root cannot be proven safe.');
        }

        $this->root = $this->normalize($canonical);
        $this->hostgator = $this->root . '/deploy/hostgator';
        $this->assertBaseSafe();
    }

    public function root(): string
    {
        return $this->root;
    }

    public function mirror(): string
    {
        $this->assertBaseSafe();
        $this->assertExistingDirectorySafe($this->hostgator . '/mirror', true);

        return $this->hostgator . '/mirror';
    }

    public function buildInfo(): string
    {
        $this->assertBaseSafe();
        $path = $this->hostgator . '/build-info.json';
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw new RuntimeException('Unsafe build-info.json path detected.');
        }

        return $path;
    }

    public function manifestFile(): string
    {
        $this->assertBaseSafe();
        $config = $this->hostgator . '/config';
        $this->assertExistingDirectorySafe($config);
        $path = $config . '/deploy.php';
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('Deployment manifest path is missing or unsafe.');
        }
        $canonical = realpath($path);
        if ($canonical === false || !$this->samePath($canonical, $path) || !$this->isWithin($canonical, $this->root)) {
            throw new RuntimeException('Deployment manifest confinement could not be proven.');
        }

        return $path;
    }

    public function assertPackageSafe(): void
    {
        $mirror = $this->mirror();
        $this->buildInfo();
        if (!is_dir($mirror)) {
            return;
        }

        $this->walk($mirror, static function (string $path): void {
            if (is_link($path)) {
                throw new RuntimeException('Symbolic links are not allowed in the deployment package.');
            }
        });
    }

    public function createMirrorDirectory(string $relative = ''): string
    {
        $mirror = $this->mirror();
        if (!is_dir($mirror)) {
            $this->createAndValidateDirectory($mirror);
        }

        $current = $mirror;
        foreach ($this->segments($relative) as $segment) {
            $current .= '/' . $segment;
            if (!is_dir($current)) {
                $this->createAndValidateDirectory($current);
            } else {
                $this->assertExistingDirectorySafe($current);
            }
        }

        return $current;
    }

    public function mirrorFile(string $relative): string
    {
        $segments = $this->segments($relative);
        if ($segments === []) {
            throw new RuntimeException('A mirror file path is required.');
        }
        $file = array_pop($segments);
        $directory = $this->createMirrorDirectory(implode('/', $segments));
        $path = $directory . '/' . $file;
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw new RuntimeException('Unsafe mirror file path detected: ' . $relative);
        }

        return $path;
    }

    public function sourceFile(string $relative): string
    {
        $segments = $this->segments($relative);
        if ($segments === []) {
            throw new RuntimeException('A production source file path is required.');
        }

        $current = $this->root;
        $last = count($segments) - 1;
        foreach ($segments as $index => $segment) {
            $current .= '/' . $segment;
            if (is_link($current) || !file_exists($current)) {
                throw new RuntimeException('Production source path is missing or redirected: ' . $relative);
            }
            $canonical = realpath($current);
            if ($canonical === false || !$this->samePath($canonical, $current) || !$this->isWithin($canonical, $this->root)) {
                throw new RuntimeException('Production source confinement could not be proven: ' . $relative);
            }
            if ($index < $last && !is_dir($current)) {
                throw new RuntimeException('Production source ancestor is not a directory: ' . $relative);
            }
        }
        if (!is_file($current)) {
            throw new RuntimeException('Production source is not a regular file: ' . $relative);
        }

        return $current;
    }

    public function invalidate(): void
    {
        // Prove metadata independently so readiness can be removed even when
        // the mirror root itself has become unsafe.
        $buildInfo = $this->buildInfo();

        if (is_file($buildInfo) && !unlink($buildInfo)) {
            throw new RuntimeException('Unable to invalidate build-info.json.');
        }

        $mirror = $this->mirror();
        if (is_dir($mirror)) {
            $this->assertPackageSafe();
            $this->removeDirectory($mirror);
        }
    }

    public function writeBuildInfoAtomically(string $contents): void
    {
        $path = $this->buildInfo();
        $temporary = $this->hostgator . '/.build-info-' . bin2hex(random_bytes(8)) . '.tmp';
        if (file_put_contents($temporary, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write temporary build metadata.');
        }

        try {
            if (is_link($temporary) || realpath(dirname($temporary)) !== str_replace('/', DIRECTORY_SEPARATOR, $this->hostgator)) {
                throw new RuntimeException('Temporary build metadata path is unsafe.');
            }
            if (!rename($temporary, $path)) {
                throw new RuntimeException('Unable to publish build-info.json.');
            }
        } finally {
            if (is_file($temporary) || is_link($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function assertBaseSafe(): void
    {
        $this->assertExistingDirectorySafe($this->root . '/deploy');
        $this->assertExistingDirectorySafe($this->hostgator);
    }

    private function assertExistingDirectorySafe(string $path, bool $allowMissing = false): void
    {
        if (!file_exists($path)) {
            if ($allowMissing) {
                return;
            }
            throw new RuntimeException('Required deployment directory is missing: ' . basename($path));
        }
        if (is_link($path) || !is_dir($path)) {
            throw new RuntimeException('Unsafe deployment directory detected: ' . basename($path));
        }
        $canonical = realpath($path);
        if ($canonical === false || !$this->samePath($canonical, $path) || !$this->isWithin($canonical, $this->root)) {
            throw new RuntimeException('Deployment directory confinement could not be proven: ' . basename($path));
        }
    }

    private function createAndValidateDirectory(string $path): void
    {
        if (!mkdir($path, 0775) && !is_dir($path)) {
            throw new RuntimeException('Unable to create deployment directory: ' . basename($path));
        }
        $this->assertExistingDirectorySafe($path);
    }

    /** @return list<string> */
    private function segments(string $relative): array
    {
        if ($relative === '') {
            return [];
        }
        if (str_contains($relative, "\0")
            || str_contains($relative, '\\')
            || str_starts_with($relative, '/')
            || str_ends_with($relative, '/')
            || str_contains($relative, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $relative) === 1
        ) {
            throw new RuntimeException('Unsafe deployment path.');
        }
        $segments = explode('/', $relative);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Deployment path traversal is not allowed.');
            }
        }

        return $segments;
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $directory . '/' . $name;
            if (is_link($path)) {
                throw new RuntimeException('Refusing to follow a symbolic link during package cleanup.');
            }
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } elseif (is_file($path)) {
                if (!unlink($path)) {
                    throw new RuntimeException('Unable to remove generated package file: ' . $name);
                }
            } else {
                throw new RuntimeException('Special files are not allowed in the deployment package.');
            }
        }
        if (!rmdir($directory)) {
            throw new RuntimeException('Unable to remove generated package directory.');
        }
    }

    private function walk(string $directory, callable $visitor): void
    {
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $directory . '/' . $name;
            $visitor($path);
            if (is_dir($path) && !is_link($path)) {
                $this->assertExistingDirectorySafe($path);
                $this->walk($path, $visitor);
            } elseif (!is_file($path) && !is_link($path)) {
                throw new RuntimeException('Special files are not allowed in the deployment package.');
            }
        }
    }

    private function isWithin(string $path, string $parent): bool
    {
        $path = $this->comparisonPath($path);
        $parent = rtrim($this->comparisonPath($parent), '/');

        return $path === $parent || str_starts_with($path, $parent . '/');
    }

    private function samePath(string $left, string $right): bool
    {
        return $this->comparisonPath($left) === $this->comparisonPath($right);
    }

    private function comparisonPath(string $path): string
    {
        $path = $this->normalize($path);

        return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
    }

    private function normalize(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
