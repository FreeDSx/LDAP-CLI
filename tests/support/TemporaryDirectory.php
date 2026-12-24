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

namespace Tests\Support\FreeDSx\LdapCli;

use function bin2hex;
use function dirname;
use function file_put_contents;
use function is_dir;
use function is_link;
use function mkdir;
use function random_bytes;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function unlink;

/**
 * A new directory for one test.
 */
final class TemporaryDirectory
{
    private function __construct(public readonly string $path) {}

    public static function create(): self
    {
        $path = sys_get_temp_dir() . '/ldap-cli-' . bin2hex(random_bytes(6));
        mkdir(
            $path,
            0700,
        );

        return new self($path);
    }

    public function write(
        string $file,
        string $contents,
    ): string {
        $path = "$this->path/$file";
        if (!is_dir(dirname($path))) {
            mkdir(
                dirname($path),
                0700,
                true,
            );
        }
        file_put_contents(
            $path,
            $contents,
        );

        return $path;
    }

    public function remove(): void
    {
        $this->delete($this->path);
    }

    private function delete(string $path): void
    {
        if (is_link($path) || !is_dir($path)) {
            unlink($path);

            return;
        }

        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $this->delete("$path/$name");
        }
        rmdir($path);
    }
}
