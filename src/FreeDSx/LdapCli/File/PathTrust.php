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
use FreeDSx\LdapCli\Exception\RuntimeException;

use function fileowner;
use function fileperms;
use function fstat;
use function function_exists;
use function is_executable;
use function posix_geteuid;
use function sprintf;
use function tmpfile;

use const PHP_OS_FAMILY;

/**
 * Knows which users can read or change a path, trusting only its user and root.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class PathTrust
{
    private const ROOT = 0;

    private const WRITABLE_BY_OTHERS = 0022;

    private const READABLE_BY_OTHERS = 0044;

    public function __construct(private ?int $userId = null) {}

    /**
     * @throws InvalidInputException
     * @throws RuntimeException
     */
    public function assertTrusted(string $path): void
    {
        $this->assertOwner($path);
        if (!$this->hasFileModes() || (fileperms($path) & self::WRITABLE_BY_OTHERS) === 0) {
            return;
        }

        throw new InvalidInputException(sprintf(
            'Other users can change %s and it is not trusted. Remove their access with chmod go-w.',
            $path,
        ));
    }

    /**
     * @throws InvalidInputException
     * @throws RuntimeException
     */
    public function assertOwner(string $path): void
    {
        if (!$this->hasFileModes()) {
            return;
        }

        $owner = fileowner($path);
        if ($owner === self::ROOT || $owner === ($this->userId ?? $this->currentUserId())) {
            return;
        }

        throw new InvalidInputException(sprintf(
            '%s belongs to another user and is not trusted. Run the command as that user or use another directory.',
            $path,
        ));
    }

    public function isReadableByOthers(string $path): bool
    {
        return $this->hasFileModes()
            && (fileperms($path) & self::READABLE_BY_OTHERS) !== 0;
    }

    public function canEnter(string $directory): bool
    {
        return !$this->hasFileModes()
            || is_executable($directory);
    }

    private function hasFileModes(): bool
    {
        return PHP_OS_FAMILY !== 'Windows';
    }

    private function currentUserId(): int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }

        // Without the posix extension, the owner of a new file is the only reliable answer.
        $file = tmpfile();
        $status = $file === false
            ? false
            : fstat($file);
        if ($status === false) {
            throw new RuntimeException('The current user cannot be determined. Install the posix extension of PHP.');
        }

        return $status['uid'];
    }
}
