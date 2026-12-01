<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getFilesItemConfigFromArray extends TestCase
{
    public function testValidValuesAreMappedWithoutMessages(): void
    {
        [$config, $messages] = getFilesItemConfigFromArray([
            'name' => 'documents',
            'backupsPath' => '/backups',
            'daysToKeep' => 14,
            'numberOfFilesToKeep' => 5,
            'keepChangedFilesOnly' => true,
            'hashCachePath' => '/cache/files',
            'compress' => true,
            'gzip' => '/usr/bin/gzip',
            'tar' => '/usr/bin/tar',
            'path' => '/documents',
        ]);

        $this->assertSame('documents', $config->name);
        $this->assertSame('/backups', $config->backupsPath);
        $this->assertSame(14, $config->daysToKeep);
        $this->assertSame(5, $config->numberOfFilesToKeep);
        $this->assertTrue($config->keepChangedFilesOnly);
        $this->assertSame('/cache/files', $config->hashCachePath);
        $this->assertTrue($config->compress);
        $this->assertSame('/usr/bin/gzip', $config->gzip);
        $this->assertSame('/usr/bin/tar', $config->tar);
        $this->assertSame('/documents', $config->path);
        $this->assertSame([], $messages);
    }

    public function testInvalidFilesValueTypesProduceErrorsAndKeepNullValues(): void
    {
        [$config, $messages] = getFilesItemConfigFromArray([
            'compress' => 'yes',
            'tar' => [],
            'path' => false,
        ]);

        $this->assertNull($config->tar);
        $this->assertNull($config->path);
        $this->assertSame([
            [ConfigCheckMessageType::Error, "'compress' should be a boolean"],
            [ConfigCheckMessageType::Error, "'tar' should be a string"],
            [ConfigCheckMessageType::Error, "'path' should be a string"],
        ], array_map(static fn (ConfigCheckMessage $message): array => [$message->type, $message->message], $messages));
    }

    public function testNulInFileCommandAndSourcePathProducesErrors(): void
    {
        [, $messages] = getFilesItemConfigFromArray([
            'tar' => "/usr/bin/tar\0--help",
            'path' => "/source\0--help",
        ]);

        $this->assertSame([
            "'tar' must not contain NUL",
            "'path' must not contain NUL",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $messages));
    }
}