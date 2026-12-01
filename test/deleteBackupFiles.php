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
        $params = new RunParameters();
        $params->silent = true;

        try {
            $this->assertTrue(deleteBackupFiles($files, [0], $params));
            $this->assertFileDoesNotExist($selectedPath);
            $this->assertFileExists($keptPath);
            $this->assertTrue(deleteBackupFiles([], [], $params));
        } finally {
            if (file_exists($keptPath)) {
                unlink($keptPath);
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
        $params = new RunParameters();
        $params->silent = true;
        $params->dryRun = true;

        try {
            ob_start();
            $result = deleteBackupFiles($files, [0], $params);
            $output = ob_get_clean();

            $this->assertTrue($result);
            $this->assertSame('[' . $path . ']', $output);
            $this->assertFileExists($path);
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
            $this->assertFalse(deleteBackupFiles($files, [0, 5], $params));
            $this->assertFileExists($path);
            $this->assertFalse(deleteBackupFiles($files, [1], $params));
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