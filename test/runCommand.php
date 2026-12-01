<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class runCommand extends TestCase
{
    public function testSuccessfulCommandReturnsTrueAndSuppressesSilentStderr(): void
    {
        $command = "printf 'successful-stderr\\n' >&2";
        [$stdout, $stderr, $exitCode] = $this->runPhpCode(sprintf(
            'echo runCommand(%s, true, false) ? "true" : "false";',
            var_export($command, true)
        ));

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertSame('true', $stdout);
        $this->assertSame('', $stderr);
    }

    public function testSuccessfulCommandKeepsStderrVisibleOutsideSilentMode(): void
    {
        $command = "printf 'visible-stderr\\n' >&2";
        [$stdout, $stderr, $exitCode] = $this->runPhpCode(sprintf(
            'echo runCommand(%s, false, false) ? "true" : "false";',
            var_export($command, true)
        ));

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertSame('true', $stdout);
        $this->assertStringContainsString('visible-stderr', $stderr);
    }

    public function testNonZeroExitReportsCapturedStderrEvenInSilentMode(): void
    {
        $command = "printf 'expected-failure\\n' >&2; exit 7";
        [$stdout, $stderr, $exitCode] = $this->runPhpCode(sprintf(
            'echo runCommand(%s, true, false) ? "true" : "false";',
            var_export($command, true)
        ));

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertSame('false', $stdout);
        $this->assertStringContainsString('ERROR: Command failed with exit code 7', $stderr);
        $this->assertStringContainsString('expected-failure', $stderr);
    }

    public function testPipelineFailureIsDetectedAndMissingExecutableIsReported(): void
    {
        [$pipelineOutput, $pipelineError, $pipelineExitCode] = $this->runPhpCode(
            'echo runCommand("false | true", true, false) ? "true" : "false";'
        );
        $this->assertSame(0, $pipelineExitCode, $pipelineError);
        $this->assertSame('false', $pipelineOutput);
        $this->assertStringContainsString('exit code 1', $pipelineError);

        [$missingOutput, $missingError, $missingExitCode] = $this->runPhpCode(
            'echo runCommand("/path/that/does/not/exist", true, false) ? "true" : "false";'
        );
        $this->assertSame(0, $missingExitCode, $missingError);
        $this->assertSame('false', $missingOutput);
        $this->assertStringContainsString('No such file or directory', $missingError);
    }

    public function testDryRunDisplaysCommandWithoutExecutingIt(): void
    {
        $markerPath = sys_get_temp_dir() . '/backup-tool-dry-run-' . bin2hex(random_bytes(5));
        $command = 'touch ' . escapeshellarg($markerPath);
        [$stdout, $stderr, $exitCode] = $this->runPhpCode(sprintf(
            'echo runCommand(%s, true, true) ? "true" : "false";',
            var_export($command, true)
        ));

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertStringContainsString('[' . $command . ' 2>/dev/null]', $stdout);
        $this->assertStringEndsWith('true', $stdout);
        $this->assertFileDoesNotExist($markerPath);
        $this->assertSame('', $stderr);
    }

    /** @return array{0:string, 1:string, 2:int} */
    private function runPhpCode(string $code): array
    {
        $php = sprintf('require %s; %s', var_export(__DIR__ . '/../backup-tool', true), $code);
        $process = proc_open(
            [PHP_BINARY, '-r', $php],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );
        $this->assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $this->assertIsString($stdout);
        $this->assertIsString($stderr);
        return [$stdout, $stderr, $exitCode];
    }
}