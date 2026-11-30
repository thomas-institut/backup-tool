<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getConfig extends TestCase
{
    public function testTypeErrorsFromDefaultsAndItemsAreMergedIntoConfigMessages(): void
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
            [ConfigCheckMessageType::Error, "'name' should be a string"],
            [ConfigCheckMessageType::Error, "'dbName' should be a string"],
            [ConfigCheckMessageType::Error, "'backupsPath' should be a string"],
            [ConfigCheckMessageType::Error, "'path' should be a string"],
        ], array_map(
            static fn (ConfigCheckMessage $message): array => [$message->type, $message->message],
            array_values(array_filter(
                $messages,
                static fn (ConfigCheckMessage $message): bool => $message->type === ConfigCheckMessageType::Error
            ))
        ));
    }
}