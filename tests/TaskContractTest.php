<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use TemplateTools\TaskContract;

require_once dirname(__DIR__) . '/bin/lib/TaskContract.php';

final class TaskContractTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-contract-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testLoadsValidVersionedContract(): void
    {
        $this->write('tasks/task.json', json_encode($this->valid(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        $contract = TaskContract::load($this->root, 'tasks/task.json');

        self::assertSame(1, $contract->schemaVersion);
        self::assertSame('APP-05', $contract->taskId);
        self::assertTrue($contract->allows('src/Service.php'));
        self::assertFalse($contract->allows('srcBackup/Service.php'));
    }

    public function testAcceptsEmptyChecksObjectDecodedAsEmptyArray(): void
    {
        $data = $this->valid();
        $data['checks'] = [];

        $contract = TaskContract::fromArray($data);

        self::assertSame(
            ['documentation' => false, 'deploy_audit' => false, 'deploy_verify' => false],
            $contract->checks,
        );
    }

    public function testRejectsMissingFileAndInvalidJson(): void
    {
        try {
            TaskContract::load($this->root, 'tasks/missing.json');
            self::fail('Missing contract was accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('missing', $exception->getMessage());
        }

        $this->write('tasks/invalid.json', '{');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('invalid JSON');
        TaskContract::load($this->root, 'tasks/invalid.json');
    }

    public function testRejectsUnknownSchemaFieldsAndInvalidTypes(): void
    {
        foreach ([
            array_replace($this->valid(), ['schema_version' => 2]),
            array_replace($this->valid(), ['unknown' => true]),
            array_replace($this->valid(), ['checks' => ['documentation' => 'yes']]),
            array_replace($this->valid(), ['allowed_paths' => 'src/']),
        ] as $data) {
            try {
                TaskContract::fromArray($data);
                self::fail('Invalid contract was accepted.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRejectsExplicitNullOptionalCollections(): void
    {
        foreach (['required_changes', 'required_files', 'required_production_files', 'checks'] as $field) {
            $data = $this->valid();
            $data[$field] = null;
            try {
                TaskContract::fromArray($data);
                self::fail('Explicit null was accepted for ' . $field);
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testJsonDistinguishesChecksObjectFromList(): void
    {
        $valid = $this->valid();
        $valid['checks'] = new \stdClass();
        $this->write('tasks/object.json', json_encode($valid, JSON_THROW_ON_ERROR));
        self::assertSame(
            ['documentation' => false, 'deploy_audit' => false, 'deploy_verify' => false],
            TaskContract::load($this->root, 'tasks/object.json')->checks,
        );

        $valid['checks'] = [];
        $this->write('tasks/list.json', json_encode($valid, JSON_THROW_ON_ERROR));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('JSON object');
        TaskContract::load($this->root, 'tasks/list.json');
    }

    public function testJsonDistinguishesOptionalListFromObject(): void
    {
        $valid = $this->valid();
        $valid['required_changes'] = new \stdClass();
        $this->write('tasks/object-list.json', json_encode($valid, JSON_THROW_ON_ERROR));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('required_changes must be a JSON array');
        TaskContract::load($this->root, 'tasks/object-list.json');
    }

    public function testRejectsUnsafeAndAmbiguousPaths(): void
    {
        foreach (['../outside.php', '/absolute.php', 'C:/absolute.php', 'src\\file.php', 'src//file.php', 'src/*.php'] as $path) {
            $data = $this->valid();
            $data['allowed_paths'] = [$path];
            try {
                TaskContract::fromArray($data);
                self::fail('Unsafe path was accepted: ' . $path);
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRejectsSymlinkedContract(): void
    {
        $external = sys_get_temp_dir() . '/modelo-php-task-' . bin2hex(random_bytes(6)) . '.json';
        file_put_contents($external, json_encode($this->valid(), JSON_THROW_ON_ERROR));
        mkdir($this->root . '/tasks');
        if (!@symlink($external, $this->root . '/tasks/task.json')) {
            @unlink($external);
            self::markTestSkipped('Symbolic links are not available in this environment.');
        }
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('symbolic link');
            TaskContract::load($this->root, 'tasks/task.json');
        } finally {
            @unlink($this->root . '/tasks/task.json');
            @unlink($external);
        }
    }

    public function testRejectsRequirementsOutsideScopeAndProductionWithoutAudit(): void
    {
        $outside = $this->valid();
        $outside['required_files'] = ['outside.php'];
        try {
            TaskContract::fromArray($outside);
            self::fail('Out-of-scope requirement was accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('not authorized', $exception->getMessage());
        }

        $production = $this->valid();
        $production['required_production_files'] = ['src/Service.php'];
        $production['checks']['deploy_audit'] = false;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('requires checks.deploy_audit=true');
        TaskContract::fromArray($production);
    }

    private function valid(): array
    {
        return [
            'schema_version' => 1,
            'task_id' => 'APP-05',
            'branch' => 'feature/task',
            'base_commit' => str_repeat('a', 40),
            'allowed_paths' => ['src/', 'docs/state.md'],
            'required_changes' => ['docs/state.md'],
            'required_files' => ['src/Service.php'],
            'checks' => ['documentation' => true, 'deploy_audit' => true, 'deploy_verify' => false],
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
