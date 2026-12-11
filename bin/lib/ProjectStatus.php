<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;
use Throwable;

require_once __DIR__ . '/DeployCoverageGuard.php';
require_once __DIR__ . '/DocumentationGuard.php';
require_once __DIR__ . '/HostgatorPackagePaths.php';
require_once __DIR__ . '/Subprocess.php';

final class ProjectStatus
{
    public function __construct(
        private readonly string $root,
        private readonly DocumentationGuard $documentation,
        private readonly string $gitBinary = 'git',
        private readonly string $composerBinary = 'composer',
        private readonly ?array $manifest = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function collect(bool $audit = false): array
    {
        $git = $this->gitStatus();
        $identity = $this->identity();
        $documentation = $this->documentation->check();
        $deploy = null;
        if ($audit) {
            $manifest = $this->manifest ?? $this->loadManifest();
            $deploy = (new DeployCoverageGuard($this->root, $manifest))->audit();
        }

        $passed = $documentation['passed']
            && (!$audit || ($deploy !== null && DeployCoverageGuard::passed($deploy)));

        return [
            'identity' => $identity,
            'git' => $git,
            'environment' => [
                'php' => PHP_VERSION,
                'composer' => $this->composerVersion(),
            ],
            'documentation' => $documentation,
            'deploy' => $deploy,
            'auditRequested' => $audit,
            'passed' => $passed,
        ];
    }

    public static function format(array $result): string
    {
        $state = $result['documentation']['passed'] ? $result['documentation']['state'] : [];
        $git = $result['git'];
        $documentedBranch = $state['work_branch'] ?? 'N/A';
        $branchNote = '';
        if ($documentedBranch !== 'N/A') {
            $branchNote = $git['detached'] || $documentedBranch !== $git['branch']
                ? ' (differs from current Git state)'
                : ' (matches current branch)';
        }

        $lines = [
            'Project status',
            '',
            'Identification',
            'Project: ' . $result['identity'],
            'PHP: ' . $result['environment']['php'],
            'Composer: ' . $result['environment']['composer'],
            '',
            'Git',
            'Branch: ' . ($git['detached'] ? 'DETACHED' : $git['branch']),
            'HEAD: ' . $git['head'],
            'Working tree: ' . ($git['changes'] === 0 ? 'CLEAN' : 'DIRTY (' . $git['changes'] . ' changes)'),
            'Documented work branch: ' . $documentedBranch . $branchNote,
            '',
            'Documentation',
            'Required documents: ' . ($result['documentation']['passed'] ? 'PASS' : 'FAILED')
                . ' (' . $result['documentation']['requiredDocuments'] . ' checked)',
            'Current stage: ' . ($state['current_stage'] ?? 'Unavailable'),
            'Documented status: ' . ($state['status'] ?? 'Unavailable'),
            'Last reviewed implementation SHA: ' . ($state['last_reviewed_implementation_sha'] ?? 'N/A'),
            'Manual validation: ' . ($state['manual_validation'] ?? 'Unavailable'),
            '',
            'Deploy',
        ];

        if (!$result['auditRequested']) {
            $lines[] = 'Audit: NOT RUN (use composer project:status -- --audit)';
        } else {
            $deploy = $result['deploy'];
            $lines[] = 'Audit: ' . (DeployCoverageGuard::passed($deploy) ? 'PASS' : 'FAILED');
            $lines[] = 'Production files: ' . $deploy['productionFiles'];
            $lines[] = 'Unclassified: ' . count($deploy['unclassified']);
            $lines[] = 'Conflicts: ' . count($deploy['conflicts']);
            $lines[] = 'Violations: ' . count($deploy['violations']);
        }

        $lines[] = '';
        $lines[] = 'Read-only summary; this command does not grant technical approval.';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function identity(): string
    {
        $path = $this->safeProjectFile('composer.json');
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Unable to read composer.json for project identity.');
        }
        $composer = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($composer) || !isset($composer['name']) || !is_string($composer['name']) || trim($composer['name']) === '') {
            throw new RuntimeException('composer.json does not define a valid project name.');
        }

        return $composer['name'];
    }

