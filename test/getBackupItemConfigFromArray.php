<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getBackupItemConfigFromArray extends TestCase
{
    public function testValidValuesAreMappedWithoutMessages(): void
    {
        [$config, $messages] = getBackupItemConfigFromArray([
            'name' => 'database',
            'backupsPath' => '/backups',
            'daysToKeep' => 14,
            'numberOfFilesToKeep' => 5,
            'keepChangedFilesOnly' => true,
            'hashCachePath' => '/cache/backup-tool',
            'compress' => true,
            'gzip' => '/usr/bin/gzip',
        ]);

        $this->assertSame('database', $config->name);
        $this->assertSame('/backups', $config->backupsPath);
        $this->assertSame(14, $config->daysToKeep);
        $this->assertSame(5, $config->numberOfFilesToKeep);
        $this->assertTrue($config->keepChangedFilesOnly);
        $this->assertSame('/cache/backup-tool', $config->hashCachePath);
        $this->assertTrue($config->compress);
        $this->assertSame('/usr/bin/gzip', $config->gzip);
        $this->assertSame([], $messages);
    }

    public function testInvalidValueTypesProduceErrorsAndKeepDefaults(): void
    {
        [$config, $messages] = getBackupItemConfigFromArray([
            'name' => 42,
            'backupsPath' => false,
            'daysToKeep' => '14',
            'numberOfFilesToKeep' => '5',
            'keepChangedFilesOnly' => 'yes',
            'hashCachePath' => 42,
            'compress' => 'yes',
            'gzip' => [],
        ]);

        $this->assertNull($config->name);
        $this->assertNull($config->backupsPath);
        $this->assertSame(-1, $config->daysToKeep);
        $this->assertNull($config->compress);
        $this->assertNull($config->gzip);
        $this->assertSame([
            [ConfigCheckMessageType::Error, "'name' should be a string"],
            [ConfigCheckMessageType::Error, "'backupsPath' should be a string"],
            [ConfigCheckMessageType::Error, "'daysToKeep' should be an integer"],
            [ConfigCheckMessageType::Error, "'numberOfFilesToKeep' should be an integer"],
            [ConfigCheckMessageType::Error, "'keepChangedFilesOnly' should be a boolean"],
            [ConfigCheckMessageType::Error, "'hashCachePath' should be a string"],
            [ConfigCheckMessageType::Error, "'compress' should be a boolean"],
            [ConfigCheckMessageType::Error, "'gzip' should be a string"],
        ], array_map(static fn (ConfigCheckMessage $message): array => [$message->type, $message->message], $messages));
    }

    public function testUnsafeNameNulValuesAndNegativeRetentionProduceErrors(): void
    {
        [, $messages] = getBackupItemConfigFromArray([
            'name' => 'backup name',
            'backupsPath' => "/backups\0/path",
            'daysToKeep' => -2,
            'numberOfFilesToKeep' => -2,
            'hashCachePath' => "/cache\0/backup-tool",
            'gzip' => "/usr/bin/gzip\0--help",
        ]);

        $this->assertSame([
            "'name' must be a non-empty filename without whitespace or '/' and cannot be '.' or '..'",
            "'backupsPath' must not contain NUL",
            "'gzip' must not contain NUL",
            "'hashCachePath' must be a non-empty path without NUL",
            "'daysToKeep' must be -1 or a positive integer",
            "'numberOfFilesToKeep' must be -1 or a positive integer",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $messages));
    }

    public function testZeroIsRejectedForBothRetentionSettings(): void
    {
        [, $messages] = getBackupItemConfigFromArray([
            'daysToKeep' => 0,
            'numberOfFilesToKeep' => 0,
        ]);

        $this->assertSame([
            "'daysToKeep' must be -1 or a positive integer",
            "'numberOfFilesToKeep' must be -1 or a positive integer",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $messages));
    }

    public function testNewSettingsHaveSafeDefaultsAndRejectEmptyCachePath(): void
    {
        [$config, $messages] = getBackupItemConfigFromArray([]);
        $this->assertFalse($config->keepChangedFilesOnly);
        $this->assertSame('/tmp', $config->hashCachePath);
        $this->assertSame([], $messages);

        [, $messages] = getBackupItemConfigFromArray(['hashCachePath' => '']);
        $this->assertSame(["'hashCachePath' must be a non-empty path without NUL"], array_map(
            static fn (ConfigCheckMessage $message): string => $message->message,
            $messages
        ));
    }
}