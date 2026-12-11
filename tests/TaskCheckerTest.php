<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use TemplateTools\Subprocess;
use TemplateTools\TaskChecker;
use TemplateTools\TaskContract;

require_once dirname(__DIR__) . '/bin/lib/TaskChecker.php';

final class TaskCheckerTest extends TestCase
{
    private string $root;
    private string $base;
    private string $branch;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-checker-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        $this->git(['init', '--quiet']);
        $this->git(['config', 'user.name', 'Fixture']);
        $this->git(['config', 'user.email', 'fixture@example.test']);
        $this->write('src/inside.php', "<?php\n");
        $this->write('src/delete.php', "<?php\n");
        $this->write('outside.txt', "outside\n");
        $this->write('docs/state.md', "state\n");
        $this->write('production.php', "<?php\n");
        $this->git(['add', '.']);
        $this->git(['commit', '--quiet', '-m', 'fixture']);
        $this->base = trim($this->git(['rev-parse', 'HEAD']));
        $this->branch = trim($this->git(['branch', '--show-current']));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testApprovesStagedAndUnstagedChangesWithinScopeAndRequiredCriteria(): void
    {
        $this->write('src/inside.php', "<?php\nreturn 1;\n");
        $this->write('docs/state.md', "changed\n");
        $this->git(['add', 'docs/state.md']);

        $result = $this->checker($this->contract([
            'allowed_paths' => ['src/', 'docs/'],
            'required_changes' => ['src/inside.php', 'docs/state.md'],
            'required_files' => ['src/inside.php'],
        ]))->check();

        self::assertTrue($result['passed']);
        self::assertSame(2, $result['changedFiles']);
        self::assertSame('NOT RUN', $result['documentation']);
        self::assertSame('NOT RUN', $result['deployAudit']);
        self::assertSame('NOT RUN', $result['deployVerify']);
        self::assertStringContainsString('Task check: PASS', TaskChecker::format($result));
    }

    public function testIncludesCommittedChangesSinceBase(): void
    {
        $this->write('src/inside.php', "<?php\nreturn 2;\n");
        $this->git(['add', 'src/inside.php']);
        $this->git(['commit', '--quiet', '-m', 'implementation']);

        $result = $this->checker($this->contract(['allowed_paths' => ['src/']]))->check();

        self::assertTrue($result['passed']);
        self::assertSame(1, $result['changedFiles']);
    }

    public function testRejectsWrongBranchDetachedHeadAndMissingBase(): void
    {
        $wrong = $this->checker($this->contract(['branch' => 'feature/other']))->check();
        self::assertFalse($wrong['branch']);
        self::assertFalse($wrong['passed']);
        self::assertStringContainsString('Scope: NOT RUN', TaskChecker::format($wrong));

        $missing = $this->checker($this->contract(['base_commit' => str_repeat('a', 40)]))->check();
        self::assertFalse($missing['baseCommit']);
        self::assertFalse($missing['passed']);

        $this->git(['checkout', '--detach', '--quiet', 'HEAD']);
        $detached = $this->checker($this->contract())->check();
        self::assertSame('DETACHED', $detached['actualBranch']);
        self::assertFalse($detached['passed']);
    }

    public function testRejectsBaseThatIsNotAncestorOfHead(): void
    {
        $this->git(['checkout', '-b', 'side', '--quiet']);
        $this->write('side.txt', "side\n");
        $this->git(['add', 'side.txt']);
        $this->git(['commit', '--quiet', '-m', 'side']);
        $side = trim($this->git(['rev-parse', 'HEAD']));
        $this->git(['checkout', '--quiet', $this->branch]);

        $result = $this->checker($this->contract(['base_commit' => $side]))->check();

        self::assertFalse($result['baseCommit']);
        self::assertFalse($result['passed']);
    }

    public function testRejectsSegmentLookalikeDeletionAndRenameDestinationOutsideScope(): void
    {
        $this->write('srcBackup/file.php', "<?php\n");
        unlink($this->root . '/outside.txt');
        $result = $this->checker($this->contract(['allowed_paths' => ['src/']]))->check();
        self::assertContains('srcBackup/file.php', $result['outOfScope']);
        self::assertContains('outside.txt', $result['outOfScope']);

        $this->removeTree($this->root . '/srcBackup');
        $this->git(['checkout', '--quiet', '--', 'outside.txt']);
        $this->git(['mv', 'src/inside.php', 'renamed.php']);
        $renamed = $this->checker($this->contract(['allowed_paths' => ['src/']]))->check();
        self::assertContains('renamed.php', $renamed['outOfScope']);
        self::assertFalse($renamed['passed']);
    }

    public function testDistinguishesMissingRequiredFileAndChange(): void
    {
        $result = $this->checker($this->contract([
            'allowed_paths' => ['src/'],
            'required_files' => ['src/missing.php'],
            'required_changes' => ['src/inside.php'],
        ]))->check();

        self::assertSame(['src/missing.php'], $result['missingRequiredFiles']);
        self::assertSame(['src/inside.php'], $result['missingRequiredChanges']);
    }

