<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class getItemConfigValuesFromArray extends TestCase
{
    public function testOnlyProvidedSettingsAreReturnedIncludingFalseAndMinusOne(): void
    {
        [$values, $messages] = getItemConfigValuesFromArray([
            'compress' => false,
            'daysToKeep' => -1,
            'keepChangedFilesOnly' => false,
            'gzip' => '/custom-gzip',
            'container' => 'database-1',
            'dbUser' => 'backup',
        ], 'mysql');

        $this->assertSame([
            'daysToKeep' => -1,
            'keepChangedFilesOnly' => false,
            'compress' => false,
            'gzip' => '/custom-gzip',
            'container' => 'database-1',
            'dbUser' => 'backup',
        ], $values);
        $this->assertSame([], $messages);
    }

    public function testExplicitNullSettingsAreReturnedForOverrides(): void
    {
        [$values, $messages] = getItemConfigValuesFromArray([
            'backupsPath' => null,
            'compress' => null,
            'gzip' => null,
            'mysqldump' => null,
            'container' => null,
            'dbUser' => null,
            'dbPassword' => null,
        ], 'mysql');

        $this->assertSame([
            'backupsPath' => null,
            'compress' => null,
            'gzip' => null,
            'mysqldump' => null,
            'container' => null,
            'dbUser' => null,
            'dbPassword' => null,
        ], $values);
        $this->assertSame([], $messages);

        [$values, $messages] = getItemConfigValuesFromArray([
            'backupsPath' => null,
            'compress' => null,
            'gzip' => null,
            'tar' => null,
        ], 'files');
        $this->assertSame([
            'backupsPath' => null,
            'compress' => null,
            'gzip' => null,
            'tar' => null,
        ], $values);
        $this->assertSame([], $messages);

        [$values, $messages] = getItemConfigValuesFromArray(['container' => ''], 'mysql');
        $this->assertSame([], $values);
        $this->assertSame([], $messages);
    }

    public function testAbsentSettingsAndFilesSpecificSettingsAreHandled(): void
    {
        [$values, $messages] = getItemConfigValuesFromArray([], 'backup');
        $this->assertSame([], $values);
        $this->assertSame([], $messages);

        [$values, $messages] = getItemConfigValuesFromArray([
            'tar' => '/custom-tar',
            'path' => '/source',
        ], 'files');
        $this->assertSame(['tar' => '/custom-tar', 'path' => '/source'], $values);
        $this->assertSame([], $messages);
    }

    public function testInvalidTypesAndUnsafeTypeSpecificSettingsAreReported(): void
    {
        [$values, $messages] = getItemConfigValuesFromArray([
            'daysToKeep' => '14',
            'gzip' => [],
            'container' => 'invalid container',
            'dbName' => "database\0name",
        ], 'mysql');

        $this->assertSame([
            'container' => 'invalid container',
            'dbName' => "database\0name",
        ], $values);
        $this->assertSame([
            "'daysToKeep' should be an integer",
            "'gzip' should be a string",
            "'dbName' must not contain NUL",
            "'container' must be a valid Docker container identifier",
        ], array_map(static fn (ConfigCheckMessage $message): string => $message->message, $messages));
    }
}