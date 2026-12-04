<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class processMysqlItem extends TestCase
{
    public function testDryRunShellQuotesMysqlArgumentsAndOutputPath(): void
    {
        $config = new MysqlItemConfig();
        $config->name = 'database';
        $config->backupsPath = "/backups with spaces/'quoted'";
        $config->daysToKeep = -1;
        $config->compress = true;
        $config->gzip = '/tools/gzip client';
        $config->mysqldump = '/tools/mysql client/mysqldump';
        $config->dbName = '--database; touch /tmp/should-not-exist';
        $config->dbUser = "backup user'1";
        $config->dbPassword = "p'ass \$HOME";

        $params = new RunParameters();
        $params->dryRun = true;

        ob_start();
        processMysqlItem($config, '2026-12-01-100200', $params);
        $output = ob_get_clean();

        $expectedCommand = sprintf(
            'MYSQL_PWD=%s %s -u %s -- %s | %s -n -c >%s',
            escapeshellarg("p'ass \$HOME"),
            escapeshellarg('/tools/mysql client/mysqldump'),
            escapeshellarg("backup user'1"),
            escapeshellarg('--database; touch /tmp/should-not-exist'),
            escapeshellarg('/tools/gzip client'),
            escapeshellarg("/backups with spaces/'quoted'/database-2026-12-01-100200.sql.gz")
        );

        $this->assertIsString($output);
        $this->assertStringContainsString("[$expectedCommand]", $output);
    }

    public function testDryRunQuotesDockerContainerCommand(): void
    {
        $config = new MysqlItemConfig();
        $config->name = 'database';
        $config->backupsPath = '/tmp/backups';
        $config->compress = false;
        $config->mysqldump = '/usr/bin/mysqldump';
        $config->container = 'database-container';
        $config->dbName = 'application';
        $config->dbUser = 'backup';
        $config->dbPassword = 'secret';

        $params = new RunParameters();
        $params->dryRun = true;

        ob_start();
        processMysqlItem($config, '2026-12-01-100200', $params);
        $output = ob_get_clean();

        $expectedCommand = sprintf(
            'MYSQL_PWD=%s docker exec -e MYSQL_PWD %s %s -u %s -- %s >%s',
            escapeshellarg('secret'),
            escapeshellarg('database-container'),
            escapeshellarg('/usr/bin/mysqldump'),
            escapeshellarg('backup'),
            escapeshellarg('application'),
            escapeshellarg('/tmp/backups/database-2026-12-01-100200.sql')
        );

        $this->assertIsString($output);
        $this->assertStringContainsString("[$expectedCommand]", $output);
    }

    public function testFailedMysqlAndGzipCommandsStopBeforeRetentionCleanup(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-mysql-failure-' . bin2hex(random_bytes(5));
        $backupDirectory = $testDirectory . '/backups';
        mkdir($backupDirectory, 0777, true);
        $oldBackup = $backupDirectory . '/database-2026-12-01-100100.sql.gz';
        file_put_contents($oldBackup, 'old backup');
        touch($oldBackup, time() - 3 * 86400);
        $mysqldump = $testDirectory . '/mysqldump';
        $gzip = $testDirectory . '/gzip';

        try {
            file_put_contents($mysqldump, "#!/bin/sh\nprintf 'dump failure\\n' >&2\nexit 9\n");
            chmod($mysqldump, 0755);
            file_put_contents($gzip, "#!/bin/sh\ncat >/dev/null\nprintf 'gzip failure\\n' >&2\nexit 11\n");
            chmod($gzip, 0755);

            $config = new MysqlItemConfig();
            $config->name = 'database';
            $config->backupsPath = $backupDirectory;
            $config->daysToKeep = 1;
            $config->compress = true;
            $config->gzip = '/usr/bin/gzip';
            $config->mysqldump = $mysqldump;
            $config->dbName = 'application';
            $config->dbUser = 'backup';

            $params = new RunParameters();
            $params->silent = true;

            $this->assertFalse(processMysqlItem($config, '2026-12-01-100200', $params));
            $this->assertFileExists($oldBackup);

            file_put_contents($mysqldump, "#!/bin/sh\nprintf 'dump output\\n'\nexit 0\n");
            chmod($mysqldump, 0755);
            $config->mysqldump = $mysqldump;
            $config->gzip = $gzip;

            $this->assertFalse(processMysqlItem($config, '2026-12-01-100201', $params));
            $this->assertFileExists($oldBackup);
        } finally {
            foreach (glob($backupDirectory . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($backupDirectory);
            unlink($mysqldump);
            unlink($gzip);
            rmdir($testDirectory);
        }
    }

    public function testCountRetentionRunsAfterSuccessfulBackupWhenAgeRetentionIsDisabled(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-mysql-count-' . bin2hex(random_bytes(5));
        $backupDirectory = $testDirectory . '/backups';
        $oldBackup = $backupDirectory . '/database-2026-12-01-100000.sql';
        $recentBackup = $backupDirectory . '/database-2026-12-01-100100.sql';
        $mysqldump = $testDirectory . '/mysqldump';
        mkdir($backupDirectory, 0777, true);
        file_put_contents($oldBackup, 'old backup');
        file_put_contents($recentBackup, 'recent backup');
        touch($oldBackup, time() - 200);
        touch($recentBackup, time() - 100);

        try {
            file_put_contents($mysqldump, "#!/bin/sh\nprintf 'new backup\\n'\n");
            chmod($mysqldump, 0755);

            $config = new MysqlItemConfig();
            $config->name = 'database';
            $config->backupsPath = $backupDirectory;
            $config->daysToKeep = -1;
            $config->numberOfFilesToKeep = 2;
            $config->compress = false;
            $config->mysqldump = $mysqldump;
            $config->dbName = 'application';
            $config->dbUser = 'backup';
            $params = new RunParameters();
            $params->silent = true;

            $this->assertTrue(processMysqlItem($config, '2026-12-01-100200', $params));
            $this->assertFileDoesNotExist($oldBackup);
            $this->assertFileExists($recentBackup);
            $this->assertFileExists($backupDirectory . '/database-2026-12-01-100200.sql');
        } finally {
            foreach ([$oldBackup, $recentBackup, $mysqldump, $backupDirectory . '/database-2026-12-01-100200.sql'] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            rmdir($backupDirectory);
            rmdir($testDirectory);
        }
    }

    public function testChangeOnlyRetentionRunsAfterSuccessfulBackupWithoutOtherLimits(): void
    {
        $testDirectory = sys_get_temp_dir() . '/backup-tool-mysql-change-' . bin2hex(random_bytes(5));
        $backupDirectory = $testDirectory . '/backups';
        $hashCachePath = $testDirectory . '/hashes';
        $oldBackup = $backupDirectory . '/database-2026-12-01-100100.sql.gz';
        $secondBackup = $backupDirectory . '/database-2026-12-01-100200.sql.gz';
        $newBackup = $backupDirectory . '/database-2026-12-01-100300.sql.gz';
        $mysqldump = $testDirectory . '/mysqldump';
        mkdir($backupDirectory, 0777, true);

        try {
            file_put_contents($mysqldump, "#!/bin/sh\nprintf 'identical dump\\n'\n");
            chmod($mysqldump, 0755);

            $config = new MysqlItemConfig();
            $config->name = 'database';
            $config->backupsPath = $backupDirectory;
            $config->daysToKeep = -1;
            $config->numberOfFilesToKeep = -1;
            $config->keepChangedFilesOnly = false;
            $config->hashCachePath = $hashCachePath;
            $config->compress = true;
            $config->gzip = '/usr/bin/gzip';
            $config->mysqldump = $mysqldump;
            $config->dbName = 'application';
            $config->dbUser = 'backup';
            $params = new RunParameters();
            $params->silent = true;

            $this->assertTrue(processMysqlItem($config, '2026-12-01-100100', $params));
            $oldBackupBytes = file_get_contents($oldBackup);
            $this->assertIsString($oldBackupBytes);
            $this->assertSame("\0\0\0\0", substr($oldBackupBytes, 4, 4));
            $this->assertSame("identical dump\n", gzdecode($oldBackupBytes));
            touch($oldBackup, 1_700_000_100);

            $this->assertTrue(processMysqlItem($config, '2026-12-01-100200', $params));
            $this->assertSame($oldBackupBytes, file_get_contents($secondBackup));

            $config->keepChangedFilesOnly = true;
            $this->assertTrue(processMysqlItem($config, '2026-12-01-100300', $params));
            $this->assertFileExists($oldBackup);
            $this->assertFileDoesNotExist($newBackup);
            $this->assertFileDoesNotExist($secondBackup);
        } finally {
            foreach (glob($backupDirectory . '/*') ?: [] as $path) {
                unlink($path);
            }
            if (is_dir($hashCachePath)) {
                foreach (glob($hashCachePath . '/.backup-tool.hash.*') ?: [] as $path) {
                    unlink($path);
                }
                rmdir($hashCachePath);
            }
            unlink($mysqldump);
            rmdir($backupDirectory);
            rmdir($testDirectory);
        }
    }
}