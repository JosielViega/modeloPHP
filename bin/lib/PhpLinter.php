<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;

require_once __DIR__ . '/Subprocess.php';

final class PhpLinter
{
    public function __construct(private readonly string $root)
    {
    }

    /** @return array{count: int, errors: list<string>, paths: list<string>} */
    public function lint(array $relativePaths): array
    {
        $paths = [];
        foreach ($relativePaths as $relative) {
            if (!is_string($relative)) {
                throw new RuntimeException('Lint paths must be strings.');
            }
            $relative = $this->canonicalPath($relative);
            if (strtolower(pathinfo($relative, PATHINFO_EXTENSION)) !== 'php') {
                continue;
            }
            $absolute = $this->safeRegularFile($relative);
            if ($absolute === null) {
                continue;
            }
            $paths[$relative] = $absolute;
        }
        ksort($paths, SORT_STRING);

        $errors = [];
        foreach ($paths as $relative => $absolute) {
            $result = $this->run([PHP_BINARY, '-l', $absolute]);
            if ($result['exitCode'] !== 0) {
                $diagnostic = trim($result['stderr'] . PHP_EOL . $result['stdout']);
                $diagnostic = preg_replace('/\s+/', ' ', $diagnostic) ?? 'PHP syntax error.';
                $errors[] = $relative . ': ' . $diagnostic;
            }
        }

        return ['count' => count($paths), 'errors' => $errors, 'paths' => array_keys($paths)];
    }

    private function canonicalPath(string $path): string
    {
        if ($path === '' || preg_match('/[\x00-\x1F\x7F]/', $path) === 1 || str_contains($path, '\\') || str_contains($path, ':') || str_starts_with($path, '/')) {
            throw new RuntimeException('Unsafe lint path.');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Non-canonical lint path.');
            }
        }

        return $path;
    }

    /** @return array{stdout: string, stderr: string, exitCode: int} */
    private function run(array $command): array
    {
        return Subprocess::run($command, $this->root);
    }

    private function safeRegularFile(string $relative): ?string
    {
        $root = realpath($this->root);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Lint root does not exist.');
        }
        $current = $root;
        $segments = explode('/', $relative);
        foreach ($segments as $index => $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new RuntimeException('Lint path contains a symbolic link: ' . $relative);
            }
            if (!file_exists($current)) {
                return null;
            }
            $resolved = realpath($current);
            if ($resolved === false || !$this->withinRoot($resolved, $root)) {
                throw new RuntimeException('Lint path resolves outside the project root: ' . $relative);
            }
            if ($index < count($segments) - 1 && !is_dir($current)) {
                throw new RuntimeException('Lint path has an invalid ancestor: ' . $relative);
            }
        }
        if (!is_file($current)) {
            throw new RuntimeException('Lint path is not a regular file: ' . $relative);
        }

        return $current;
    }

    private function withinRoot(string $path, string $root): bool
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . '/');
    }
}
