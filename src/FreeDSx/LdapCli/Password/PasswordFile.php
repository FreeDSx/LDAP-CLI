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

namespace FreeDSx\LdapCli\Password;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\FileReader;

use function preg_replace;

/**
 * Reads a password from a file, without what an editor adds around it.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class PasswordFile
{
    /**
     * @throws InvalidInputException
     */
    public static function read(
        string $path,
        string $description,
    ): string {
        return (string) preg_replace(
            '/\r?\n\z/',
            '',
            FileReader::readText(
                $path,
                $description,
            ),
        );
    }
}
