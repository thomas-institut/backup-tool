<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getMysqlItemConfigFromArray extends TestCase
{
    public function testValidValuesAreMappedWithoutMessages(): void
    {
        [$config, $messages] = getMysqlItemConfigFromArray([
            'name' => 'database',
            'backupsPath' => '/backups',
            'daysToKeep' => 14,
            'compress' => true,
            'gzip' => '/usr/bin/gzip',
            'mysqldump' => '/usr/bin/mysqldump',
            'container' => 'database-container',
            'dbName' => 'application',
            'dbUser' => 'backup',
            'dbPassword' => 'secret',
        ]);

        $this->assertSame('database', $config->name);
        $this->assertSame('/backups', $config->backupsPath);
        $this->assertSame(14, $config->daysToKeep);
        $this->assertTrue($config->compress);
        $this->assertSame('/usr/bin/gzip', $config->gzip);
        $this->assertSame('/usr/bin/mysqldump', $config->mysqldump);
        $this->assertSame('database-container', $config->container);
        $this->assertSame('application', $config->dbName);
        $this->assertSame('backup', $config->dbUser);
        $this->assertSame('secret', $config->dbPassword);
        $this->assertSame([], $messages);
    }

    public function testInvalidMysqlValueTypesProduceErrorsAndKeepNullValues(): void
    {
        [$config, $messages] = getMysqlItemConfigFromArray([
            'name' => 7,
            'mysqldump' => [],
            'container' => 7,
            'dbName' => false,
            'dbUser' => 7,
            'dbPassword' => ['secret'],
        ]);

        $this->assertNull($config->mysqldump);
        $this->assertNull($config->container);
        $this->assertNull($config->dbName);
        $this->assertNull($config->dbUser);
        $this->assertNull($config->dbPassword);
        $this->assertSame([
            [ConfigCheckMessageType::Error, "'name' should be a string"],
            [ConfigCheckMessageType::Error, "'mysqldump' should be a string"],
            [ConfigCheckMessageType::Error, "'container' should be a string"],
            [ConfigCheckMessageType::Error, "'dbName' should be a string"],
            [ConfigCheckMessageType::Error, "'dbUser' should be a string"],
            [ConfigCheckMessageType::Error, "'dbPassword' should be a string"],
        ], array_map(static fn (ConfigCheckMessage $message): array => [$message->type, $message->message], $messages));
    }

    public function testInvalidContainerAndNulArgumentsProduceErrors(): void
    {
        [, $messages] = getMysqlItemConfigFromArray([
            'container' => 'invalid container',
            'mysqldump' => "/usr/bin/mysqldump\0--help",
            'dbName' => "database\0--help",
            'dbUser' => "user\0--help",
            'dbPassword' => "password\0--help",
        ]);

        $this->assertSame([
            "'mysqldump' must not contain NUL",
            "'dbName' must not contain NUL",
            "'dbUser' must not contain NUL",
            "'dbPassword' must not contain NUL",
            "'container' must be a valid Docker container identifier",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $messages));
    }
}