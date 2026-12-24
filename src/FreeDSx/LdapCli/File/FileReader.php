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

/**
 * Reads the files the user names, saying which one cannot be read.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class FileReader
{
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
