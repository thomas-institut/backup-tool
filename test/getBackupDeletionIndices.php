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

        $this->assertSame(
            [[20, DeletionReason::AgeExpired, 1]],
            array_map(static fn (DeletionInfo $info): array => [$info->index, $info->reason, $info->limit], getBackupDeletionIndices($files, 1, 1_000_000))
        );
        $this->assertSame(
            [
                [20, DeletionReason::AgeExpired, 1],
                [4, DeletionReason::FileCountExceeded, 2],
                [21, DeletionReason::FileCountExceeded, 2],
            ],
            array_map(
                static fn (DeletionInfo $info): array => [$info->index, $info->reason, $info->limit],
                getBackupDeletionIndices($files, 1, 1_000_000, 2)
            )
        );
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

        $this->assertSame(
            [[3, DeletionReason::FileCountExceeded, 2]],
            array_map(
                static fn (DeletionInfo $info): array => [$info->index, $info->reason, $info->limit],
                getBackupDeletionIndices($files, -1, 1_000_000, 2)
            )
        );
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

        $this->assertSame(
            [
                [4, DeletionReason::AgeExpired, 1],
                [9, DeletionReason::FileCountExceeded, 2],
            ],
            array_map(
                static fn (DeletionInfo $info): array => [$info->index, $info->reason, $info->limit],
                getBackupDeletionIndices($files, 1, 1_000_000, 2)
            )
        );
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

    public function testIdenticalAdjacentBackupsDeleteTheNewerFilesInAChain(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-unchanged-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $paths = [$directory . '/newest', $directory . '/middle', $directory . '/oldest'];
        foreach ($paths as $path) {
            file_put_contents($path, 'same backup contents');
        }

        try {
            $files = [
                3 => new BackupFileInfo($paths[0], 'newest', 300, 20),
                8 => new BackupFileInfo($paths[1], 'middle', 200, 20),
                10 => new BackupFileInfo($paths[2], 'oldest', 100, 20),
            ];
            $deletionInfos = getBackupDeletionIndices($files, -1, 400, -1, true, $directory . '/cache');

            $this->assertSame(
                [[3, DeletionReason::Unchanged, null], [8, DeletionReason::Unchanged, null]],
                array_map(static fn (DeletionInfo $info): array => [$info->index, $info->reason, $info->limit], $deletionInfos)
            );
            $this->assertCount(3, glob($directory . '/cache/.backup-tool.hash.*') ?: []);
        } finally {
            foreach (glob($directory . '/cache/.backup-tool.hash.*') ?: [] as $cacheFile) {
                unlink($cacheFile);
            }
            foreach ($paths as $path) {
                unlink($path);
            }
            rmdir($directory . '/cache');
            rmdir($directory);
        }
    }

    public function testOnlyAdjacentFilesAreComparedAndDifferentSizesDoNotNeedHashes(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-content-order-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $paths = [$directory . '/newest', $directory . '/middle', $directory . '/oldest'];
        file_put_contents($paths[0], 'repeat');
        file_put_contents($paths[1], 'middle');
        file_put_contents($paths[2], 'repeat');

        try {
            $files = [
                new BackupFileInfo($paths[0], 'newest', 300, 6),
                new BackupFileInfo($paths[1], 'middle', 200, 6),
                new BackupFileInfo($paths[2], 'oldest', 100, 6),
            ];
            $this->assertSame([], getBackupDeletionIndices($files, -1, 400, -1, true, $directory . '/cache'));
            $this->assertDirectoryExists($directory . '/cache');

            $differentSizeFiles = [
                new BackupFileInfo($paths[0], 'newest', 300, 6),
                new BackupFileInfo($paths[1], 'middle', 200, 7),
            ];
            $this->assertSame([], getBackupDeletionIndices($differentSizeFiles, -1, 400, -1, true, $directory . '/uncached'));
            $this->assertDirectoryDoesNotExist($directory . '/uncached');
        } finally {
            foreach (glob($directory . '/cache/.backup-tool.hash.*') ?: [] as $cacheFile) {
                unlink($cacheFile);
            }
            foreach ($paths as $path) {
                unlink($path);
            }
            rmdir($directory . '/cache');
            rmdir($directory);
        }
    }

    public function testAgeChangeAndCountCriteriaRunInOrder(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-retention-order-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $paths = [
            $directory . '/newest',
            $directory . '/duplicate',
            $directory . '/different',
            $directory . '/age-expired',
        ];
        file_put_contents($paths[0], 'same');
        file_put_contents($paths[1], 'same');
        file_put_contents($paths[2], 'diff');
        file_put_contents($paths[3], 'same');

        try {
            $files = [
                2 => new BackupFileInfo($paths[0], 'newest', 999_950, 4),
                4 => new BackupFileInfo($paths[1], 'duplicate', 999_900, 4),
                6 => new BackupFileInfo($paths[2], 'different', 999_850, 4),
                9 => new BackupFileInfo($paths[3], 'age-expired', 1_000_000 - 3 * 86_400, 4),
            ];
            $deletionInfos = getBackupDeletionIndices($files, 1, 1_000_000, 1, true, $directory . '/cache');

            $this->assertSame(
                [
                    [9, DeletionReason::AgeExpired, 1],
                    [2, DeletionReason::Unchanged, null],
                    [6, DeletionReason::FileCountExceeded, 1],
                ],
                array_map(static fn (DeletionInfo $info): array => [$info->index, $info->reason, $info->limit], $deletionInfos)
            );
            $this->assertCount(3, glob($directory . '/cache/.backup-tool.hash.*') ?: []);
        } finally {
            foreach (glob($directory . '/cache/.backup-tool.hash.*') ?: [] as $cacheFile) {
                unlink($cacheFile);
            }
            foreach ($paths as $path) {
                unlink($path);
            }
            rmdir($directory . '/cache');
            rmdir($directory);
        }
    }
}