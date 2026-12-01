<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class resolveExecutable extends TestCase
{
    public function testResolvesAbsoluteRelativeAndPathSearchedExecutables(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-executable-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $executable = $directory . '/tool';
        file_put_contents($executable, "#!/bin/sh\nexit 0\n");
        chmod($executable, 0755);
        $originalDirectory = getcwd();
        $this->assertIsString($originalDirectory);

        try {
            $this->assertSame(realpath($executable), resolveExecutable($executable));
            $this->assertSame(realpath($executable), resolveExecutable('tool', $directory));

            chdir($directory);
            $this->assertSame(realpath($executable), resolveExecutable('./tool'));
        } finally {
            chdir($originalDirectory);
            unlink($executable);
            rmdir($directory);
        }
    }

    public function testRejectsMissingNonExecutableAndNulPaths(): void
    {
        $directory = sys_get_temp_dir() . '/backup-tool-non-executable-' . bin2hex(random_bytes(5));
        mkdir($directory);
        $notExecutable = $directory . '/not-executable';
        file_put_contents($notExecutable, 'not executable');
        chmod($notExecutable, 0644);

        try {
            $this->assertNull(resolveExecutable($directory . '/missing'));
            $this->assertNull(resolveExecutable($notExecutable));
            $this->assertNull(resolveExecutable("bad\0path"));
            $this->assertNull(resolveExecutable('missing', $directory));
        } finally {
            unlink($notExecutable);
            rmdir($directory);
        }
    }
}