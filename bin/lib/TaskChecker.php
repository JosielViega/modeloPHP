<?php

declare(strict_types=1);

namespace TemplateTools;

use Closure;
use RuntimeException;
use Throwable;

require_once __DIR__ . '/ChangedFiles.php';
require_once __DIR__ . '/DeployCoverageGuard.php';
require_once __DIR__ . '/DocumentationGuard.php';
require_once __DIR__ . '/HostgatorMirrorVerifier.php';
require_once __DIR__ . '/HostgatorPackagePaths.php';
require_once __DIR__ . '/Subprocess.php';
require_once __DIR__ . '/TaskContract.php';

final class TaskChecker
{
    /** @param Closure(): array|null $documentationRunner @param Closure(): array|null $auditRunner @param Closure(): array|null $verifyRunner */
    public function __construct(
        private readonly string $root,
        private readonly TaskContract $contract,
        private readonly string $gitBinary = 'git',
        private readonly ?Closure $documentationRunner = null,
        private readonly ?Closure $auditRunner = null,
        private readonly ?Closure $verifyRunner = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function check(): array
    {
        $result = [
            'task' => $this->contract->taskId,
            'branch' => false,
            'actualBranch' => 'Unavailable',
            'baseCommit' => false,
            'changedFiles' => 0,
            'changesCollected' => false,
            'requiredProductionRequested' => $this->contract->requiredProductionFiles !== [],
            'requiredProductionChecked' => false,
            'outOfScope' => [],
            'missingRequiredChanges' => [],
            'missingRequiredFiles' => [],
            'missingProductionFiles' => [],
            'documentation' => 'NOT RUN',
            'deployAudit' => 'NOT RUN',
            'deployVerify' => 'NOT RUN',
            'errors' => [],
            'passed' => false,
        ];

        try {
            $this->assertRepositoryRoot();
            $branch = $this->git(['symbolic-ref', '--quiet', '--short', 'HEAD'], [0, 1]);
            $result['actualBranch'] = $branch['exitCode'] === 0 ? trim($branch['stdout']) : 'DETACHED';
            $result['branch'] = $branch['exitCode'] === 0 && $result['actualBranch'] === $this->contract->branch;

            $resolved = $this->git(['rev-parse', '--verify', '--end-of-options', $this->contract->baseCommit . '^{commit}'], [0, 128]);
            if ($resolved['exitCode'] === 0 && trim($resolved['stdout']) === $this->contract->baseCommit) {
                $ancestor = $this->git(['merge-base', '--is-ancestor', $this->contract->baseCommit, 'HEAD'], [0, 1]);
                $result['baseCommit'] = $ancestor['exitCode'] === 0;
            }
            if (!$result['branch'] || !$result['baseCommit']) {
                return $this->finish($result);
            }

            $changes = (new ChangedFiles($this->root, $this->gitBinary))->collectPaths($this->contract->baseCommit);
            $result['changesCollected'] = true;
            $result['changedFiles'] = count($changes['paths']);
            foreach ($changes['paths'] as $path) {
                if (!$this->contract->allows($path)) {
                    $result['outOfScope'][] = $path;
                }
            }
            foreach ($this->contract->requiredChanges as $path) {
                if (!in_array($path, $changes['paths'], true)) {
                    $result['missingRequiredChanges'][] = $path;
                }
            }
            foreach ($this->contract->requiredFiles as $path) {
                try {
                    if ($this->safeRegularFile($path) === null) {
                        $result['missingRequiredFiles'][] = $path;
                    }
                } catch (RuntimeException) {
                    $result['missingRequiredFiles'][] = $path;
                }
            }

            if ($this->contract->checks['documentation']) {
                try {
                    $documentation = $this->documentationRunner !== null
                        ? ($this->documentationRunner)()
                        : (new DocumentationGuard($this->root))->check();
                    $result['documentation'] = ($documentation['passed'] ?? false) ? 'PASS' : 'FAILED';
                } catch (Throwable $exception) {
                    $result['documentation'] = 'FAILED';
                    $result['errors'][] = 'Documentation check failed: ' . $this->compact($exception->getMessage());
                }
            }

            if ($this->contract->checks['deploy_audit']) {
                try {
                    $audit = $this->auditRunner !== null ? ($this->auditRunner)() : $this->deployAudit();
                    $auditPassed = DeployCoverageGuard::passed($audit);
                    $result['deployAudit'] = $auditPassed ? 'PASS' : 'FAILED';
                    if ($auditPassed) {
                        $result['requiredProductionChecked'] = true;
                        foreach ($this->contract->requiredProductionFiles as $path) {
                            if (!in_array($path, $audit['productionPaths'] ?? [], true)) {
                                $result['missingProductionFiles'][] = $path;
                            }
                        }
                    }
                } catch (Throwable $exception) {
                    $result['deployAudit'] = 'FAILED';
                    $result['errors'][] = 'Deploy audit failed: ' . $this->compact($exception->getMessage());
                }
            }

            if ($this->contract->checks['deploy_verify']) {
                try {
                    $verification = $this->verifyRunner !== null ? ($this->verifyRunner)() : HostgatorMirrorVerifier::fromManifestFile($this->root)->verify();
                    $result['deployVerify'] = HostgatorMirrorVerifier::passed($verification) ? 'PASS' : 'FAILED';
                } catch (Throwable $exception) {
                    $result['deployVerify'] = 'FAILED';
                    $result['errors'][] = 'Deploy verification failed: ' . $this->compact($exception->getMessage());
                }
            }
        } catch (Throwable $exception) {
            $result['errors'][] = $this->compact($exception->getMessage());
        }

        return $this->finish($result);
    }

    public static function format(array $result): string
    {
        $status = static fn (bool $passed): string => $passed ? 'PASS' : 'FAILED';
        $afterChanges = static fn (bool $checked, bool $passed): string => $checked ? ($passed ? 'PASS' : 'FAILED') : 'NOT RUN';
        $lines = [
            'Task check: ' . ($result['passed'] ? 'PASS' : 'FAILED'),
            '',
            'Task: ' . $result['task'],
            'Branch: ' . $status($result['branch']) . ' (' . $result['actualBranch'] . ')',
            'Base commit: ' . $status($result['baseCommit']),
            'Changed files: ' . $result['changedFiles'],
            'Scope: ' . $afterChanges($result['changesCollected'], $result['outOfScope'] === []),
            'Required changes: ' . $afterChanges($result['changesCollected'], $result['missingRequiredChanges'] === []),
            'Required files: ' . $afterChanges($result['changesCollected'], $result['missingRequiredFiles'] === []),
            'Required production files: ' . (!$result['requiredProductionRequested']
                ? 'NOT REQUESTED'
                : ($result['deployAudit'] === 'FAILED'
                    ? ($result['requiredProductionChecked'] ? 'FAILED' : 'NOT RUN')
                    : $afterChanges($result['requiredProductionChecked'], $result['missingProductionFiles'] === []))),
            'Documentation: ' . $result['documentation'],
            'Deploy audit: ' . $result['deployAudit'],
            'Deploy verify: ' . $result['deployVerify'],
        ];
        foreach ([
            'Out of scope' => $result['outOfScope'],
            'Missing required changes' => $result['missingRequiredChanges'],
            'Missing required files' => $result['missingRequiredFiles'],
            'Missing production files' => $result['missingProductionFiles'],
            'Execution errors' => $result['errors'],
        ] as $heading => $items) {
            if ($items === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = $heading . ':';
            foreach ($items as $item) {
                $lines[] = '- ' . $item;
            }
        }
        $lines[] = '';
        $lines[] = 'Objective checks only; Host review remains required.';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function finish(array $result): array
    {
        foreach (['outOfScope', 'missingRequiredChanges', 'missingRequiredFiles', 'missingProductionFiles', 'errors'] as $key) {
            $result[$key] = array_values(array_unique($result[$key]));
            sort($result[$key], SORT_STRING);
        }
        $requestedChecksPassed = (!$this->contract->checks['documentation'] || $result['documentation'] === 'PASS')
            && (!$this->contract->checks['deploy_audit'] || $result['deployAudit'] === 'PASS')
            && (!$this->contract->checks['deploy_verify'] || $result['deployVerify'] === 'PASS');
        $result['passed'] = $result['branch'] && $result['baseCommit']
            && $result['outOfScope'] === []
            && $result['missingRequiredChanges'] === []
            && $result['missingRequiredFiles'] === []
            && $result['missingProductionFiles'] === []
            && $result['errors'] === []
            && $requestedChecksPassed;

        return $result;
    }

    private function assertRepositoryRoot(): void
    {
        $inside = $this->git(['rev-parse', '--is-inside-work-tree']);
        $top = trim($this->git(['rev-parse', '--show-toplevel'])['stdout']);
        $root = realpath($this->root);
        $canonicalTop = realpath($top);
        if (trim($inside['stdout']) !== 'true' || $root === false || $canonicalTop === false || !$this->samePath($root, $canonicalTop)) {
            throw new RuntimeException('Task check must run at the exact Git repository root.');
        }
    }

    /** @return array{stdout: string, stderr: string, exitCode: int} */
    private function git(array $arguments, array $allowedExitCodes = [0]): array
    {
        $result = Subprocess::run(array_merge([$this->gitBinary, '--no-optional-locks', '-C', $this->root], $arguments), $this->root);
        if (!in_array($result['exitCode'], $allowedExitCodes, true)) {
            throw new RuntimeException('Git command failed.');
        }

        return $result;
    }

    private function safeRegularFile(string $relative): ?string
    {
        $root = realpath($this->root);
        if ($root === false || !is_dir($root) || is_link($this->root)) {
            throw new RuntimeException('Project root is not a safe directory.');
        }
        $current = $root;
        foreach (explode('/', $relative) as $index => $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new RuntimeException('Required file path contains a symbolic link.');
            }
            if (!file_exists($current)) {
                return null;
            }
            $resolved = realpath($current);
            if ($resolved === false || !$this->withinRoot($resolved, $root)) {
                throw new RuntimeException('Required file path escapes the project root.');
            }
            if ($index < count(explode('/', $relative)) - 1 && !is_dir($current)) {
                throw new RuntimeException('Required file path ancestor is invalid.');
            }
        }
        if (!is_file($current)) {
            throw new RuntimeException('Required file path is not a regular file.');
        }

        return $current;
    }

    private function deployAudit(): array
    {
        $manifestFile = (new HostgatorPackagePaths($this->root))->manifestFile();
        $manifest = require $manifestFile;
        if (!is_array($manifest)) {
            throw new RuntimeException('Deployment manifest must return an array.');
        }

        return (new DeployCoverageGuard($this->root, $manifest))->audit();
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
        return $this->withinRoot($left, $right) && $this->withinRoot($right, $left);
    }

    private function compact(string $message): string
    {
        $message = preg_replace('/\s+/', ' ', trim($message)) ?? 'Unknown task check error.';

        return strlen($message) > 240 ? substr($message, 0, 237) . '...' : $message;
    }
}
