<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class cleanUpBackups extends TestCase
{
    public function testDeletesOnlyNamesMatchingLiteralPrefixInShellSpecialPath(): void
    {
        $backupDirectory = sys_get_temp_dir() . "/backup-tool backups ' [glob]*" . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $nestedDirectory = $backupDirectory . '/nested';
        mkdir($nestedDirectory);
        $literalMatch = $backupDirectory . '/backup[1]-2024-01-01-000000.sql.gz';
        $globOnlyMatch = $backupDirectory . '/backup1-2024-01-01-000000.sql.gz';
        $overlappingName = $backupDirectory . '/backup[1]suffix-2024-01-01-000000.tar';
        $nestedMatch = $nestedDirectory . '/backup[1]-2024-01-02-000000.tar';
        $recentMatch = $backupDirectory . '/backup[1]-2024-01-03-000000.sql';
        file_put_contents($literalMatch, 'old backup');
        file_put_contents($globOnlyMatch, 'other backup');
        file_put_contents($overlappingName, 'overlapping backup');
        file_put_contents($nestedMatch, 'nested old backup');
        file_put_contents($recentMatch, 'recent backup');
        touch($literalMatch, time() - 3 * 86400);
        touch($globOnlyMatch, time() - 3 * 86400);
        touch($nestedMatch, time() - 3 * 86400);

        try {
            $params = new RunParameters();
            $params->silent = true;

            $this->assertTrue(cleanUpBackups($backupDirectory, 'backup[1]', 1, $params));

            $this->assertFileDoesNotExist($literalMatch);
            $this->assertFileDoesNotExist($nestedMatch);
            $this->assertFileExists($globOnlyMatch);
            $this->assertFileExists($overlappingName);
            $this->assertFileExists($recentMatch);
        } finally {
            foreach ([$literalMatch, $globOnlyMatch, $overlappingName, $nestedMatch, $recentMatch] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            rmdir($nestedDirectory);
            rmdir($backupDirectory);
        }
    }

    public function testCleanupDoesNotDeleteBackupsForItemsWithOverlappingNames(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-overlapping-names-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $abcPath = $backupDirectory . '/abc-2024-01-01-000000.sql.gz';
        $abcdPath = $backupDirectory . '/abcd-2024-01-01-000000.sql.gz';
        file_put_contents($abcPath, 'abc backup');
        file_put_contents($abcdPath, 'abcd backup');
        touch($abcPath, time() - 3 * 86400);
        touch($abcdPath, time() - 3 * 86400);
        $params = new RunParameters();
        $params->silent = true;

        try {
            $this->assertTrue(cleanUpBackups($backupDirectory, 'abc', 1, $params));

            $this->assertFileDoesNotExist($abcPath);
            $this->assertFileExists($abcdPath);
        } finally {
            foreach ([$abcPath, $abcdPath] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            rmdir($backupDirectory);
        }
    }

    public function testMissingDirectoryReturnsFalse(): void
    {
        $params = new RunParameters();
        $params->silent = true;

        $this->assertFalse(cleanUpBackups('/path/that/does/not/exist', 'backup', 1, $params));
    }

    public function testDryRunListsCandidatesWithoutDeletingThem(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-dry-run-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $path = $backupDirectory . '/backup-2024-01-01-000000.sql';
        $newerPath = $backupDirectory . '/backup-2024-01-02-000000.sql';
        file_put_contents($path, 'old backup');
        file_put_contents($newerPath, 'new backup');
        touch($path, time() - 100);
        touch($newerPath, time());
        $params = new RunParameters();
        $params->silent = true;
        $params->dryRun = true;

        try {
            ob_start();
            $result = cleanUpBackups($backupDirectory, 'backup', -1, $params, 1);
            $output = ob_get_clean();

            $this->assertTrue($result);
            $this->assertSame('[' . $path . '] file count exceeded the limit of 1', $output);
            $this->assertFileExists($path);
            $this->assertFileExists($newerPath);
        } finally {
            foreach ([$path, $newerPath] as $cleanupPath) {
                if (file_exists($cleanupPath)) {
                    unlink($cleanupPath);
                }
            }
            rmdir($backupDirectory);
        }
    }

    public function testDisabledRetentionIsANoOp(): void
    {
        $params = new RunParameters();
        $params->silent = true;

        $this->assertTrue(cleanUpBackups('/path/that/does/not/exist', 'backup', -1, $params));
    }

    public function testSilentSuccessfulCleanupDoesNotPrintProgress(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-silent-cleanup-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $params = new RunParameters();
        $params->silent = true;

        try {
            ob_start();
            $result = cleanUpBackups($backupDirectory, 'backup', 1, $params);
            $output = ob_get_clean();

            $this->assertTrue($result);
            $this->assertSame('', $output);
        } finally {
            rmdir($backupDirectory);
        }
    }

    public function testCountOnlyCleanupKeepsTheNewestFiles(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-count-cleanup-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $oldPath = $backupDirectory . '/backup-2024-01-01-000000.sql';
        $middlePath = $backupDirectory . '/backup-2024-01-02-000000.sql';
        $newPath = $backupDirectory . '/backup-2024-01-03-000000.sql';
        foreach ([$oldPath, $middlePath, $newPath] as $path) {
            file_put_contents($path, 'backup');
        }
        touch($oldPath, 1_700_000_000);
        touch($middlePath, 1_700_000_100);
        touch($newPath, 1_700_000_200);
        $params = new RunParameters();
        $params->silent = true;

        try {
            $this->assertTrue(cleanUpBackups($backupDirectory, 'backup', -1, $params, 2));
            $this->assertFileDoesNotExist($oldPath);
            $this->assertFileExists($middlePath);
            $this->assertFileExists($newPath);
        } finally {
            foreach ([$oldPath, $middlePath, $newPath] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            rmdir($backupDirectory);
        }
    }

    public function testZeroRetentionIsReportedAsFailureWithoutDeletingFiles(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-zero-retention-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $path = $backupDirectory . '/backup-2024-01-01-000000.sql';
        file_put_contents($path, 'backup');
        $params = new RunParameters();
        $params->silent = true;

        try {
            $this->assertFalse(cleanUpBackups($backupDirectory, 'backup', -1, $params, 0));
            $this->assertFileExists($path);
        } finally {
            unlink($path);
            rmdir($backupDirectory);
        }
    }

    public function testChangeOnlyCleanupRemovesNewerDuplicateAndItsHashCache(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-change-cleanup-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $olderPath = $backupDirectory . '/backup-2024-01-01-000000.sql';
        $newerPath = $backupDirectory . '/backup-2024-01-02-000000.sql';
        $hashCachePath = $backupDirectory . '/hashes';
        file_put_contents($olderPath, 'identical backup');
        file_put_contents($newerPath, 'identical backup');
        touch($olderPath, 1_700_000_100);
        touch($newerPath, 1_700_000_200);
        $files = getBackupFiles($backupDirectory, 'backup');
        $fileInfoByPath = [];
        foreach ($files as $file) {
            $fileInfoByPath[$file->path] = $file;
        }
        $olderCacheFile = getBackupHashCacheFile($fileInfoByPath[$olderPath], $hashCachePath);
        $newerCacheFile = getBackupHashCacheFile($fileInfoByPath[$newerPath], $hashCachePath);
        $params = new RunParameters();

        try {
            ob_start();
            $result = cleanUpBackups($backupDirectory, 'backup', -1, $params, -1, true, $hashCachePath);
            $output = ob_get_clean();

            $this->assertTrue($result);
            $this->assertFileExists($olderPath);
            $this->assertFileDoesNotExist($newerPath);
            $this->assertFileExists($olderCacheFile);
            $this->assertFileDoesNotExist($newerCacheFile);
            $this->assertIsString($output);
            $this->assertStringContainsString("deleted 'backup-2024-01-02-000000.sql' (no changes)", $output);
            $this->assertStringNotContainsString($backupDirectory, $output);
        } finally {
            foreach ([$olderPath, $newerPath] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            foreach (glob($hashCachePath . '/.backup-tool.hash.*') ?: [] as $cacheFile) {
                unlink($cacheFile);
            }
            if (is_dir($hashCachePath)) {
                rmdir($hashCachePath);
            }
            rmdir($backupDirectory);
        }
    }

    public function testChangeOnlyDryRunReportsReasonWithoutWritingHashCache(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-change-dry-run-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $olderPath = $backupDirectory . '/backup-2024-01-01-000000.sql';
        $newerPath = $backupDirectory . '/backup-2024-01-02-000000.sql';
        $hashCachePath = $backupDirectory . '/hashes';
        file_put_contents($olderPath, 'identical backup');
        file_put_contents($newerPath, 'identical backup');
        touch($olderPath, 1_700_000_100);
        touch($newerPath, 1_700_000_200);
        $params = new RunParameters();
        $params->silent = true;
        $params->dryRun = true;

        try {
            ob_start();
            $result = cleanUpBackups($backupDirectory, 'backup', -1, $params, -1, true, $hashCachePath);
            $output = ob_get_clean();

            $this->assertTrue($result);
            $this->assertSame('[' . $newerPath . '] no changes since the next older backup', $output);
            $this->assertFileExists($olderPath);
            $this->assertFileExists($newerPath);
            $this->assertDirectoryDoesNotExist($hashCachePath);
        } finally {
            unlink($olderPath);
            unlink($newerPath);
            rmdir($backupDirectory);
        }
    }

    public function testHashFailureDoesNotDeleteAgeExpiredBackups(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-hash-error-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $ageExpiredPath = $backupDirectory . '/backup-2024-01-01-000000.sql';
        $newerPath = $backupDirectory . '/backup-2024-01-03-000000.sql';
        $olderPath = $backupDirectory . '/backup-2024-01-02-000000.sql';
        $hashCachePath = $backupDirectory . '/not-a-directory';
        file_put_contents($ageExpiredPath, 'expired');
        file_put_contents($newerPath, 'same');
        file_put_contents($olderPath, 'same');
        touch($ageExpiredPath, time() - 3 * 86400);
        touch($olderPath, time() - 100);
        touch($newerPath, time() - 50);
        file_put_contents($hashCachePath, 'not a directory');
        $params = new RunParameters();
        $params->silent = true;

        try {
            $this->assertFalse(cleanUpBackups($backupDirectory, 'backup', 1, $params, -1, true, $hashCachePath));
            $this->assertFileExists($ageExpiredPath);
            $this->assertFileExists($newerPath);
            $this->assertFileExists($olderPath);
        } finally {
            foreach ([$ageExpiredPath, $newerPath, $olderPath, $hashCachePath] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            rmdir($backupDirectory);
        }
    }
}