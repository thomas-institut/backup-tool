<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class printError extends TestCase
{
    public function testVerboseErrorPrintsNewlineAndLiteralMessage(): void
    {
        $message = "Files item 'archive \$name\\folder' has no path configured";
        [$stdout, $stderr, $exitCode] = $this->runPhpCode(sprintf(
            'printError(true, %s);',
            var_export($message, true)
        ));

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertSame("\n", $stdout);
        $this->assertSame("ERROR: $message\n", $stderr);
    }

    public function testSilentErrorWritesStderrWithoutStdout(): void
    {
        [$stdout, $stderr, $exitCode] = $this->runPhpCode('printError(false, "");');

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertSame('', $stdout);
        $this->assertSame("ERROR: \n", $stderr);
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