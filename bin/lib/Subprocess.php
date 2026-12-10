<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;

final class Subprocess
{
    /** @return array{stdout: string, stderr: string, exitCode: int} */
    public static function run(array $command, string $workingDirectory): array
    {
        $stdoutStream = tmpfile();
        $stderrStream = tmpfile();
        if ($stdoutStream === false || $stderrStream === false) {
            throw new RuntimeException('Unable to create subprocess output streams.');
        }

        try {
            $process = proc_open(
                $command,
                [0 => ['pipe', 'r'], 1 => $stdoutStream, 2 => $stderrStream],
                $pipes,
                $workingDirectory,
                null,
                ['bypass_shell' => true],
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start subprocess.');
            }
            fclose($pipes[0]);
            $exitCode = proc_close($process);

            rewind($stdoutStream);
            rewind($stderrStream);
            $stdout = stream_get_contents($stdoutStream);
            $stderr = stream_get_contents($stderrStream);
            if ($stdout === false || $stderr === false) {
                throw new RuntimeException('Unable to read subprocess output.');
            }

            return ['stdout' => $stdout, 'stderr' => $stderr, 'exitCode' => $exitCode];
        } finally {
            fclose($stdoutStream);
            fclose($stderrStream);
        }
    }
}
