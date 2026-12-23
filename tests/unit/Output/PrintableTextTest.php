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

namespace Tests\Unit\FreeDSx\LdapCli\Output;

use FreeDSx\LdapCli\Output\PrintableText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PrintableTextTest extends TestCase
{
    #[DataProvider('textProvider')]
    public function test_it_should_escape_what_a_terminal_would_act_on(
        string $text,
        string $expected,
    ): void {
        self::assertSame(
            $expected,
            PrintableText::escape($text),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textProvider(): iterable
    {
        yield 'printable text' => [
            'cn=Zoë,dc=example,dc=com',
            'cn=Zoë,dc=example,dc=com',
        ];
        yield 'a line break and a color' => [
            "cn=a\r\n\e[31mb",
            'cn=a\0D\0A\1B[31mb',
        ];
        yield 'a multibyte control character' => [
            "a\u{9B}b",
            'a\C2\9Bb',
        ];
        yield 'a change of text direction' => [
            "a\u{202E}b",
            'a\E2\80\AEb',
        ];
        yield 'bytes that are not UTF-8' => [
            "a\x9Bb",
            'a\9Bb',
        ];
    }
}
