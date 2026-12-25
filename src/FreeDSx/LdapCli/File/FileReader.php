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

namespace FreeDSx\LdapCli\File;

use FreeDSx\LdapCli\Exception\InvalidInputException;

use function file_get_contents;
use function is_dir;
use function is_readable;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Reads the files the user names, saying which one cannot be read.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class FileReader
{
    private const STANDARD_INPUT = '-';

    private const UTF8_MARK = "\u{FEFF}";

    private const UTF16_MARKS = [
        "\xFF\xFE",
        "\xFE\xFF",
    ];

    /**
     * @throws InvalidInputException
     */
    public static function read(
        string $path,
        string $description,
    ): string {
        $contents = $path === '' || is_dir($path)
            ? false
            : @file_get_contents($path);
        if ($contents === false) {
            self::fail($description);
        }

        return $contents;
    }

    /**
     * Leaves out the byte order mark that some editors write first.
     *
     * @throws InvalidInputException
     */
    public static function readText(
        string $path,
        string $description,
    ): string {
        $text = self::read(
            $path,
            $description,
        );
        foreach (self::UTF16_MARKS as $mark) {
            if (str_starts_with($text, $mark)) {
                throw new InvalidInputException("The $description is encoded as UTF-16. Save it as UTF-8.");
            }
        }

        return str_starts_with($text, self::UTF8_MARK)
            ? substr(
                $text,
                strlen(self::UTF8_MARK),
            )
            : $text;
    }

    /**
     * Reads standard input when the path is "-".
     *
     * @throws InvalidInputException
     */
    public static function readTextOrInput(
        string $path,
        string $description,
    ): string {
        return self::readText(
            $path === self::STANDARD_INPUT
                ? 'php://stdin'
                : $path,
            $description,
        );
    }

    /**
     * @throws InvalidInputException
     */
    public static function assertReadable(
        string $path,
        string $description,
    ): void {
        if (is_dir($path) || !is_readable($path)) {
            self::fail($description);
        }
    }

    private static function fail(string $description): never
    {
        throw new InvalidInputException("The $description cannot be read.");
    }
}
