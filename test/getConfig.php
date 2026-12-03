<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getConfig extends TestCase
{
    public function testDefaultErrorsAreFatalAndItemErrorsStayAttachedToTheirItems(): void
    {
        [$config, $messages] = getConfig(<<<'YAML'
defaults:
  name: 42
  mysql:
    container: 123
  files:
    tar: false
mysql:
  application:
    name: true
    dbName: 123
files:
  documents:
    backupsPath: 456
    path: false
YAML);

        $this->assertCount(1, $config->mySqlItems);
        $this->assertCount(1, $config->filesItems);
        $this->assertSame([
            [ConfigCheckMessageType::Error, "'name' should be a string"],
            [ConfigCheckMessageType::Error, "'container' should be a string"],
            [ConfigCheckMessageType::Error, "'tar' should be a string"],
        ], array_map(
            static fn (ConfigCheckMessage $message): array => [$message->type, $message->message],
            array_values(array_filter(
                $messages,
                static fn (ConfigCheckMessage $message): bool => $message->type === ConfigCheckMessageType::Error
            ))
        ));
        $this->assertSame(["'name' should be a string", "'dbName' should be a string"], $config->mySqlItems[0]->configurationErrors);
        $this->assertSame(["'backupsPath' should be a string", "'path' should be a string"], $config->filesItems[0]->configurationErrors);
        $this->assertSame('application', $config->mySqlItems[0]->configKey);
        $this->assertSame('documents', $config->filesItems[0]->configKey);
    }

    public function testDefaultsAreInheritedAndOverriddenByCategoryAndItemConfig(): void
    {
        [$config, $messages] = getConfig(<<<'YAML'
title: Backups
defaults:
  backupsPath: /common-backups
  daysToKeep: 10
  numberOfFilesToKeep: 40
  keepChangedFilesOnly: true
  hashCachePath: /shared-hashes
  compress: true
  gzip: /common-gzip
  mysql:
    backupsPath: /mysql-backups
    daysToKeep: 20
    hashCachePath: /mysql-hashes
    mysqldump: /mysql-dump
    container: mysql-default-container
    dbUser: mysql-user
    dbPassword: mysql-password
  files:
    daysToKeep: 30
    numberOfFilesToKeep: 5
    keepChangedFilesOnly: false
    hashCachePath: /files-hashes
    compress: false
    tar: /files-tar
mysql:
  inherited: {}
  overridden:
    backupsPath: /item-backups
    daysToKeep: 7
    numberOfFilesToKeep: -1
    keepChangedFilesOnly: false
    hashCachePath: /item-mysql-hashes
    compress: false
    gzip: /item-gzip
    mysqldump: /item-dump
    container: mysql-item-container
    dbName: item-database
    dbUser: item-user
    dbPassword: item-password
files:
  inherited: /etc
  overridden:
    path: /srv/application
    backupsPath: /item-files-backups
    daysToKeep: 5
    numberOfFilesToKeep: 3
    keepChangedFilesOnly: true
    hashCachePath: /item-files-hashes
    compress: true
    gzip: /item-files-gzip
    tar: /item-tar
YAML);

        $this->assertSame([], $messages);
        $this->assertCount(2, $config->mySqlItems);
        $this->assertCount(2, $config->filesItems);

        [$inheritedMysql, $overriddenMysql] = $config->mySqlItems;
        $this->assertSame('inherited', $inheritedMysql->name);
        $this->assertSame('inherited', $inheritedMysql->dbName);
        $this->assertSame('/mysql-backups', $inheritedMysql->backupsPath);
        $this->assertSame(20, $inheritedMysql->daysToKeep);
        $this->assertSame(40, $inheritedMysql->numberOfFilesToKeep);
        $this->assertTrue($inheritedMysql->keepChangedFilesOnly);
        $this->assertSame('/mysql-hashes', $inheritedMysql->hashCachePath);
        $this->assertTrue($inheritedMysql->compress);
        $this->assertSame('/common-gzip', $inheritedMysql->gzip);
        $this->assertSame('/mysql-dump', $inheritedMysql->mysqldump);
        $this->assertSame('mysql-default-container', $inheritedMysql->container);
        $this->assertSame('mysql-user', $inheritedMysql->dbUser);
        $this->assertSame('mysql-password', $inheritedMysql->dbPassword);

        $this->assertSame('overridden', $overriddenMysql->name);
        $this->assertSame('item-database', $overriddenMysql->dbName);
        $this->assertSame('/item-backups', $overriddenMysql->backupsPath);
        $this->assertSame(7, $overriddenMysql->daysToKeep);
        $this->assertSame(-1, $overriddenMysql->numberOfFilesToKeep);
        $this->assertFalse($overriddenMysql->keepChangedFilesOnly);
        $this->assertSame('/item-mysql-hashes', $overriddenMysql->hashCachePath);
        $this->assertFalse($overriddenMysql->compress);
        $this->assertSame('/item-gzip', $overriddenMysql->gzip);
        $this->assertSame('/item-dump', $overriddenMysql->mysqldump);
        $this->assertSame('mysql-item-container', $overriddenMysql->container);
        $this->assertSame('item-user', $overriddenMysql->dbUser);
        $this->assertSame('item-password', $overriddenMysql->dbPassword);

        [$inheritedFiles, $overriddenFiles] = $config->filesItems;
        $this->assertSame('inherited', $inheritedFiles->name);
        $this->assertSame('/common-backups', $inheritedFiles->backupsPath);
        $this->assertSame(30, $inheritedFiles->daysToKeep);
        $this->assertSame(5, $inheritedFiles->numberOfFilesToKeep);
        $this->assertFalse($inheritedFiles->keepChangedFilesOnly);
        $this->assertSame('/files-hashes', $inheritedFiles->hashCachePath);
        $this->assertFalse($inheritedFiles->compress);
        $this->assertSame('/common-gzip', $inheritedFiles->gzip);
        $this->assertSame('/files-tar', $inheritedFiles->tar);
        $this->assertSame('/etc', $inheritedFiles->path);

        $this->assertSame('overridden', $overriddenFiles->name);
        $this->assertSame('/item-files-backups', $overriddenFiles->backupsPath);
        $this->assertSame(5, $overriddenFiles->daysToKeep);
        $this->assertSame(3, $overriddenFiles->numberOfFilesToKeep);
        $this->assertTrue($overriddenFiles->keepChangedFilesOnly);
        $this->assertSame('/item-files-hashes', $overriddenFiles->hashCachePath);
        $this->assertTrue($overriddenFiles->compress);
        $this->assertSame('/item-files-gzip', $overriddenFiles->gzip);
        $this->assertSame('/item-tar', $overriddenFiles->tar);
        $this->assertSame('/srv/application', $overriddenFiles->path);
    }

    public function testExplicitNullOverridesNullableDefaults(): void
    {
        [$config, $messages] = getConfig(<<<'YAML'
title: Backups
defaults:
  backupsPath: /common-backups
  compress: true
  gzip: /common-gzip
  mysql:
    mysqldump: /mysql-dump
    container: mysql-default-container
    dbUser: mysql-user
    dbPassword: mysql-password
  files:
    tar: /files-tar
mysql:
  inherited: {}
  cleared:
    backupsPath: null
    compress: null
    gzip: null
    mysqldump: null
    container: null
    dbUser: null
    dbPassword: null
files:
  inherited: /etc
  cleared:
    path: /etc
    backupsPath: null
    compress: null
    gzip: null
    tar: null
YAML);

        $this->assertSame([], $messages);
        $this->assertCount(2, $config->mySqlItems);
        $this->assertCount(2, $config->filesItems);
        [$inherited, $cleared] = $config->mySqlItems;
        $this->assertSame('/common-backups', $inherited->backupsPath);
        $this->assertTrue($inherited->compress);
        $this->assertSame('/common-gzip', $inherited->gzip);
        $this->assertSame('/mysql-dump', $inherited->mysqldump);
        $this->assertSame('mysql-default-container', $inherited->container);
        $this->assertSame('mysql-user', $inherited->dbUser);
        $this->assertSame('mysql-password', $inherited->dbPassword);

        $this->assertSame('cleared', $cleared->name);
        $this->assertSame('cleared', $cleared->dbName);
        $this->assertNull($cleared->backupsPath);
        $this->assertNull($cleared->compress);
        $this->assertNull($cleared->gzip);
        $this->assertNull($cleared->mysqldump);
        $this->assertNull($cleared->container);
        $this->assertNull($cleared->dbUser);
        $this->assertNull($cleared->dbPassword);

        [$inheritedFiles, $clearedFiles] = $config->filesItems;
        $this->assertSame('/common-backups', $inheritedFiles->backupsPath);
        $this->assertTrue($inheritedFiles->compress);
        $this->assertSame('/common-gzip', $inheritedFiles->gzip);
        $this->assertSame('/files-tar', $inheritedFiles->tar);
        $this->assertNull($clearedFiles->backupsPath);
        $this->assertNull($clearedFiles->compress);
        $this->assertNull($clearedFiles->gzip);
        $this->assertNull($clearedFiles->tar);
    }

    public function testInvalidInferredNamesAreReported(): void
    {
        [$config, $messages] = getConfig(<<<'YAML'
mysql:
  'database backup': {}
files:
  'system/config': /etc
YAML);

        $this->assertSame([
            "'name' must be a non-empty filename without whitespace or '/' and cannot be '.' or '..'",
            "'name' must be a non-empty filename without whitespace or '/' and cannot be '.' or '..'",
        ], [
            ...$config->mySqlItems[0]->configurationErrors,
            ...$config->filesItems[0]->configurationErrors,
        ]);
        $this->assertSame([], array_values(array_filter(
            $messages,
            static fn (ConfigCheckMessage $message): bool => $message->type === ConfigCheckMessageType::Error
        )));
    }

    public function testExplicitMinusOneRetentionOverridesTypeAndItemDefaults(): void
    {
        [$typeConfig] = getConfig(<<<'YAML'
title: Backups
defaults:
  daysToKeep: 10
  mysql:
    daysToKeep: -1
mysql:
  database: {}
YAML);

        $this->assertSame(-1, $typeConfig->mySqlItems[0]->daysToKeep);

        [$itemConfig] = getConfig(<<<'YAML'
title: Backups
defaults:
  daysToKeep: 10
  mysql:
    daysToKeep: 20
mysql:
  database:
    daysToKeep: -1
YAML);

        $this->assertSame(-1, $itemConfig->mySqlItems[0]->daysToKeep);
    }

    public function testNulInShorthandFilePathIsReported(): void
    {
        $configFileContents = yaml_emit(['files' => ['unsafe-path' => "/tmp\0source"]]);

        [$config, $messages] = getConfig($configFileContents);

        $this->assertSame(["'path' must not contain NUL"], $config->filesItems[0]->configurationErrors);
        $this->assertSame([], array_values(array_filter(
            $messages,
            static fn (ConfigCheckMessage $message): bool => $message->type === ConfigCheckMessageType::Error
        )));
    }

    public function testMalformedDefaultsAndTopLevelSectionsAreFatal(): void
    {
        [, $messages] = getConfig(<<<'YAML'
defaults: false
mysql: false
files: []
YAML);

        $errors = array_values(array_filter(
            $messages,
            static fn (ConfigCheckMessage $message): bool => $message->type === ConfigCheckMessageType::Error
        ));

        $this->assertSame([
            'defaults config section should be an array, boolean given',
            'mysql config section should be an array, boolean given',
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $errors));
    }

    public function testMalformedItemShapeIsRetainedAsAnItemError(): void
    {
        [$config, $messages] = getConfig(<<<'YAML'
files:
  documents: 42
YAML);

        $this->assertSame([], array_values(array_filter(
            $messages,
            static fn (ConfigCheckMessage $message): bool => $message->type === ConfigCheckMessageType::Error
        )));
        $this->assertSame('documents', $config->filesItems[0]->configKey);
        $this->assertSame(['config should be an array'], $config->filesItems[0]->configurationErrors);
    }

    public function testYamlParsingErrorsAreReportedAsConfigurationErrors(): void
    {
        [, $messages] = getConfig("mysql: [\n");

        $this->assertNotEmpty($messages);
        foreach ($messages as $message) {
            $this->assertSame(ConfigCheckMessageType::Error, $message->type);
            $this->assertStringStartsWith('YAML parsing error: ', $message->message);
        }
    }
}