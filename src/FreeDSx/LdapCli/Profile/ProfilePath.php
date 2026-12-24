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

use function str_starts_with;

use const PHP_OS_FAMILY;

/**
 * Finds where the user keeps their profiles.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ProfilePath
{
    private const FILE = 'freedsx-ldap/config.json';

    /**
     * @param array<string, string> $environment
     */
    public function __construct(
        private array $environment,
        private bool $isWindows = PHP_OS_FAMILY === 'Windows',
    ) {}

    public function find(): ?string
    {
        $directory = $this->isWindows
            ? $this->environment['APPDATA'] ?? ''
            : $this->configDirectory();

        return $directory === ''
            ? null
            : "$directory/" . self::FILE;
    }

    private function configDirectory(): string
    {
        $config = $this->environment['XDG_CONFIG_HOME'] ?? '';
        if (str_starts_with($config, '/')) {
            return $config;
        }

        $home = $this->environment['HOME'] ?? '';
        if (str_starts_with($home, '/')) {
            return "$home/.config";
        }

        return '';
    }
}
