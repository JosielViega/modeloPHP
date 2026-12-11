<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use TemplateTools\ChangedFiles;

require_once dirname(__DIR__) . '/bin/lib/ChangedFiles.php';

final class ChangedFilesTest extends TestCase
{
    private string $root;
    private string $base;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/modelo-php-changed-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        $this->git(['init', '--quiet']);
        $this->git(['config', 'user.name', 'Fixture']);
        $this->git(['config', 'user.email', 'fixture@example.test']);
        $this->write('.gitignore', "ignored.php\n");
        $this->write('tracked.php', "<?php\nreturn 1;\n");
        $this->write('remove.php', "<?php\n");
        $this->git(['add', '.']);
        $this->git(['commit', '--quiet', '-m', 'fixture']);
        $this->base = trim($this->git(['rev-parse', 'HEAD']));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testSelectsModifiedUntrackedSpaceNameAndExcludesIgnored(): void
    {
        $this->write('tracked.php', "<?php\nreturn 2;\n");
        $this->write('new file.php', "<?php\n");
        $this->write('ignored.php', "<?php\ninvalid");

        $result = $this->changes()->collect();

        self::assertContains('tracked.php', $result['paths']);
        self::assertContains('new file.php', $result['paths']);
        self::assertNotContains('ignored.php', $result['paths']);
    }

    public function testPreservesStagedAndUnstagedChangesThatCancelTogether(): void
    {
        $original = (string) file_get_contents($this->root . '/tracked.php');
        $this->write('tracked.php', "<?php\nreturn 2;\n");
        $this->git(['add', 'tracked.php']);
        $this->write('tracked.php', $original);

        self::assertContains('tracked.php', $this->changes()->collect()['paths']);
    }

    public function testPreservesStagedDeletionAndRecreatedWorkingTreeFile(): void
    {
        $this->git(['rm', '--quiet', 'remove.php']);
        $this->write('remove.php', "<?php\nreturn 5;\n");

        $result = $this->changes()->collect();
        self::assertContains('remove.php', $result['deleted']);
        self::assertContains('remove.php', $result['existing']);
    }

    public function testCombinesDifferentStagedAndUnstagedFiles(): void
    {
        $this->write('tracked.php', "<?php\nreturn 2;\n");
        $this->git(['add', 'tracked.php']);
        $this->write('remove.php', "<?php\nreturn 3;\n");

        $paths = $this->changes()->collect()['paths'];
        self::assertContains('tracked.php', $paths);
        self::assertContains('remove.php', $paths);
    }

    public function testReportsDeletedFileWithoutSelectingItAsExisting(): void
    {
        unlink($this->root . '/remove.php');
        $result = $this->changes()->collect();

        self::assertContains('remove.php', $result['deleted']);
        self::assertNotContains('remove.php', $result['existing']);
    }

    public function testReportsRenameOriginAndDestination(): void
    {
        $this->git(['mv', 'remove.php', 'renamed file.php']);
        $result = $this->changes()->collect();

        self::assertContains('remove.php', $result['deleted']);
        self::assertContains('renamed file.php', $result['existing']);
        self::assertContains(['from' => 'remove.php', 'to' => 'renamed file.php'], $result['renames']);
    }

    public function testExplicitBaseIncludesCommittedAndLocalChanges(): void
    {
        $this->write('committed.php', "<?php\n");
        $this->git(['add', 'committed.php']);
        $this->git(['commit', '--quiet', '-m', 'second']);
        $this->write('tracked.php', "<?php\nreturn 4;\n");

        $explicit = $this->changes()->collect($this->base)['paths'];
        self::assertContains('committed.php', $explicit);
        self::assertContains('tracked.php', $explicit);
        self::assertNotContains('committed.php', $this->changes()->collect()['paths']);
    }

    public function testRejectsInvalidReference(): void
    {
        $this->expectException(RuntimeException::class);
        $this->changes()->collect('not-a-real-reference');
    }

    public function testReportsNoChanges(): void
    {
        $result = $this->changes()->collect();
        self::assertSame([], $result['paths']);
        self::assertSame([], $result['whitespaceErrors']);
    }

    public function testFindsWhitespaceErrors(): void
    {
        $this->write('tracked.php', "<?php  \nreturn 1;\n");
        self::assertNotEmpty($this->changes()->collect()['whitespaceErrors']);
    }

    public function testIgnoresWhitespaceLikeBytesInNewBinaryFile(): void
    {
        $this->write('image.bin', "\x89BIN\0payload  \nmore\t \n");

        $result = $this->changes()->collect();

        self::assertContains('image.bin', $result['paths']);
        self::assertSame([], $result['whitespaceErrors']);
    }

    public function testFindsWhitespaceInNewTextFile(): void
    {
        $this->write('new.txt', "safe\ninvalid  \n");

        self::assertContains(
            'new.txt:2: trailing whitespace.',
            $this->changes()->collect()['whitespaceErrors'],
        );
    }

    public function testWhitespaceDiagnosticDoesNotExposeChangedLineContents(): void
    {
        $secret = 'SENTINEL_PRIVATE:123: trailing whitespace.';
        $this->write('tracked.php', "<?php\n{$secret}  \n");

        $errors = $this->changes()->collect()['whitespaceErrors'];
        $diagnostic = implode("\n", $errors);

        self::assertStringContainsString('tracked.php:2: trailing whitespace.', $diagnostic);
        self::assertStringNotContainsString($secret, $diagnostic);
        self::assertCount(1, $errors);
    }

    public function testRejectsSymlinkWithoutReadingExternalSentinel(): void
    {
        $external = sys_get_temp_dir() . '/modelo-php-sentinel-' . bin2hex(random_bytes(6)) . '.php';
        $sentinel = "external sentinel  \n";
        file_put_contents($external, $sentinel);
        $link = $this->root . '/linked.php';
        if (!@symlink($external, $link)) {
            @unlink($external);
            self::markTestSkipped('Symbolic links are not available in this environment.');
        }

        try {
            try {
                $this->changes()->collect();
                self::fail('A changed symbolic link must be rejected.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('symbolic link', $exception->getMessage());
            }
            self::assertSame($sentinel, file_get_contents($external));
        } finally {
            @unlink($link);
            @unlink($external);
        }
    }

    private function changes(): ChangedFiles
    {
        return new ChangedFiles($this->root);
    }

    private function write(string $relative, string $contents): void
    {
        file_put_contents($this->root . '/' . $relative, $contents);
    }

    private function git(array $arguments): string
    {
        $process = proc_open(
            array_merge(['git', '-C', $this->root], $arguments),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->root,
            null,
            ['bypass_shell' => true],
        );
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stderr);

        return $stdout;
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
