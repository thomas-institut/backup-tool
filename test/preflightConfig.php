<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class preflightConfig extends TestCase
{
    public function testSeparatesValidItemsFromItemsWithMissingToolsOrPaths(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-preflight-' . bin2hex(random_bytes(5));
        $source = $directory . '/source';
        $backups = $directory . '/backups';
        mkdir($source, 0777, true);
        mkdir($backups);

        try {
            [$config, $configMessages] = getConfig(yaml_emit([
                'title' => 'Preflight test',
                'files' => [
                    'valid' => [
                        'path' => $source,
                        'backupsPath' => $backups,
                        'compress' => false,
                        'tar' => PHP_BINARY,
                    ],
                    'missing-source' => [
                        'path' => $directory . '/not-here',
                        'backupsPath' => $backups,
                        'compress' => false,
                        'tar' => PHP_BINARY,
                    ],
                    'missing-gzip' => [
                        'path' => $source,
                        'backupsPath' => $backups,
                        'compress' => true,
                        'gzip' => $directory . '/not-gzip',
                        'tar' => PHP_BINARY,
                    ],
                ],
            ]));

            $this->assertSame([], array_values(array_filter(
                $configMessages,
                static fn (ConfigCheckMessage $message): bool => $message->type === ConfigCheckMessageType::Error
            )));

            [$mysqlItems, $filesItems, $skippedItems] = preflightConfig($config);

            $this->assertSame([], $mysqlItems);
            $this->assertCount(1, $filesItems);
            $this->assertSame(realpath($source), $filesItems[0]->path);
            $this->assertSame(realpath($backups), $filesItems[0]->backupsPath);
            $this->assertSame(realpath(PHP_BINARY), $filesItems[0]->tar);
            $this->assertCount(2, $skippedItems);
            $this->assertStringContainsString("SKIPPED: Files item 'missing-source': source path", $skippedItems[0]);
            $this->assertStringContainsString("SKIPPED: Files item 'missing-gzip': gzip executable", $skippedItems[1]);
        } finally {
            rmdir($backups);
            rmdir($source);
            rmdir($directory);
        }
    }

    public function testContainerMysqlChecksDockerButNotTheHostMysqldumpPath(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-preflight-docker-' . bin2hex(random_bytes(5));
        $backups = $directory . '/backups';
        mkdir($backups, 0777, true);
        $docker = $directory . '/docker';
        file_put_contents($docker, "#!/bin/sh\nexit 0\n");
        chmod($docker, 0755);
        $originalPath = getenv('PATH');

        try {
            putenv('PATH=' . $directory);
            [$config] = getConfig(yaml_emit([
                'title' => 'Container preflight test',
                'mysql' => [
                    'database' => [
                        'backupsPath' => $backups,
                        'compress' => false,
                        'container' => 'database-container',
                        'mysqldump' => '/container/mysqldump',
                        'dbUser' => 'backup',
                    ],
                ],
            ]));

            [$mysqlItems, $filesItems, $skippedItems] = preflightConfig($config);

            $this->assertSame([], $filesItems);
            $this->assertSame([], $skippedItems);
            $this->assertCount(1, $mysqlItems);
            $this->assertSame('/container/mysqldump', $mysqlItems[0]->mysqldump);
            $this->assertSame(realpath($docker), $mysqlItems[0]->docker);
        } finally {
            putenv($originalPath === false ? 'PATH' : 'PATH=' . $originalPath);
            unlink($docker);
            rmdir($backups);
            rmdir($directory);
        }
    }

    public function testCliReportsSkipsBeforeDryRunAndOnlyPreviewsValidItems(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-preflight-cli-' . bin2hex(random_bytes(5));
        $source = $directory . '/source';
        $backups = $directory . '/backups';
        mkdir($source, 0777, true);
        mkdir($backups);
        $configFile = $directory . '/backup.yml';
        file_put_contents($configFile, yaml_emit([
            'title' => 'CLI preflight test',
            'files' => [
                'valid' => [
                    'path' => $source,
                    'backupsPath' => $backups,
                    'compress' => false,
                    'tar' => PHP_BINARY,
                ],
                'invalid' => [
                    'path' => $directory . '/missing-source',
                    'backupsPath' => $backups,
                    'compress' => false,
                    'tar' => PHP_BINARY,
                ],
            ],
        ]));

        try {
            [$output, $exitCode] = $this->runCli(['--silent', '--dry-run', $configFile]);

            $this->assertSame(1, $exitCode, $output);
            $skipPosition = strpos($output, "SKIPPED: Files item 'invalid'");
            $commandPosition = strpos($output, 'cd / &&');
            $this->assertNotFalse($skipPosition, $output);
            $this->assertNotFalse($commandPosition, $output);
            $this->assertLessThan($commandPosition, $skipPosition);
            $this->assertStringNotContainsString('invalid-' . date('Y-m-d'), $output);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testCliCleanOnlyCleansExpiredBackupsWithoutGeneratingNewOnes(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-clean-only-' . bin2hex(random_bytes(5));
        $backups = $directory . '/backups';
        mkdir($backups, 0777, true);
        $mysqlBackup = $backups . '/database-old.sql.gz';
        $filesBackup = $backups . '/files-old.tar.gz';
        file_put_contents($mysqlBackup, 'old database backup');
        file_put_contents($filesBackup, 'old files backup');
        touch($mysqlBackup, time() - 3 * 86400);
        touch($filesBackup, time() - 3 * 86400);
        $configFile = $directory . '/backup.yml';
        file_put_contents($configFile, yaml_emit([
            'title' => 'Clean-only test',
            'mysql' => [
                'database' => [
                    'backupsPath' => $backups,
                    'daysToKeep' => 1,
                    'dbUser' => 'backup',
                    'compress' => false,
                    'mysqldump' => PHP_BINARY,
                ],
            ],
            'files' => [
                'files' => [
                    'path' => $directory,
                    'backupsPath' => $backups,
                    'daysToKeep' => 1,
                    'compress' => false,
                    'tar' => PHP_BINARY,
                ],
            ],
        ]));

        try {
            [$dryRunOutput, $dryRunExitCode] = $this->runCli(['--silent', '--clean-only', '--dry-run', $configFile]);

            $this->assertSame(0, $dryRunExitCode, $dryRunOutput);
            $this->assertStringContainsString($mysqlBackup, $dryRunOutput);
            $this->assertStringContainsString($filesBackup, $dryRunOutput);
            $this->assertStringNotContainsString('MYSQL_PWD=', $dryRunOutput);
            $this->assertStringNotContainsString('cd / &&', $dryRunOutput);
            $this->assertFileExists($mysqlBackup);
            $this->assertFileExists($filesBackup);

            [$output, $exitCode] = $this->runCli(['--silent', '--clean-only', $configFile]);

            $this->assertSame(0, $exitCode, $output);
            $this->assertFileDoesNotExist($mysqlBackup);
            $this->assertFileDoesNotExist($filesBackup);
            $this->assertSame(['.', '..'], scandir($backups));
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testCliCleanOnlyUsesTheSamePreflightAsNormalRuns(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-clean-only-invalid-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $configFile = $directory . '/backup.yml';
        file_put_contents($configFile, yaml_emit([
            'files' => [
                'invalid' => [
                    'path' => $directory . '/missing-source',
                    'backupsPath' => $directory . '/missing-backups',
                    'daysToKeep' => 1,
                    'compress' => false,
                    'tar' => $directory . '/missing-tar',
                ],
            ],
        ]));

        try {
            $normalResult = $this->runCli(['--silent', $configFile]);
            [$output, $exitCode] = $cleanOnlyResult = $this->runCli(['--silent', '--clean-only', $configFile]);

            $this->assertSame($normalResult, $cleanOnlyResult);
            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString("SKIPPED: Files item 'invalid': backup path", $output);
            $this->assertStringContainsString('source path', $output);
            $this->assertStringContainsString('tar executable', $output);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testCliAbortsOnFatalConfigurationBeforeDryRunCommands(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-preflight-fatal-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $configFile = $directory . '/backup.yml';
        file_put_contents($configFile, yaml_emit([
            'title' => 'Fatal preflight test',
            'defaults' => false,
            'files' => [
                'valid' => [
                    'path' => $directory,
                    'backupsPath' => $directory,
                    'compress' => false,
                    'tar' => PHP_BINARY,
                ],
            ],
        ]));

        try {
            [$output, $exitCode] = $this->runCli(['--silent', '--dry-run', $configFile]);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('ERROR: defaults config section', $output);
            $this->assertStringNotContainsString('cd / &&', $output);
            $this->assertStringNotContainsString('START:', $output);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /** @param list<string> $arguments
     *  @return array{0: string, 1: int}
     */
    private function runCli(array $arguments): array
    {
        $combinedOutput = tmpfile();
        if ($combinedOutput === false) {
            self::fail('Could not create temporary output stream');
        }
        $process = proc_open(
            array_merge([PHP_BINARY, __DIR__ . '/../backup-tool'], $arguments),
            [
                0 => ['pipe', 'r'],
                1 => $combinedOutput,
                2 => $combinedOutput,
            ],
            $pipes
        );
        if (!is_resource($process)) {
            fclose($combinedOutput);
            self::fail('Could not start backup-tool CLI');
        }
        fclose($pipes[0]);
        $exitCode = proc_close($process);
        rewind($combinedOutput);
        $output = stream_get_contents($combinedOutput);
        fclose($combinedOutput);
        $this->assertIsString($output);

        return [$output, $exitCode];
    }

    private function removeDirectory(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($directory);
    }
}