    /** @return array{branch: string, head: string, detached: bool, changes: int} */
    private function gitStatus(): array
    {
        $inside = $this->git(['rev-parse', '--is-inside-work-tree']);
        if (trim($inside['stdout']) !== 'true') {
            throw new RuntimeException('Project status requires a Git working tree.');
        }
        $top = trim($this->git(['rev-parse', '--show-toplevel'])['stdout']);
        $root = realpath($this->root);
        $canonicalTop = realpath($top);
        if ($root === false || $canonicalTop === false || !$this->samePath($root, $canonicalTop)) {
            throw new RuntimeException('Project status must run at the exact Git repository root.');
        }
        $head = trim($this->git(['rev-parse', '--verify', 'HEAD'])['stdout']);
        if (preg_match('/^[a-f0-9]{40}$/', $head) !== 1) {
            throw new RuntimeException('Git returned an invalid HEAD.');
        }

        $branch = $this->git(['symbolic-ref', '--quiet', '--short', 'HEAD'], [0, 1]);
        $detached = $branch['exitCode'] === 1;
        $branchName = $detached ? 'DETACHED' : trim($branch['stdout']);
        if (!$detached && $branchName === '') {
            throw new RuntimeException('Git returned an empty branch name.');
        }

        $status = $this->git(['status', '--porcelain=v1', '-z', '--untracked-files=normal']);
        $changes = 0;
        $records = $status['stdout'] === '' ? [] : explode("\0", $status['stdout']);
        for ($index = 0; $index < count($records); ++$index) {
            $record = $records[$index];
            if ($record === '') {
                continue;
            }
            ++$changes;
            $statusCode = substr($record, 0, 2);
            if (str_contains($statusCode, 'R') || str_contains($statusCode, 'C')) {
                ++$index;
            }
        }

        return ['branch' => $branchName, 'head' => $head, 'detached' => $detached, 'changes' => $changes];
    }

    /** @return array{stdout: string, stderr: string, exitCode: int} */
    private function git(array $arguments, array $allowedExitCodes = [0]): array
    {
        try {
            $result = Subprocess::run(array_merge([$this->gitBinary, '--no-optional-locks', '-C', $this->root], $arguments), $this->root);
        } catch (Throwable $exception) {
            throw new RuntimeException('Git is unavailable: ' . $exception->getMessage(), 0, $exception);
        }
        if (!in_array($result['exitCode'], $allowedExitCodes, true)) {
            $diagnostic = preg_replace('/\s+/', ' ', trim($result['stderr'])) ?? '';
            throw new RuntimeException('Git command failed' . ($diagnostic !== '' ? ': ' . substr($diagnostic, 0, 200) : '.'));
        }

        return $result;
    }

    private function safeProjectFile(string $relative): string
    {
        $root = realpath($this->root);
        if ($root === false || !is_dir($root) || is_link($this->root)) {
            throw new RuntimeException('Project root is not a safe directory.');
        }
        $path = $root . DIRECTORY_SEPARATOR . $relative;
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException($relative . ' is missing or unsafe.');
        }
        $canonical = realpath($path);
        if ($canonical === false || !$this->samePath($canonical, $path) || !$this->withinRoot($canonical, $root)) {
            throw new RuntimeException($relative . ' confinement could not be proven.');
        }

        return $path;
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

    private function samePath(string $left, string $right): bool
    {
        $left = rtrim(str_replace('\\', '/', $left), '/');
        $right = rtrim(str_replace('\\', '/', $right), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $left = strtolower($left);
            $right = strtolower($right);
        }

        return $left === $right;
    }

    private function composerVersion(): string
    {
        $command = $this->composerCommand();
        if ($command === null) {
            return 'Unavailable';
        }
        try {
            $result = Subprocess::run(array_merge($command, ['--version', '--no-ansi']), $this->root);
            if ($result['exitCode'] === 0 && preg_match('/Composer version\s+([^\s]+)/i', $result['stdout'] . $result['stderr'], $match) === 1) {
                return $match[1];
            }
        } catch (Throwable) {
        }

        return 'Unavailable';
    }

    /** @return list<string>|null */
    private function composerCommand(): ?array
    {
        $candidates = [];
        if (str_contains($this->composerBinary, '/') || str_contains($this->composerBinary, '\\')) {
            $candidates[] = $this->composerBinary;
        } elseif ($this->composerBinary === PHP_BINARY) {
            $candidates[] = PHP_BINARY;
        } else {
            $path = getenv('PATH');
            foreach (explode(PATH_SEPARATOR, is_string($path) ? $path : '') as $directory) {
                if ($directory === '') {
                    continue;
                }
                $base = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $this->composerBinary;
                array_push($candidates, $base . '.phar', $base . '.bat', $base . '.exe', $base);
            }
        }

        foreach ($candidates as $candidate) {
            if (!is_file($candidate)) {
                continue;
            }
            $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
            if ($extension === 'phar') {
                return [PHP_BINARY, $candidate];
            }
            if ($extension === 'bat') {
                $phar = dirname($candidate) . DIRECTORY_SEPARATOR . pathinfo($candidate, PATHINFO_FILENAME) . '.phar';
                if (is_file($phar)) {
                    return [PHP_BINARY, $phar];
                }
                continue;
            }

            return [$candidate];
        }

        return null;
    }

    private function loadManifest(): array
    {
        $manifestPath = (new HostgatorPackagePaths($this->root))->manifestFile();
        $manifest = require $manifestPath;
        if (!is_array($manifest)) {
            throw new RuntimeException('Deployment manifest must return an array.');
        }

        return $manifest;
    }
}
