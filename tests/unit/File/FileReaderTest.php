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

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\FileReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;

use function file_get_contents;

final class FileReaderTest extends TestCase
{
    public function test_it_should_read_a_whole_file(): void
    {
        self::assertSame(
            file_get_contents(__FILE__),
            FileReader::read(
                __FILE__,
                'LDIF',
            ),
        );
    }

    #[DataProvider('utf16Provider')]
    public function test_it_should_refuse_text_in_utf16(string $contents): void
    {
        $directory = TemporaryDirectory::create();
        $path = $directory->write(
            'password',
            $contents,
        );
        $this->expectExceptionObject(new InvalidInputException(
            'The password file is encoded as UTF-16. Save it as UTF-8.',
        ));

        try {
            FileReader::readText(
                $path,
                'password file',
            );
        } finally {
            $directory->remove();
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function utf16Provider(): iterable
    {
        yield 'little endian' => ["\xFF\xFEs\0"];
        yield 'big endian' => ["\xFE\xFF\0s"];
    }

    #[DataProvider('unreadableProvider')]
    public function test_it_should_say_what_cannot_be_read(string $path): void
    {
        $this->expectExceptionObject(new InvalidInputException('The LDIF cannot be read.'));

        FileReader::read(
            $path,
            'LDIF',
        );
    }

    #[DataProvider('unreadableProvider')]
    public function test_it_should_check_that_a_file_can_be_read(string $path): void
    {
        FileReader::assertReadable(
            __FILE__,
            'CA certificate file',
        );

        $this->expectExceptionObject(new InvalidInputException('The CA certificate file cannot be read.'));

        FileReader::assertReadable(
            $path,
            'CA certificate file',
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableProvider(): iterable
    {
        yield 'no name' => [''];
        yield 'a directory' => [__DIR__];
        yield 'a missing file' => [__DIR__ . '/missing.ldif'];
    }
}
