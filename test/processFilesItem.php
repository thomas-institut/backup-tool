<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class processFilesItem extends TestCase
{
    public function testCreatesArchiveFromPathsWithShellSpecialCharactersAndRelativeDestination(): void
    {
        $testDirectory = sys_get_temp_dir() . "/backup-tool test '" . bin2hex(random_bytes(5));
        $sourceDirectory = $testDirectory . "/source ' [glob]*";
        $backupDirectory = $testDirectory . "/backups ' [glob]*";
        $originalDirectory = getcwd();
        $this->assertNotFalse($originalDirectory);

        mkdir($sourceDirectory, 0777, true);
        mkdir($backupDirectory, 0777, true);
        file_put_contents($sourceDirectory . "/file ' [glob]*.txt", 'archive contents');

        try {
            chdir($testDirectory);

            $config = new FilesItemConfig();
            $config->name = 'source-files';
            $config->backupsPath = basename($backupDirectory);
            $config->daysToKeep = -1;
            $config->compress = true;
            $config->gzip = '/usr/bin/gzip';
            $config->tar = '/usr/bin/tar';
            $config->path = $sourceDirectory;

            $params = new RunParameters();
            $params->silent = true;

            processFilesItem($config, '2026-12-01-100200', $params);

            $archivePath = $backupDirectory . '/source-files-2026-12-01-100200.tar.gz';
            $this->assertFileExists($archivePath);
            $archiveContents = [];
            exec(escapeshellarg('/usr/bin/tar') . ' -tzf ' . escapeshellarg($archivePath), $archiveContents, $exitCode);

            $this->assertSame(0, $exitCode);
            $this->assertCount(2, $archiveContents);
            $this->assertContains(substr((string) realpath($sourceDirectory), 1) . "/file ' [glob]*.txt", $archiveContents);
        } finally {
            chdir($originalDirectory);
            $directoryIterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($directoryIterator as $fileInfo) {
                if ($fileInfo->isDir()) {
                    rmdir($fileInfo->getPathname());
                } else {
                    unlink($fileInfo->getPathname());
                }
            }
            rmdir($testDirectory);
        }
    }
}