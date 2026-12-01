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
        $literalMatch = $backupDirectory . '/backup[1]-old.sql.gz';
        $globOnlyMatch = $backupDirectory . '/backup1-old.sql.gz';
        $nestedMatch = $nestedDirectory . '/backup[1]-nested.sql';
        $recentMatch = $backupDirectory . '/backup[1]-recent.sql';
        file_put_contents($literalMatch, 'old backup');
        file_put_contents($globOnlyMatch, 'other backup');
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
            $this->assertFileExists($recentMatch);
        } finally {
            foreach ([$literalMatch, $globOnlyMatch, $nestedMatch, $recentMatch] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            rmdir($nestedDirectory);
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
        $path = $backupDirectory . '/backup-old.sql';
        $newerPath = $backupDirectory . '/backup-new.sql';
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
            $this->assertSame('[' . $path . ']', $output);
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
        $oldPath = $backupDirectory . '/backup-old.sql';
        $middlePath = $backupDirectory . '/backup-middle.sql';
        $newPath = $backupDirectory . '/backup-new.sql';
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
        $path = $backupDirectory . '/backup.sql';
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
}