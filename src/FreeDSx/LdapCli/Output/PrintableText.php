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

namespace FreeDSx\LdapCli\Output;

use function bin2hex;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function strtoupper;

/**
 * Makes text from a server or a file safe to print on one line.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class PrintableText
{
    /**
     * Includes the line separators and the marks that change the direction of text.
     */
    private const CONTROL_CHARACTERS = '/[\p{Cc}\p{Zl}\p{Zp}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    private const NOT_PRINTABLE_ASCII = '/[^\x20-\x7E]/';

    /**
     * Writes control characters as RFC 4514 hex pairs, such as "\0A" for a line break.
     */
    public static function escape(string $text): string
    {
        $isUtf8 = preg_match(
            '//u',
            $text,
        ) === 1;

        return (string) preg_replace_callback(
            $isUtf8
                ? self::CONTROL_CHARACTERS
                : self::NOT_PRINTABLE_ASCII,
            static fn(array $matches): string => (string) preg_replace(
                '/../',
                '\\\\$0',
                strtoupper(bin2hex($matches[0])),
            ),
            $text,
        );
    }
}
