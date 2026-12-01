<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class processMysqlItem extends TestCase
{
    public function testDryRunShellQuotesMysqlArgumentsAndOutputPath(): void
    {
        $config = new MysqlItemConfig();
        $config->name = 'database';
        $config->backupsPath = "/backups with spaces/'quoted'";
        $config->daysToKeep = -1;
        $config->compress = true;
        $config->gzip = '/tools/gzip client';
        $config->mysqldump = '/tools/mysql client/mysqldump';
        $config->dbName = '--database; touch /tmp/should-not-exist';
        $config->dbUser = "backup user'1";
        $config->dbPassword = "p'ass \$HOME";

        $params = new RunParameters();
        $params->dryRun = true;

        ob_start();
        processMysqlItem($config, '2026-12-01-100200', $params);
        $output = ob_get_clean();

        $expectedCommand = sprintf(
            'MYSQL_PWD=%s %s -u %s -- %s | %s -c >%s',
            escapeshellarg("p'ass \$HOME"),
            escapeshellarg('/tools/mysql client/mysqldump'),
            escapeshellarg("backup user'1"),
            escapeshellarg('--database; touch /tmp/should-not-exist'),
            escapeshellarg('/tools/gzip client'),
            escapeshellarg("/backups with spaces/'quoted'/database-2026-12-01-100200.sql.gz")
        );

        $this->assertIsString($output);
        $this->assertStringContainsString("[$expectedCommand]", $output);
    }

    public function testDryRunQuotesDockerContainerCommand(): void
    {
        $config = new MysqlItemConfig();
        $config->name = 'database';
        $config->backupsPath = '/tmp/backups';
        $config->compress = false;
        $config->mysqldump = '/usr/bin/mysqldump';
        $config->container = 'database-container';
        $config->dbName = 'application';
        $config->dbUser = 'backup';
        $config->dbPassword = 'secret';

        $params = new RunParameters();
        $params->dryRun = true;

        ob_start();
        processMysqlItem($config, '2026-12-01-100200', $params);
        $output = ob_get_clean();

        $expectedCommand = sprintf(
            'MYSQL_PWD=%s docker exec -e MYSQL_PWD %s %s -u %s -- %s >%s',
            escapeshellarg('secret'),
            escapeshellarg('database-container'),
            escapeshellarg('/usr/bin/mysqldump'),
            escapeshellarg('backup'),
            escapeshellarg('application'),
            escapeshellarg('/tmp/backups/database-2026-12-01-100200.sql')
        );

        $this->assertIsString($output);
        $this->assertStringContainsString("[$expectedCommand]", $output);
    }
}