    public function testRunsAndReportsOptionalChecks(): void
    {
        $contract = $this->contract([
            'allowed_paths' => ['production.php'],
            'required_production_files' => ['production.php'],
            'checks' => ['documentation' => true, 'deploy_audit' => true, 'deploy_verify' => true],
        ]);
        $pass = $this->checker(
            $contract,
            static fn (): array => ['passed' => true],
            static fn (): array => self::auditResult(true, ['production.php']),
            static fn (): array => self::verifyResult(true),
        )->check();
        self::assertTrue($pass['passed']);
        self::assertSame('PASS', $pass['documentation']);
        self::assertSame('PASS', $pass['deployAudit']);
        self::assertSame('PASS', $pass['deployVerify']);

        $fail = $this->checker(
            $contract,
            static fn (): array => ['passed' => false],
            static fn (): array => self::auditResult(false, []),
            static fn (): array => self::verifyResult(false),
        )->check();
        self::assertFalse($fail['passed']);
        self::assertSame('FAILED', $fail['documentation']);
        self::assertSame('FAILED', $fail['deployAudit']);
        self::assertSame('FAILED', $fail['deployVerify']);
        self::assertSame([], $fail['missingProductionFiles']);
        self::assertStringContainsString('Required production files: NOT RUN', TaskChecker::format($fail));
    }

    public function testFailedAuditDoesNotApproveRequiredProductionInventory(): void
    {
        $contract = $this->contract([
            'required_production_files' => ['production.php'],
            'checks' => ['deploy_audit' => true],
        ]);
        $result = $this->checker(
            $contract,
            audit: static fn (): array => self::auditResult(false, ['production.php']),
        )->check();

        self::assertSame('FAILED', $result['deployAudit']);
        self::assertFalse($result['requiredProductionChecked']);
        self::assertStringContainsString('Required production files: NOT RUN', TaskChecker::format($result));
        self::assertFalse($result['passed']);
    }

    public function testInterruptedChecksAreFailedAndDependentCriteriaAreNotRun(): void
    {
        $contract = $this->contract([
            'required_production_files' => ['production.php'],
            'checks' => ['deploy_audit' => true, 'deploy_verify' => true],
        ]);
        $result = $this->checker(
            $contract,
            audit: static function (): array {
                throw new \RuntimeException('audit interrupted');
            },
            verify: static function (): array {
                throw new \RuntimeException('verifier interrupted');
            },
        )->check();

        self::assertSame('FAILED', $result['deployAudit']);
        self::assertSame('FAILED', $result['deployVerify']);
        self::assertFalse($result['requiredProductionChecked']);
        self::assertStringContainsString('Required production files: NOT RUN', TaskChecker::format($result));
        self::assertStringContainsString('audit interrupted', implode(' ', $result['errors']));
        self::assertStringContainsString('verifier interrupted', implode(' ', $result['errors']));
        self::assertFalse($result['passed']);
    }

    public function testCheckIsReadOnlyAndCliUsesDistinctExitCodeForMissingArgument(): void
    {
        $before = hash_file('sha256', $this->root . '/.git/index') . hash_file('sha256', $this->root . '/src/inside.php');
        $this->checker($this->contract())->check();
        self::assertSame($before, hash_file('sha256', $this->root . '/.git/index') . hash_file('sha256', $this->root . '/src/inside.php'));

        $command = [PHP_BINARY, dirname(__DIR__) . '/bin/task-check.php'];
        $cli = Subprocess::run($command, dirname(__DIR__));
        self::assertSame(2, $cli['exitCode']);
        self::assertStringContainsString('Missing --task=', $cli['stderr']);
    }

    private function contract(array $changes = []): TaskContract
    {
        return TaskContract::fromArray(array_replace([
            'schema_version' => 1,
            'task_id' => 'FIXTURE-01',
            'branch' => $this->branch,
            'base_commit' => $this->base,
            'allowed_paths' => ['src/', 'docs/', 'production.php'],
            'required_changes' => [],
            'required_files' => [],
            'required_production_files' => [],
            'checks' => ['documentation' => false, 'deploy_audit' => false, 'deploy_verify' => false],
        ], $changes));
    }

    private function checker(TaskContract $contract, ?\Closure $docs = null, ?\Closure $audit = null, ?\Closure $verify = null): TaskChecker
    {
        return new TaskChecker($this->root, $contract, 'git', $docs, $audit, $verify);
    }

    private static function auditResult(bool $passed, array $productionPaths): array
    {
        return [
            'productionFiles' => count($productionPaths),
            'productionPaths' => $productionPaths,
            'lintPaths' => [],
            'unclassified' => $passed ? [] : ['unclassified.txt'],
            'conflicts' => [],
            'violations' => [],
        ];
    }

    private static function verifyResult(bool $passed): array
    {
        return [
            'applicationFiles' => 1,
            'vendorFiles' => 1,
            'missing' => $passed ? [] : ['public/index.php'],
            'modified' => [],
            'unexpected' => [],
            'violations' => [],
        ];
    }

    private function write(string $relative, string $contents): void
    {
        $directory = dirname($this->root . '/' . $relative);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($this->root . '/' . $relative, $contents);
    }

    private function git(array $arguments): string
    {
        $result = Subprocess::run(array_merge(['git', '-C', $this->root], $arguments), $this->root);
        self::assertSame(0, $result['exitCode'], $result['stderr']);

        return $result['stdout'];
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $this->removeTree($path . '/' . $name);
            }
        }
        @rmdir($path);
    }
}
