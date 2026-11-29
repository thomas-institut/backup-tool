<?php

use PHPUnit\Framework\TestCase;

final class getUsage extends TestCase
{
    public function testUsageIncludesScriptNameAndOptionDescriptions(): void
    {
        self::assertSame(
            "Usage: backup-tool [options] <configFile> \n   --dry-run : Dry run\n",
            getUsage('backup-tool', ['dry-run' => ['description' => ': Dry run']])
        );
    }

    public function testIncludingScriptDoesNotRunCliOrChangeErrorReporting(): void
    {
        $php = str_replace(
            '__BACKUP_TOOL_PATH__',
            var_export(dirname(__DIR__) . '/backup-tool', true),
            <<<'PHP'
error_reporting(E_USER_WARNING);
ob_start();
require __BACKUP_TOOL_PATH__;
$output = ob_get_clean();
echo json_encode([
    'output' => $output,
    'errorReporting' => error_reporting(),
    'functionExists' => function_exists('getUsage'),
    'version' => defined('Version') ? constant('Version') : null,
], JSON_THROW_ON_ERROR);
PHP
        );

        $process = proc_open(
            [PHP_BINARY, '-r', $php],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );
        self::assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, $stderr);
        self::assertSame(
            [
                'output' => '',
                'errorReporting' => E_USER_WARNING,
                'functionExists' => true,
                'version' => 'BackupTool 1.0.0 (2026 Nov 29)',
            ],
            json_decode($stdout, true, 512, JSON_THROW_ON_ERROR)
        );
    }
}