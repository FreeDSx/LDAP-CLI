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

use FreeDSx\LdapCli\Exception\RuntimeException;

use function getcwd;
use function preg_match;
use function str_starts_with;

use const DIRECTORY_SEPARATOR;
use const PHP_OS_FAMILY;

/**
 * Makes a file path work from any directory.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class AbsolutePath
{
    private const WINDOWS_PATTERN = '~^([a-z]:[\\\\/]|[\\\\/]{2})~i';

    /**
     * Keeps symlinks, as a renewed certificate is often a symlink to a new file.
     *
     * @throws RuntimeException
     */
    public static function of(string $path): string
    {
        if (self::isAbsolute($path)) {
            return $path;
        }

        $directory = getcwd();
        if ($directory === false) {
            throw new RuntimeException('The current directory cannot be read. Give the full path of each file.');
        }

        return $directory . DIRECTORY_SEPARATOR . $path;
    }

    public static function isAbsolute(string $path): bool
    {
        return PHP_OS_FAMILY === 'Windows'
            ? preg_match(
                self::WINDOWS_PATTERN,
                $path,
            ) === 1
            : str_starts_with(
                $path,
                '/',
            );
    }
}
