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

namespace FreeDSx\LdapCli\Profile;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\File\AbsolutePath;
use FreeDSx\LdapCli\File\FileReader;
use FreeDSx\LdapCli\File\FileWriter;
use FreeDSx\LdapCli\File\PathTrust;

use function dirname;
use function file_exists;
use function is_dir;
use function is_link;
use function mkdir;
use function readlink;
use function realpath;

/**
 * The config file, which is only used when no one else could have changed it.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ProfileFile
{
    private const DIRECTORY_MODE = 0700;

    public function __construct(
        public ?string $path,
        private PathTrust $trust,
    ) {}

    /**
     * @throws InvalidInputException
     * @throws RuntimeException
     */
    public function read(): ?string
    {
        if ($this->path === null) {
            return null;
        }
        if (!$this->trust->canEnter($this->nearestDirectory($this->path))) {
            throw new InvalidInputException("The config file $this->path cannot be read.");
        }
        if (!file_exists($this->path)) {
            return null;
        }

        $this->trust->assertTrusted(dirname($this->path));
        $this->trust->assertTrusted(dirname($this->target($this->path)));
        $this->trust->assertTrusted($this->path);

        return FileReader::read(
            $this->path,
            "config file $this->path",
        );
    }

    /**
     * @throws InvalidInputException
     * @throws RuntimeException
     */
    public function write(string $contents): void
    {
        if ($this->path === null) {
            throw new InvalidInputException('There is nowhere to save profiles. Set HOME, or APPDATA on Windows.');
        }

        $target = $this->target($this->path);
        $directory = dirname($target);
        $this->trust->assertOwner($this->nearestDirectory($target));
        if (!is_dir($directory) && !@mkdir($directory, self::DIRECTORY_MODE, true)) {
            throw new RuntimeException("The config file $this->path cannot be written.");
        }

        $this->trust->assertTrusted($directory);
        FileWriter::replace(
            $target,
            $contents,
            "config file $this->path",
        );
    }

    /**
     * Follows a symlink to keep it in place when the file is replaced.
     */
    private function target(string $path): string
    {
        $target = realpath($path);
        if ($target !== false) {
            return $target;
        }

        $link = is_link($path)
            ? readlink($path)
            : false;
        if ($link === false) {
            return $path;
        }

        return AbsolutePath::isAbsolute($link)
            ? $link
            : dirname($path) . "/$link";
    }

    private function nearestDirectory(string $path): string
    {
        do {
            $path = dirname($path);
        } while (!is_dir($path) && $path !== dirname($path));

        return $path;
    }
}
