<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;

require_once __DIR__ . '/Subprocess.php';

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
        return $this->collectInternal($base, true);
    }

    /** @return array{base: string, paths: list<string>, existing: list<string>, deleted: list<string>, renames: list<array{from: string, to: string}>, whitespaceErrors: list<string>} */
    public function collectPaths(?string $base = null): array
    {
        return $this->collectInternal($base, false);
    }

    /** @return array{base: string, paths: list<string>, existing: list<string>, deleted: list<string>, renames: list<array{from: string, to: string}>, whitespaceErrors: list<string>} */
    private function collectInternal(?string $base, bool $inspectWhitespace): array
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
            if ($inspectWhitespace) {
                $whitespaceErrors = array_merge(
                    $whitespaceErrors,
                    $this->gitCheck(['diff', '--check', $resolved . '..HEAD', '--']),
                );
            }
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
        if ($inspectWhitespace) {
            $whitespaceErrors = array_merge($whitespaceErrors, $this->gitCheck(['diff', '--cached', '--check', '--']));
            $whitespaceErrors = array_merge($whitespaceErrors, $this->gitCheck(['diff', '--check', '--']));
        }

        $untracked = $this->parseNulList($this->git(['ls-files', '--others', '--exclude-standard', '-z'])['stdout']);
        foreach ($untracked as $path) {
            $records[$this->canonicalPath($path)] = true;
            if ($inspectWhitespace) {
                array_push($whitespaceErrors, ...$this->untrackedWhitespaceErrors($path));
            }
        }

        $paths = array_keys($records);
        sort($paths, SORT_STRING);
        $existing = [];
        foreach ($paths as $path) {
            if ($this->safeRegularFile($path) !== null) {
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
        $errors = [];
        $unexpectedOutput = false;
        $skipContentLine = false;
        foreach (preg_split('/\R/', $result['stdout']) ?: [] as $line) {
            if ($skipContentLine) {
                $skipContentLine = false;
                continue;
            }
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(.+):([0-9]+): (.+)$/', trim($line), $matches) !== 1) {
                $unexpectedOutput = true;
                continue;
            }
            $category = $this->whitespaceCategory($matches[3]);
            if ($category === null) {
                $unexpectedOutput = true;
                continue;
            }
            $errors[] = $matches[1] . ':' . $matches[2] . ': ' . $category . '.';
            $skipContentLine = $category !== 'new blank line at EOF';
        }

        if ($result['exitCode'] === 0 && !$unexpectedOutput) {
            return $errors;
        }

        if ($errors !== [] && !$unexpectedOutput && !preg_match('/(^|\R)\s*(fatal|error):/i', $result['stderr'])) {
            return $errors;
        }

        $diagnostic = $this->compactDiagnostic($result['stderr']);
        throw new RuntimeException('Git could not validate diff whitespace' . ($diagnostic !== '' ? ': ' . $diagnostic : '.'));
    }

    /** @return list<string> */
    private function untrackedWhitespaceErrors(string $relative): array
    {
        $relative = $this->canonicalPath($relative);
        $path = $this->safeRegularFile($relative);
        if ($path === null) {
            return [];
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to inspect untracked file whitespace: ' . $relative);
        }
        $errors = [];
        $line = 0;
        try {
            $probe = fread($handle, 8000);
            if ($probe === false) {
                throw new RuntimeException('Unable to inspect untracked file whitespace: ' . $relative);
            }
            if (str_contains($probe, "\0")) {
                return [];
            }
            rewind($handle);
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
        if ($path === '' || preg_match('/[\x00-\x1F\x7F]/', $path) === 1 || str_contains($path, '\\') || str_contains($path, ':') || str_starts_with($path, '/')) {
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
        $command = array_merge([$this->gitBinary, '--no-optional-locks', '-C', $this->root], $arguments);
        $result = Subprocess::run($command, $this->root);
        if (!in_array($result['exitCode'], $allowedExitCodes, true)) {
            $message = $this->compactDiagnostic($result['stderr']);
            throw new RuntimeException('Git command failed' . ($message !== '' ? ': ' . $message : '.'));
        }

        return $result;
    }

    private function safeRegularFile(string $relative): ?string
    {
        $relative = $this->canonicalPath($relative);
        $root = realpath($this->root);
        if ($root === false) {
            throw new RuntimeException('Changed files root does not exist.');
        }
        $current = $root;
        $segments = explode('/', $relative);
        foreach ($segments as $index => $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new RuntimeException('Changed file path contains a symbolic link: ' . $relative);
            }
            if (!file_exists($current)) {
                return null;
            }
            $resolved = realpath($current);
            if ($resolved === false || !$this->withinRoot($resolved, $root)) {
                throw new RuntimeException('Changed file path resolves outside the repository: ' . $relative);
            }
            if ($index < count($segments) - 1 && !is_dir($current)) {
                throw new RuntimeException('Changed file path has an invalid ancestor: ' . $relative);
            }
        }
        if (!is_file($current)) {
            throw new RuntimeException('Changed file path is not a regular file: ' . $relative);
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

    private function whitespaceCategory(string $diagnostic): ?string
    {
        $diagnostic = strtolower(trim($diagnostic, " \t."));
        return match (true) {
            str_contains($diagnostic, 'trailing whitespace') => 'trailing whitespace',
            str_contains($diagnostic, 'space before tab') => 'space before tab in indent',
            str_contains($diagnostic, 'blank line at eof') => 'new blank line at EOF',
            default => null,
        };
    }

    private function compactDiagnostic(string $diagnostic): string
    {
        $diagnostic = preg_replace('/\s+/', ' ', trim($diagnostic)) ?? '';
        if (strlen($diagnostic) > 300) {
            $diagnostic = substr($diagnostic, 0, 297) . '...';
        }

        return $diagnostic;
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
