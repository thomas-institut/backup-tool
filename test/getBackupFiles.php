<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getBackupFiles extends TestCase
{
    public function testRecursivelyCollectsMatchingRegularFilesAndMetadata(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-files-' . bin2hex(random_bytes(5));
        $nestedDirectory = $backupDirectory . '/nested';
        mkdir($nestedDirectory, 0777, true);

        $matchingPath = $backupDirectory . '/backup[1]-2024-01-02-030405.sql.gz';
        $nestedMatchingPath = $nestedDirectory . '/backup[1]-2024-01-03-030405.tar';
        $nonMatchingPath = $backupDirectory . '/backup1-2024-01-02-030405.sql.gz';
        $overlappingPath = $backupDirectory . '/backup[1]suffix-2024-01-02-030405.sql';
        $unsupportedPath = $backupDirectory . '/backup[1]-2024-01-02-030405.txt';
        $linkPath = $backupDirectory . '/backup[1]-2024-01-04-030405.tar.gz';
        $linkDirectoryPath = $backupDirectory . '/backup[1]-linked-directory';
        file_put_contents($matchingPath, 'old backup');
        file_put_contents($nestedMatchingPath, 'nested backup');
        file_put_contents($nonMatchingPath, 'other backup');
        file_put_contents($overlappingPath, 'overlapping name');
        file_put_contents($unsupportedPath, 'not an archive');
        file_put_contents($backupDirectory . '/link-target.sql', 'target');
        mkdir($backupDirectory . '/directory-target');
        touch($matchingPath, 1_700_000_000);
        symlink($backupDirectory . '/link-target.sql', $linkPath);
        symlink($backupDirectory . '/directory-target', $linkDirectoryPath);

        try {
            $files = getBackupFiles($backupDirectory, 'backup[1]');
            $names = array_map(static fn (BackupFileInfo $file): string => $file->name, $files);
            sort($names);

            $this->assertSame([
                    'backup[1]-2024-01-02-030405.sql.gz',
                    'backup[1]-2024-01-03-030405.tar',
            ], $names);
            $matchingFile = null;
            foreach ($files as $file) {
                if ($file->path === $matchingPath) {
                    $matchingFile = $file;
                    break;
                }
            }
            $this->assertInstanceOf(BackupFileInfo::class, $matchingFile);
            $this->assertSame($matchingPath, $matchingFile->path);
            $this->assertSame('backup[1]-2024-01-02-030405.sql.gz', $matchingFile->name);
            $this->assertSame(1_700_000_000, $matchingFile->modifiedAt);
            $this->assertSame(strlen('old backup'), $matchingFile->size);
        } finally {
            foreach ([$matchingPath, $nestedMatchingPath, $nonMatchingPath, $overlappingPath, $unsupportedPath, $linkPath, $linkDirectoryPath, $backupDirectory . '/link-target.sql'] as $path) {
                if (is_file($path) || is_link($path)) {
                    unlink($path);
                }
            }
            rmdir($backupDirectory . '/directory-target');
            rmdir($nestedDirectory);
            rmdir($backupDirectory);
        }
    }

    public function testReturnsAnEmptyListAndRejectsAnInvalidDirectory(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-empty-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);

        try {
            $this->assertSame([], getBackupFiles($backupDirectory, 'backup'));
        } finally {
            rmdir($backupDirectory);
        }

        $this->expectException(RuntimeException::class);
        getBackupFiles($backupDirectory . '/missing', 'backup');
    }

    public function testSkipsGeneratedHashCacheFilesButKeepsOtherMatchingNames(): void
    {
        $backupDirectory = sys_get_temp_dir() . '/backup-tool-cache-discovery-' . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $cacheName = '.backup-tool.hash.' . str_repeat('a', 64);
        $cachePath = $backupDirectory . '/' . $cacheName;
        $otherPath = $backupDirectory . '/.backup-tool.hash.-2024-01-02-030405.sql';
        file_put_contents($cachePath, hash('sha256', 'cache'));
        file_put_contents($otherPath, 'backup');

        try {
            $files = getBackupFiles($backupDirectory, '.backup-tool.hash.');

            $this->assertSame([$otherPath], array_map(static fn (BackupFileInfo $file): string => $file->path, $files));
        } finally {
            unlink($cachePath);
            unlink($otherPath);
            rmdir($backupDirectory);
        }
    }

    public function testRejectsASymbolicLinkAsTheTraversalRoot(): void
    {
        $targetDirectory = sys_get_temp_dir() . '/backup-tool-link-target-' . bin2hex(random_bytes(5));
        $linkedDirectory = sys_get_temp_dir() . '/backup-tool-linked-root-' . bin2hex(random_bytes(5));
        mkdir($targetDirectory);
        $targetPath = $targetDirectory . '/backup-old.sql';
        file_put_contents($targetPath, 'old backup');
        symlink($targetDirectory, $linkedDirectory);

        try {
            $this->expectException(RuntimeException::class);
            getBackupFiles($linkedDirectory . '/', 'backup');
        } finally {
            if (is_link($linkedDirectory)) {
                unlink($linkedDirectory);
            }
            if (file_exists($targetPath)) {
                unlink($targetPath);
            }
            rmdir($targetDirectory);
        }
    }
}