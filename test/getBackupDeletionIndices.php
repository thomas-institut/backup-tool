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
        $this->assertSame([20, 4, 21], getBackupDeletionIndices($files, 1, 1_000_000, 2));
    }

    public function testKeepIndefinitelyAndRejectsOtherNegativeRetentionValues(): void
    {
        $files = [new BackupFileInfo('/tmp/old', 'old', 1, 0)];

        $this->assertSame([], getBackupDeletionIndices($files, -1, 1_000_000));
        $this->expectException(InvalidArgumentException::class);
        getBackupDeletionIndices($files, -2, 1_000_000);
    }

    public function testKeepsOnlyTheNewestFilesAndPreservesOriginalIndices(): void
    {
        $files = [
            3 => new BackupFileInfo('/tmp/oldest', 'oldest', 100, 0),
            8 => new BackupFileInfo('/tmp/newest', 'newest', 300, 0),
            10 => new BackupFileInfo('/tmp/middle', 'middle', 200, 0),
        ];

        $this->assertSame([3], getBackupDeletionIndices($files, -1, 1_000_000, 2));
        $this->assertSame([], getBackupDeletionIndices($files, -1, 1_000_000, 3));
        $this->assertSame([], getBackupDeletionIndices($files, -1, 1_000_000, 4));
        $this->assertSame([], getBackupDeletionIndices($files, -1, 1_000_000, -1));
    }

    public function testAgeExpiredFilesDoNotCountTowardTheFileLimitAndTiesAreDeterministic(): void
    {
        $files = [
            4 => new BackupFileInfo('/tmp/old', 'old', 1_000_000 - 3 * 86_400, 0),
            9 => new BackupFileInfo('/tmp/tie-b', 'tie-b', 1_000_000 - 100, 0),
            15 => new BackupFileInfo('/tmp/tie-a', 'tie-a', 1_000_000 - 100, 0),
            22 => new BackupFileInfo('/tmp/newest', 'newest', 1_000_000 - 50, 0),
        ];

        $this->assertSame([4, 9], getBackupDeletionIndices($files, 1, 1_000_000, 2));
    }

    public function testRejectsZeroAndValuesBelowMinusOneForBothRetentionLimits(): void
    {
        foreach ([[0, -1], [-1, 0], [-2, -1], [-1, -2]] as [$daysToKeep, $numberOfFilesToKeep]) {
            $exceptionThrown = false;
            try {
                getBackupDeletionIndices([], $daysToKeep, 1_000_000, $numberOfFilesToKeep);
            } catch (InvalidArgumentException) {
                $exceptionThrown = true;
            }
            $this->assertTrue($exceptionThrown, 'Invalid retention settings should be rejected');
        }
    }

    public function testEmptyListProducesNoDeletionIndices(): void
    {
        $this->assertSame([], getBackupDeletionIndices([], -1, 1_000_000, -1));
    }
}