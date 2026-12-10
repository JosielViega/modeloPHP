<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;

final class ChangedFiles
{
    public function __construct(
        private readonly string $root,
        private readonly string $gitBinary = 'git',
    ) {
    }

    /**
     * @return array{
     *   base: string,
     *   paths: list<string>,
     *   existing: list<string>,
     *   deleted: list<string>,
     *   renames: list<array{from: string, to: string}>,
     *   whitespaceErrors: list<string>
     * }
     */
    public function collect(?string $base = null): array
    {
        $this->assertRepository();
        $reference = $base ?? 'HEAD';
        $resolved = trim($this->git(['rev-parse', '--verify', '--end-of-options', $reference . '^{commit}'])['stdout']);
        if (preg_match('/^[a-f0-9]{40}$/', $resolved) !== 1) {
            throw new RuntimeException('Git returned an invalid base commit.');
        }

        $records = [];
        $deletedRecords = [];
        $renames = [];
        $whitespaceErrors = [];
        if ($base !== null) {
            $this->mergeNameStatus(
                $this->git(['diff', '--name-status', '-z', '--find-renames', $resolved . '..HEAD', '--'])['stdout'],
                $records,
                $deletedRecords,
                $renames,
            );
            $whitespaceErrors = array_merge(
                $whitespaceErrors,
                $this->gitCheck(['diff', '--check', $resolved . '..HEAD', '--']),
            );
        }

        $this->mergeNameStatus(
            $this->git(['diff', '--cached', '--name-status', '-z', '--find-renames', '--'])['stdout'],
            $records,
            $deletedRecords,
            $renames,
        );
        $this->mergeNameStatus(
            $this->git(['diff', '--name-status', '-z', '--find-renames', '--'])['stdout'],
            $records,
            $deletedRecords,
            $renames,
        );
        $whitespaceErrors = array_merge($whitespaceErrors, $this->gitCheck(['diff', '--cached', '--check', '--']));
        $whitespaceErrors = array_merge($whitespaceErrors, $this->gitCheck(['diff', '--check', '--']));

        $untracked = $this->parseNulList($this->git(['ls-files', '--others', '--exclude-standard', '-z'])['stdout']);
        foreach ($untracked as $path) {
            $records[$this->canonicalPath($path)] = true;
            array_push($whitespaceErrors, ...$this->untrackedWhitespaceErrors($path));
        }

        $paths = array_keys($records);
        sort($paths, SORT_STRING);
        $existing = [];
        foreach ($paths as $path) {
            if (is_file($this->root . '/' . $path)) {
                $existing[] = $path;
            } else {
                $deletedRecords[$path] = true;
            }
        }
        $deleted = array_keys($deletedRecords);
        sort($deleted, SORT_STRING);
        $renames = array_values(array_unique($renames, SORT_REGULAR));
        usort($renames, static fn (array $left, array $right): int => [$left['from'], $left['to']] <=> [$right['from'], $right['to']]);
        $whitespaceErrors = array_values(array_unique(array_filter($whitespaceErrors)));
        sort($whitespaceErrors, SORT_STRING);

        return [
            'base' => $resolved,
            'paths' => $paths,
            'existing' => $existing,
            'deleted' => $deleted,
            'renames' => $renames,
            'whitespaceErrors' => $whitespaceErrors,
        ];
    }

    private function assertRepository(): void
    {
        if (!is_dir($this->root)) {
            throw new RuntimeException('Changed files root does not exist.');
        }
        $top = trim($this->git(['rev-parse', '--show-toplevel'])['stdout']);
        $canonicalRoot = realpath($this->root);
        $canonicalTop = realpath($top);
        if ($canonicalRoot === false || $canonicalTop === false || !$this->samePath($canonicalRoot, $canonicalTop)) {
            throw new RuntimeException('Changed files check must run at the Git repository root.');
        }
    }

    /** @param array<string, true> $records @param array<string, true> $deleted @param list<array{from: string, to: string}> $renames */
    private function mergeNameStatus(string $output, array &$records, array &$deleted, array &$renames): void
    {
        $tokens = $this->parseNulList($output);
        for ($index = 0; $index < count($tokens);) {
            $status = $tokens[$index++] ?? '';
            if ($status === '') {
                throw new RuntimeException('Git returned an invalid name-status record.');
            }
            $kind = $status[0];
            if ($kind === 'R' || $kind === 'C') {
                $from = $this->canonicalPath($tokens[$index++] ?? '');
                $to = $this->canonicalPath($tokens[$index++] ?? '');
                $records[$from] = true;
                $records[$to] = true;
                $deleted[$from] = true;
                $renames[] = ['from' => $from, 'to' => $to];
                continue;
            }
            $path = $this->canonicalPath($tokens[$index++] ?? '');
            $records[$path] = true;
            if ($kind === 'D') {
                $deleted[$path] = true;
            }
        }
    }

    /** @return list<string> */
    private function parseNulList(string $output): array
    {
        if ($output === '') {
            return [];
        }
        if (!str_ends_with($output, "\0")) {
            throw new RuntimeException('Git returned an unterminated path list.');
        }
        $tokens = explode("\0", $output);
        array_pop($tokens);

        return $tokens;
    }

    /** @return list<string> */
    private function gitCheck(array $arguments): array
    {
        $result = $this->git($arguments, [0, 1, 2]);
        if ($result['exitCode'] === 0) {
            $lines = preg_split('/\R/', trim($result['stdout'])) ?: [];

            return array_values(array_filter(array_map('trim', $lines)));
        }
        $lines = preg_split('/\R/', trim($result['stdout'] . PHP_EOL . $result['stderr'])) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines)));
        if ($lines === []) {
            throw new RuntimeException('Git could not validate diff whitespace.');
        }

        return $lines;
    }

    /** @return list<string> */
    private function untrackedWhitespaceErrors(string $relative): array
    {
        $path = $this->root . '/' . $this->canonicalPath($relative);
        if (!is_file($path)) {
            return [];
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to inspect untracked file whitespace: ' . $relative);
        }
        $errors = [];
        $line = 0;
        try {
            while (($contents = fgets($handle)) !== false) {
                ++$line;
                $contents = rtrim($contents, "\r\n");
                if (preg_match('/[ \t]+$/', $contents) === 1) {
                    $errors[] = $relative . ':' . $line . ': trailing whitespace.';
                }
            }
        } finally {
            fclose($handle);
        }

        return $errors;
    }

    private function canonicalPath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/')) {
            throw new RuntimeException('Git returned an unsafe path.');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Git returned a non-canonical path.');
            }
        }

        return $path;
    }

    /** @return array{stdout: string, stderr: string, exitCode: int} */
    private function git(array $arguments, array $allowedExitCodes = [0]): array
    {
        $command = array_merge([$this->gitBinary, '-C', $this->root], $arguments);
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes, $this->root, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start Git.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if (!in_array($exitCode, $allowedExitCodes, true)) {
            $message = trim((string) $stderr);
            throw new RuntimeException('Git command failed' . ($message !== '' ? ': ' . $message : '.'));
        }

        return ['stdout' => (string) $stdout, 'stderr' => (string) $stderr, 'exitCode' => $exitCode];
    }

    private function samePath(string $left, string $right): bool
    {
        $left = str_replace('\\', '/', $left);
        $right = str_replace('\\', '/', $right);
        if (DIRECTORY_SEPARATOR === '\\') {
            $left = strtolower($left);
            $right = strtolower($right);
        }

        return rtrim($left, '/') === rtrim($right, '/');
    }
}
