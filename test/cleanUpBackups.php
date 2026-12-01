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
        file_put_contents($path, 'old backup');
        touch($path, time() - 3 * 86400);
        $params = new RunParameters();
        $params->silent = true;
        $params->dryRun = true;

        try {
            ob_start();
            $result = cleanUpBackups($backupDirectory, 'backup', 1, $params);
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
}