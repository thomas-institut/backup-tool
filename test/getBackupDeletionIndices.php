<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getBackupDeletionIndices extends TestCase
{
    public function testSelectsFilesPastWholeDayBoundariesAndPreservesSparseIndices(): void
    {
        $files = [
            4 => new BackupFileInfo('/tmp/exactly-one-day', 'exactly-one-day', 1_000_000 - 86_400, 0),
            9 => new BackupFileInfo('/tmp/just-under-one-day', 'just-under-one-day', 1_000_000 - 86_399, 0),
            20 => new BackupFileInfo('/tmp/exactly-two-days', 'exactly-two-days', 1_000_000 - 172_800, 0),
            21 => new BackupFileInfo('/tmp/just-under-two-days', 'just-under-two-days', 1_000_000 - 172_799, 0),
            30 => new BackupFileInfo('/tmp/future', 'future', 1_000_001, 0),
        ];

        $this->assertSame([20], getBackupDeletionIndices($files, 1, 1_000_000));
        $this->assertSame([4, 20, 21], getBackupDeletionIndices($files, 0, 1_000_000));
    }

    public function testKeepIndefinitelyAndRejectsOtherNegativeRetentionValues(): void
    {
        $files = [new BackupFileInfo('/tmp/old', 'old', 1, 0)];

        $this->assertSame([], getBackupDeletionIndices($files, -1, 1_000_000));
        $this->expectException(InvalidArgumentException::class);
        getBackupDeletionIndices($files, -2, 1_000_000);
    }

    public function testEmptyListProducesNoDeletionIndices(): void
    {
        $this->assertSame([], getBackupDeletionIndices([], 0, 1_000_000));
    }
}