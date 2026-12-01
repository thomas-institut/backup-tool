<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class validateBackupItemConfig extends TestCase
{
    public function testValidUnixFilenameCharactersAndShellSpecialPathsAreAllowed(): void
    {
        $config = new BackupItemConfig();
        $config->name = 'backup[1]*_v2';
        $config->backupsPath = '/backups with spaces/' . "'quoted'/" . '$HOME';
        $config->gzip = '/usr/bin/gzip';
        $config->daysToKeep = 14;
        $config->numberOfFilesToKeep = 5;
        $config->keepChangedFilesOnly = true;
        $config->hashCachePath = '/cache/backup-tool';

        $this->assertSame([], validateBackupItemConfig($config));
    }

    public function testInvalidNamesPathsAndRetentionProduceErrors(): void
    {
        $config = new BackupItemConfig();
        $config->name = 'backup name';
        $config->backupsPath = "/backups\0/path";
        $config->gzip = "/usr/bin/gzip\0--help";
        $config->hashCachePath = "/cache\0/backup-tool";
        $config->daysToKeep = -2;
        $config->numberOfFilesToKeep = -2;

        $messages = validateBackupItemConfig($config);

        $this->assertSame([
            "'name' must be a non-empty filename without whitespace or '/' and cannot be '.' or '..'",
            "'backupsPath' must not contain NUL",
            "'gzip' must not contain NUL",
            "'hashCachePath' must be a non-empty path without NUL",
            "'daysToKeep' must be -1 or a positive integer",
            "'numberOfFilesToKeep' must be -1 or a positive integer",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $messages));
    }

    public function testNameOnlyValidationSupportsNamesInferredByGetConfig(): void
    {
        $config = new BackupItemConfig();
        $config->name = '../invalid';
        $config->daysToKeep = -10;

        $messages = validateBackupItemConfig($config, true);

        $this->assertSame(["'name' must be a non-empty filename without whitespace or '/' and cannot be '.' or '..'"], array_map(
            static fn (ConfigCheckMessage $message): string => $message->message,
            $messages
        ));
    }

    public function testZeroRetentionLimitsAreInvalid(): void
    {
        $config = new BackupItemConfig();
        $config->daysToKeep = 0;
        $config->numberOfFilesToKeep = 0;

        $this->assertSame([
            "'daysToKeep' must be -1 or a positive integer",
            "'numberOfFilesToKeep' must be -1 or a positive integer",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, validateBackupItemConfig($config)));
    }

    public function testEmptyHashCachePathIsInvalid(): void
    {
        $config = new BackupItemConfig();
        $config->hashCachePath = '';

        $this->assertSame(
            ["'hashCachePath' must be a non-empty path without NUL"],
            array_map(static fn (ConfigCheckMessage $message): string => $message->message, validateBackupItemConfig($config))
        );
    }
}