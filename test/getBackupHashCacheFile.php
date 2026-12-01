<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getBackupHashCacheFile extends TestCase
{
    public function testCachePathUsesAStableSignatureOfFileMetadata(): void
    {
        $file = new BackupFileInfo('/backups/database-1.sql', 'database-1.sql', 1_700_000_000, 123);
        $signature = hash('sha256', implode("\0", [
            $file->path,
            $file->name,
            (string) $file->modifiedAt,
            (string) $file->size,
        ]));

        $this->assertSame('/tmp/.backup-tool.hash.' . $signature, getBackupHashCacheFile($file, '/tmp'));
        $this->assertSame(
            getBackupHashCacheFile($file, '/cache'),
            getBackupHashCacheFile($file, '/cache')
        );
    }

    public function testCachePathSignatureChangesWhenAnyFileMetadataChanges(): void
    {
        $file = new BackupFileInfo('/backups/database-1.sql', 'database-1.sql', 100, 123);
        $changedName = new BackupFileInfo('/backups/database-2.sql', 'database-2.sql', 100, 123);
        $changedTime = new BackupFileInfo('/backups/database-1.sql', 'database-1.sql', 101, 123);
        $changedSize = new BackupFileInfo('/backups/database-1.sql', 'database-1.sql', 100, 124);
        $changedPath = new BackupFileInfo('/other/database-1.sql', 'database-1.sql', 100, 123);

        $cachePaths = array_map(
            static fn (BackupFileInfo $info): string => getBackupHashCacheFile($info, '/cache'),
            [$file, $changedName, $changedTime, $changedSize, $changedPath]
        );

        $this->assertCount(count(array_unique($cachePaths)), $cachePaths);
    }

    public function testRejectsEmptyCachePath(): void
    {
        $file = new BackupFileInfo('/backups/database.sql', 'database.sql', 100, 123);

        $this->expectException(InvalidArgumentException::class);
        getBackupHashCacheFile($file, '');
    }

    public function testRejectsNulCachePath(): void
    {
        $file = new BackupFileInfo('/backups/database.sql', 'database.sql', 100, 123);

        $this->expectException(InvalidArgumentException::class);
        getBackupHashCacheFile($file, "/tmp\0/cache");
    }
}