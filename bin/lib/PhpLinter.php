<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;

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
            $absolute = $this->root . '/' . $relative;
            if (!is_file($absolute) || is_link($absolute)) {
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
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/')) {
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
        $process = proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->root,
            null,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start the PHP linter.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['stdout' => (string) $stdout, 'stderr' => (string) $stderr, 'exitCode' => proc_close($process)];
    }
}
