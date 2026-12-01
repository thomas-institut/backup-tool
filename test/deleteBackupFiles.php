<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class deleteBackupFiles extends TestCase
{
    public function testDeletesOnlyTheSelectedFiles(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-delete-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $selectedPath = $backupDirectory . '/selected.sql';
        $keptPath = $backupDirectory . '/kept.sql';
        file_put_contents($selectedPath, 'selected');
        file_put_contents($keptPath, 'kept');
        $files = [
            new BackupFileInfo($selectedPath, 'selected.sql', time(), 8),
            new BackupFileInfo($keptPath, 'kept.sql', time(), 4),
        ];
        $cachePath = $backupDirectory . '/cache';
        $params = new RunParameters();
        $params->silent = true;

        try {
            $selectedCacheFile = getBackupHashCacheFile($files[0], $cachePath);
            mkdir($cachePath);
            file_put_contents($selectedCacheFile, hash('sha256', 'selected'));

            $this->assertTrue(deleteBackupFiles(
                $files,
                [new DeletionInfo(0, DeletionReason::AgeExpired, 30)],
                $params,
                $cachePath
            ));
            $this->assertFileDoesNotExist($selectedPath);
            $this->assertFileDoesNotExist($selectedCacheFile);
            $this->assertFileExists($keptPath);
            $this->assertTrue(deleteBackupFiles([], [], $params, $cachePath));
        } finally {
            if (file_exists($keptPath)) {
                unlink($keptPath);
            }
            if (is_dir($cachePath)) {
                foreach (glob($cachePath . '/*') ?: [] as $cacheFile) {
                    unlink($cacheFile);
                }
                rmdir($cachePath);
            }
            rmdir($backupDirectory);
        }
    }

    public function testDryRunPrintsTheSelectedPathWithoutDeletingIt(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-dry-delete-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $path = $backupDirectory . '/selected.sql';
        file_put_contents($path, 'selected');
        $files = [new BackupFileInfo($path, 'selected.sql', time(), 8)];
        $cachePath = $backupDirectory . '/cache';
        $params = new RunParameters();
        $params->silent = true;
        $params->dryRun = true;

        try {
            ob_start();
            $result = deleteBackupFiles($files, [new DeletionInfo(0, DeletionReason::AgeExpired, 30)], $params, $cachePath);
            $output = ob_get_clean();

            $this->assertTrue($result);
            $this->assertSame('[' . $path . '] more than 30 days old', $output);
            $this->assertFileExists($path);
            $this->assertDirectoryDoesNotExist($cachePath);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
            rmdir($backupDirectory);
        }
    }

    public function testValidatesEveryIndexBeforeDeletingAndDoesNotDeleteSymlinks(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-invalid-delete-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $path = $backupDirectory . '/selected.sql';
        $linkPath = $backupDirectory . '/link.sql';
        $targetPath = $backupDirectory . '/target.sql';
        file_put_contents($path, 'selected');
        file_put_contents($targetPath, 'target');
        symlink($targetPath, $linkPath);
        $files = [
            new BackupFileInfo($path, 'selected.sql', time(), 8),
            new BackupFileInfo($linkPath, 'link.sql', time(), 6),
        ];
        $params = new RunParameters();
        $params->silent = true;

        try {
            $this->assertFalse(deleteBackupFiles($files, [new DeletionInfo(0, DeletionReason::AgeExpired, 1), new DeletionInfo(5, DeletionReason::AgeExpired, 1)], $params));
            $this->assertFileExists($path);
            $this->assertFalse(deleteBackupFiles($files, [new DeletionInfo(1, DeletionReason::AgeExpired, 1)], $params));
            $this->assertTrue(is_link($linkPath));
            $this->assertFileExists($targetPath);
        } finally {
            foreach ([$path, $linkPath, $targetPath] as $cleanupPath) {
                if (is_file($cleanupPath) || is_link($cleanupPath)) {
                    unlink($cleanupPath);
                }
            }
            rmdir($backupDirectory);
        }
    }
}