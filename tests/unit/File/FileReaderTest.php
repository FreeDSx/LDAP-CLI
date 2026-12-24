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
