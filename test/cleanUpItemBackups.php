<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class cleanUpItemBackups extends TestCase
{
    public function testAppliesConfiguredRetention(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-item-cleanup-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $oldBackup = $backupDirectory . '/files-old.tar';
        file_put_contents($oldBackup, 'old backup');
        touch($oldBackup, time() - 3 * 86400);
        $item = new FilesItemConfig();
        $item->name = 'files';
        $item->backupsPath = $backupDirectory;
        $item->daysToKeep = 1;
        $params = new RunParameters();
        $params->silent = true;

        try {
            $this->assertTrue(cleanUpItemBackups($item, $params));
            $this->assertFileDoesNotExist($oldBackup);
        } finally {
            if (file_exists($oldBackup)) {
                unlink($oldBackup);
            }
            rmdir($backupDirectory);
        }
    }

    public function testDisabledRetentionIsANoOpWithoutCleanupDetails(): void
    {
        $item = new FilesItemConfig();
        $params = new RunParameters();
        $params->silent = true;

        $this->assertTrue(cleanUpItemBackups($item, $params));
    }
}