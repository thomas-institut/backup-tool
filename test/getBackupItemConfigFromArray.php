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
            'compress' => true,
            'gzip' => '/usr/bin/gzip',
        ]);

        $this->assertSame('database', $config->name);
        $this->assertSame('/backups', $config->backupsPath);
        $this->assertSame(14, $config->daysToKeep);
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
            'gzip' => "/usr/bin/gzip\0--help",
        ]);

        $this->assertSame([
            "'name' must be a non-empty filename without whitespace or '/' and cannot be '.' or '..'",
            "'backupsPath' must not contain NUL",
            "'gzip' must not contain NUL",
            "'daysToKeep' must be -1 or a non-negative integer",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $messages));
    }
}