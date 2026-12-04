<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class processFilesItem extends TestCase
{
    public function testCreatesArchiveFromPathsWithShellSpecialCharactersAndRelativeDestination(): void
    {
        $testDirectory = sys_get_temp_dir() . "/backup-tool test '" . bin2hex(random_bytes(5));
        $sourceDirectory = $testDirectory . "/source ' [glob]*";
        $backupDirectory = $testDirectory . "/backups ' [glob]*";
        $originalDirectory = getcwd();
        $this->assertNotFalse($originalDirectory);

        mkdir($sourceDirectory, 0777, true);
        mkdir($backupDirectory, 0777, true);
        file_put_contents($sourceDirectory . "/file ' [glob]*.txt", 'archive contents');

        try {
            chdir($testDirectory);

            $config = new FilesItemConfig();
            $config->name = 'source-files';
            $config->backupsPath = basename($backupDirectory);
            $config->daysToKeep = -1;
            $config->compress = true;
            $config->gzip = '/usr/bin/gzip';
            $config->tar = '/usr/bin/tar';
            $config->path = $sourceDirectory;

            $params = new RunParameters();
            $params->silent = true;

            $this->assertTrue(processFilesItem($config, '2026-12-01-100200', $params));

            $archivePath = $backupDirectory . '/source-files-2026-12-01-100200.tar.gz';
            $this->assertFileExists($archivePath);
            $archiveBytes = file_get_contents($archivePath);
            $this->assertIsString($archiveBytes);
            $this->assertSame("\0\0\0\0", substr($archiveBytes, 4, 4));

            $secondArchivePath = $backupDirectory . '/source-files-2026-12-01-100201.tar.gz';
            $this->assertTrue(processFilesItem($config, '2026-12-01-100201', $params));
            $this->assertSame($archiveBytes, file_get_contents($secondArchivePath));

            $archiveContents = [];
            exec(escapeshellarg('/usr/bin/tar') . ' -tzf ' . escapeshellarg($archivePath), $archiveContents, $exitCode);

            $this->assertSame(0, $exitCode);
            $this->assertCount(2, $archiveContents);
            $this->assertContains(substr((string) realpath($sourceDirectory), 1) . "/file ' [glob]*.txt", $archiveContents);

            $configPath = $testDirectory . '/backup.yml';
            file_put_contents($configPath, yaml_emit([
                'title' => 'Leading slash warning test',
                'files' => [
                    'source-files' => [
                        'path' => $sourceDirectory,
                        'backupsPath' => $backupDirectory,
                        'daysToKeep' => -1,
                        'compress' => true,
                        'gzip' => '/usr/bin/gzip',
                        'tar' => '/usr/bin/tar',
                    ],
                ],
            ]));
            [, $stderr, $exitCode] = $this->runCli([$configPath]);

            $this->assertSame(0, $exitCode, $stderr);
            $this->assertStringNotContainsString('Removing leading', $stderr);
        } finally {
            chdir($originalDirectory);
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }

    public function testDryRunUsesRelativeTarSourceForCompressedAndUncompressedBackups(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-files-relative-tar-' . bin2hex(random_bytes(5));
        $sourceDirectory = $testDirectory . '/source';
        $backupDirectory = $testDirectory . '/backups';
        mkdir($sourceDirectory, 0777, true);
        mkdir($backupDirectory);
        file_put_contents($sourceDirectory . '/data.txt', 'data');

        try {
            foreach ([[$sourceDirectory, substr((string) realpath($sourceDirectory), 1)], ['/', '.']] as [$sourcePath, $tarPath]) {
                foreach ([false, true] as $compress) {
                    $config = new FilesItemConfig();
                    $config->name = 'files';
                    $config->backupsPath = $backupDirectory;
                    $config->compress = $compress;
                    $config->gzip = $compress ? '/usr/bin/gzip' : null;
                    $config->tar = '/usr/bin/tar';
                    $config->path = $sourcePath;

                    $params = new RunParameters();
                    $params->silent = true;
                    $params->dryRun = true;

                    ob_start();
                    $result = processFilesItem($config, '2026-12-01-100200', $params);
                    $output = ob_get_clean();

                    $archivePath = realpath($backupDirectory) . '/files-2026-12-01-100200' . ($compress ? '.tar.gz' : '.tar');
                    if ($compress) {
                        $expectedCommand = sprintf(
                            'cd / && %s -cf - -- %s | %s -n -c >%s 2>/dev/null',
                            escapeshellarg('/usr/bin/tar'),
                            escapeshellarg($tarPath),
                            escapeshellarg('/usr/bin/gzip'),
                            escapeshellarg($archivePath)
                        );
                    } else {
                        $expectedCommand = sprintf(
                            'cd / && %s -cf %s -- %s 2>/dev/null',
                            escapeshellarg('/usr/bin/tar'),
                            escapeshellarg($archivePath),
                            escapeshellarg($tarPath)
                        );
                    }

                    $this->assertTrue($result);
                    $this->assertIsString($output);
                    $this->assertSame("[$expectedCommand]", $output);
                }
            }
        } finally {
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }

    public function testSilentCliReportsFailedTarAndContinuesWithNextItem(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-files-failure-' . bin2hex(random_bytes(5));
        $backupDirectory = $testDirectory . '/backups';
        $failedSource = $testDirectory . '/failed-source';
        $successfulSource = $testDirectory . '/successful-source';
        $failingTar = $testDirectory . '/failing-tar';
        mkdir($backupDirectory, 0777, true);
        mkdir($failedSource);
        mkdir($successfulSource);
        file_put_contents($successfulSource . '/data.txt', 'data');
        $oldBackup = $backupDirectory . '/failed-old.tar.gz';
        file_put_contents($oldBackup, 'old backup');
        touch($oldBackup, time() - 3 * 86400);
        file_put_contents($failingTar, "#!/bin/sh\nprintf 'intentional-tar-failure\\n' >&2\nexit 9\n");
        chmod($failingTar, 0755);
        $configPath = $testDirectory . '/backup.yml';
        file_put_contents($configPath, yaml_emit([
            'title' => 'Failure handling test',
            'files' => [
                'failed' => [
                    'path' => $failedSource,
                    'backupsPath' => $backupDirectory,
                    'daysToKeep' => 1,
                    'compress' => false,
                    'tar' => $failingTar,
                ],
                'later' => [
                    'path' => $successfulSource,
                    'backupsPath' => $backupDirectory,
                    'daysToKeep' => -1,
                    'tar' => '/usr/bin/tar',
                ],
            ],
        ]));

        try {
            [$stdout, $stderr, $exitCode] = $this->runCli(['--silent', $configPath]);

            $this->assertSame(1, $exitCode, $stderr);
            $this->assertStringContainsString('intentional-tar-failure', $stderr);
            $this->assertStringContainsString('ERROR: Command failed with exit code 9', $stderr);
            $this->assertSame('', $stdout);
            $this->assertFileExists($oldBackup);
            $this->assertCount(1, glob($backupDirectory . '/later-*.tar.gz') ?: []);
        } finally {
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }

    public function testCountRetentionRunsAfterSuccessfulArchiveWhenAgeRetentionIsDisabled(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-files-count-' . bin2hex(random_bytes(5));
        $sourceDirectory = $testDirectory . '/source';
        $backupDirectory = $testDirectory . '/backups';
        mkdir($sourceDirectory, 0777, true);
        mkdir($backupDirectory);
        file_put_contents($sourceDirectory . '/data.txt', 'data');
        $oldBackup = $backupDirectory . '/files-2026-12-01-100000.tar.gz';
        $recentBackup = $backupDirectory . '/files-2026-12-01-100100.tar.gz';
        file_put_contents($oldBackup, 'old backup');
        file_put_contents($recentBackup, 'recent backup');
        touch($oldBackup, time() - 200);
        touch($recentBackup, time() - 100);
        $newBackup = $backupDirectory . '/files-2026-12-01-100200.tar';

        try {
            $config = new FilesItemConfig();
            $config->name = 'files';
            $config->backupsPath = $backupDirectory;
            $config->daysToKeep = -1;
            $config->numberOfFilesToKeep = 2;
            $config->compress = false;
            $config->tar = '/usr/bin/tar';
            $config->path = $sourceDirectory;
            $params = new RunParameters();
            $params->silent = true;

            $this->assertTrue(processFilesItem($config, '2026-12-01-100200', $params));
            $this->assertFileDoesNotExist($oldBackup);
            $this->assertFileExists($recentBackup);
            $this->assertFileExists($newBackup);
            $this->assertFileDoesNotExist($backupDirectory . '/files-2026-12-01-100200.tar.gz');
        } finally {
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }

    public function testChangeOnlyRetentionRunsAfterSuccessfulArchiveWithoutOtherLimits(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-files-change-' . bin2hex(random_bytes(5));
        $sourceDirectory = $testDirectory . '/source';
        $backupDirectory = $testDirectory . '/backups';
        $hashCachePath = $testDirectory . '/hashes';
        mkdir($sourceDirectory, 0777, true);
        mkdir($backupDirectory);
        file_put_contents($sourceDirectory . '/data.txt', 'data');
        $oldBackup = $backupDirectory . '/files-2026-12-01-100100.tar.gz';
        $newBackup = $backupDirectory . '/files-2026-12-01-100200.tar.gz';

        try {
            $config = new FilesItemConfig();
            $config->name = 'files';
            $config->backupsPath = $backupDirectory;
            $config->daysToKeep = -1;
            $config->numberOfFilesToKeep = -1;
            $config->keepChangedFilesOnly = false;
            $config->hashCachePath = $hashCachePath;
            $config->compress = true;
            $config->gzip = '/usr/bin/gzip';
            $config->tar = '/usr/bin/tar';
            $config->path = $sourceDirectory;
            $params = new RunParameters();
            $params->silent = true;

            $this->assertTrue(processFilesItem($config, '2026-12-01-100100', $params));
            touch($oldBackup, time() - 10);
            $config->keepChangedFilesOnly = true;
            $this->assertTrue(processFilesItem($config, '2026-12-01-100200', $params));

            $this->assertFileExists($oldBackup);
            $this->assertFileDoesNotExist($newBackup);
        } finally {
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }

    public function testCompressedFilesRequireGzipBeforeCreatingBackup(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-files-no-gzip-' . bin2hex(random_bytes(5));
        $sourceDirectory = $testDirectory . '/source';
        $backupDirectory = $testDirectory . '/backups';
        mkdir($sourceDirectory, 0777, true);
        mkdir($backupDirectory);
        file_put_contents($sourceDirectory . '/data.txt', 'data');

        try {
            $config = new FilesItemConfig();
            $config->name = 'files';
            $config->backupsPath = $backupDirectory;
            $config->compress = true;
            $config->tar = '/usr/bin/tar';
            $config->path = $sourceDirectory;
            $params = new RunParameters();
            $params->silent = true;

            $this->assertFalse(processFilesItem($config, '2026-12-01-100200', $params));
            $this->assertSame([], glob($backupDirectory . '/*') ?: []);
        } finally {
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }

    public function testCompressedTarAndGzipFailuresStopBeforeRetentionCleanup(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-files-pipeline-failure-' . bin2hex(random_bytes(5));
        $sourceDirectory = $testDirectory . '/source';
        $backupDirectory = $testDirectory . '/backups';
        $failingTar = $testDirectory . '/failing-tar';
        $failingGzip = $testDirectory . '/failing-gzip';
        $successfulGzip = $testDirectory . '/successful-gzip';
        mkdir($sourceDirectory, 0777, true);
        mkdir($backupDirectory);
        file_put_contents($sourceDirectory . '/data.txt', 'data');
        $oldBackup = $backupDirectory . '/files-2026-12-01-100100.tar.gz';
        file_put_contents($oldBackup, 'old backup');
        touch($oldBackup, time() - 3 * 86400);

        try {
            file_put_contents($failingTar, "#!/bin/sh\nprintf 'tar failure\\n' >&2\nexit 9\n");
            chmod($failingTar, 0755);
            file_put_contents($successfulGzip, "#!/bin/sh\ncat >/dev/null\nexit 0\n");
            chmod($successfulGzip, 0755);
            file_put_contents($failingGzip, "#!/bin/sh\ncat >/dev/null\nprintf 'gzip failure\\n' >&2\nexit 11\n");
            chmod($failingGzip, 0755);

            $config = new FilesItemConfig();
            $config->name = 'files';
            $config->backupsPath = $backupDirectory;
            $config->daysToKeep = 1;
            $config->compress = true;
            $config->gzip = $successfulGzip;
            $config->tar = $failingTar;
            $config->path = $sourceDirectory;
            $params = new RunParameters();
            $params->silent = true;

            $this->assertFalse(processFilesItem($config, '2026-12-01-100200', $params));
            $this->assertFileExists($oldBackup);

            $config->gzip = $failingGzip;
            $config->tar = '/usr/bin/tar';
            $this->assertFalse(processFilesItem($config, '2026-12-01-100201', $params));
            $this->assertFileExists($oldBackup);
        } finally {
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }

    /** @param list<string> $arguments
     *  @return array{0:string, 1:string, 2:int}
     */
    private function runCli(array $arguments): array
    {
        $process = proc_open(
            array_merge([PHP_BINARY, __DIR__ . '/../backup-tool'], $arguments),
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