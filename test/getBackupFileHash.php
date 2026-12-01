<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getBackupFileHash extends TestCase
{
    public function testCalculatesAndCachesSha256ThenReusesTheCache(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-hash-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $path = $directory . '/backup.sql';
        file_put_contents($path, 'backup contents');
        $file = new BackupFileInfo($path, 'backup.sql', (int) filemtime($path), (int) filesize($path));
        $cachePath = $directory . '/cache';

        try {
            $expectedHash = hash('sha256', 'backup contents');
            $this->assertSame($expectedHash, getBackupFileHash($file, $cachePath));
            $cacheFile = getBackupHashCacheFile($file, $cachePath);
            $this->assertFileExists($cacheFile);
            $this->assertSame($expectedHash, trim((string) file_get_contents($cacheFile)));

            unlink($path);
            $this->assertSame($expectedHash, getBackupFileHash($file, $cachePath));
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
            foreach (glob($cachePath . '/.backup-tool.hash.*') ?: [] as $cacheFile) {
                unlink($cacheFile);
            }
            if (is_dir($cachePath)) {
                rmdir($cachePath);
            }
            rmdir($directory);
        }
    }

    public function testInvalidCacheContentIsRecalculatedAndReplaced(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-invalid-hash-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $path = $directory . '/backup.sql';
        file_put_contents($path, 'valid content');
        $file = new BackupFileInfo($path, 'backup.sql', (int) filemtime($path), (int) filesize($path));
        $cachePath = $directory . '/cache';
        mkdir($cachePath);
        $cacheFile = getBackupHashCacheFile($file, $cachePath);
        file_put_contents($cacheFile, 'not a sha-256 hash');

        try {
            $expectedHash = hash('sha256', 'valid content');
            $this->assertSame($expectedHash, getBackupFileHash($file, $cachePath));
            $this->assertSame($expectedHash, trim((string) file_get_contents($cacheFile)));
        } finally {
            unlink($cacheFile);
            unlink($path);
            rmdir($cachePath);
            rmdir($directory);
        }
    }

    public function testDryRunHashingDoesNotCreateOrRewriteCache(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-hash-dry-run-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $path = $directory . '/backup.sql';
        file_put_contents($path, 'backup contents');
        $file = new BackupFileInfo($path, 'backup.sql', (int) filemtime($path), (int) filesize($path));
        $cachePath = $directory . '/cache';

        try {
            $this->assertSame(hash('sha256', 'backup contents'), getBackupFileHash($file, $cachePath, false));
            $this->assertDirectoryDoesNotExist($cachePath);
        } finally {
            unlink($path);
            rmdir($directory);
        }
    }

    public function testCacheWriteFailureIsReported(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-hash-failure-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $path = $directory . '/backup.sql';
        $cachePath = $directory . '/not-a-directory';
        file_put_contents($path, 'backup contents');
        file_put_contents($cachePath, 'file');
        $file = new BackupFileInfo($path, 'backup.sql', (int) filemtime($path), (int) filesize($path));

        try {
            $this->expectException(RuntimeException::class);
            getBackupFileHash($file, $cachePath);
        } finally {
            unlink($path);
            unlink($cachePath);
            rmdir($directory);
        }
    }
}