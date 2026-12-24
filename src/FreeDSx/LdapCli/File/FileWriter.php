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

use function bin2hex;
use function file_put_contents;
use function random_bytes;
use function rename;
use function strlen;
use function umask;
use function unlink;

/**
 * Writes files that only their owner can read, whole or not at all.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class FileWriter
{
    private const PRIVATE_UMASK = 0077;

    /**
     * @throws RuntimeException
     */
    public static function replace(
        string $path,
        string $contents,
        string $description,
    ): void {
        $temporary = "$path." . bin2hex(random_bytes(6));
        $umask = umask(self::PRIVATE_UMASK);
        $written = @file_put_contents(
            $temporary,
            $contents,
        );
        umask($umask);
        if ($written === strlen($contents) && @rename($temporary, $path)) {
            return;
        }

        @unlink($temporary);

        throw new RuntimeException("The $description cannot be written.");
    }
}
