<?php

declare(strict_types=1);

/**
 * This file is part of the FreeDSx LDAP CLI package.
 *
 * (c) Chad Sikorra <Chad.Sikorra@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Tests\Unit\FreeDSx\LdapCli\File;

use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\File\FileWriter;
use PHPUnit\Framework\TestCase;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;

use function file_get_contents;
use function fileperms;
use function scandir;
use function umask;

use const PHP_OS_FAMILY;

final class FileWriterTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function test_it_should_replace_the_contents_and_leave_no_other_file(): void
    {
        $file = $this->directory->write(
            'file',
            'first contents',
        );

        FileWriter::replace(
            $file,
            'second',
            'file',
        );

        self::assertSame(
            'second',
            file_get_contents($file),
        );
        $this->assertDirectoryHolds('file');
    }

    public function test_it_should_keep_the_file_private_whatever_the_umask(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Windows has no file modes.');
        }

        $file = "{$this->directory->path}/file";
        $umask = umask(0);
        try {
            FileWriter::replace(
                $file,
                'contents',
                'file',
            );

            self::assertSame(
                0,
                umask(),
            );
        } finally {
            umask($umask);
        }

        self::assertSame(
            0600,
            fileperms($file) & 0777,
        );
    }

    public function test_it_should_leave_no_other_file_when_it_cannot_write(): void
    {
        $this->directory->write(
            'directory/file',
            '',
        );

        try {
            FileWriter::replace(
                "{$this->directory->path}/directory",
                'contents',
                'LDIF',
            );
            self::fail('The directory was replaced.');
        } catch (RuntimeException $e) {
            self::assertSame(
                'The LDIF cannot be written.',
                $e->getMessage(),
            );
        }

        $this->assertDirectoryHolds('directory');
    }

    private function assertDirectoryHolds(string $name): void
    {
        self::assertSame(
            [
                '.',
                '..',
                $name,
            ],
            scandir($this->directory->path),
        );
    }
}
