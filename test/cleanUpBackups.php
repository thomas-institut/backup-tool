<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class cleanUpBackups extends TestCase
{
    public function testDeletesOnlyNamesMatchingLiteralPrefixInShellSpecialPath(): void
    {
        $backupDirectory = sys_get_temp_dir() . "/backup-tool backups ' [glob]*" . bin2hex(random_bytes(5));
        mkdir($backupDirectory);
        $literalMatch = $backupDirectory . '/backup[1]-old.sql.gz';
        $globOnlyMatch = $backupDirectory . '/backup1-old.sql.gz';
        file_put_contents($literalMatch, 'old backup');
        file_put_contents($globOnlyMatch, 'other backup');
        touch($literalMatch, time() - 3 * 86400);
        touch($globOnlyMatch, time() - 3 * 86400);

        try {
            $params = new RunParameters();
            $params->silent = true;

            $this->assertTrue(cleanUpBackups($backupDirectory, 'backup[1]', 1, $params));

            $this->assertFileDoesNotExist($literalMatch);
            $this->assertFileExists($globOnlyMatch);
        } finally {
            if (file_exists($literalMatch)) {
                unlink($literalMatch);
            }
            if (file_exists($globOnlyMatch)) {
                unlink($globOnlyMatch);
            }
            rmdir($backupDirectory);
        }
    }

    public function testCommandFailureReturnsFalse(): void
    {
        $params = new RunParameters();
        $params->silent = true;

        $this->assertFalse(cleanUpBackups('/path/that/does/not/exist', 'backup', 1, $params));
    }
}