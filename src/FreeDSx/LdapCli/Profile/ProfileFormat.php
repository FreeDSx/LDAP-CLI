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

use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\AbsolutePath;

use function array_diff;
use function array_filter;
use function array_keys;
use function implode;
use function is_array;
use function is_bool;
use function is_string;
use function sprintf;

/**
 * Turns a profile into the settings of the config file and back.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class ProfileFormat
{
    private const URI = 'uri';

    private const START_TLS = 'startTls';

    private const CA_FILE = 'caFile';

    private const BIND_DN = 'bindDn';

    private const PASSWORD_FILE = 'passwordFile';

    private const BASE_DN = 'baseDn';

    private const USERS_PATH = 'usersPath';

    private const GROUPS_PATH = 'groupsPath';

    private const SETTINGS = [
        self::URI,
        self::START_TLS,
        self::CA_FILE,
        self::BIND_DN,
        self::PASSWORD_FILE,
        self::BASE_DN,
        self::USERS_PATH,
        self::GROUPS_PATH,
    ];

    /**
     * @return array<string, string|true>
     */
    public function toSettings(Profile $profile): array
    {
        return array_filter(
            [
                self::URI => $profile->target->server->uri,
                self::START_TLS => $profile->target->useStartTls,
                self::CA_FILE => $profile->target->caFile,
                self::BIND_DN => $profile->bindDn,
                self::PASSWORD_FILE => $profile->passwordFile,
                self::BASE_DN => $profile->layout->baseDn,
                self::USERS_PATH => $profile->layout->usersPath,
                self::GROUPS_PATH => $profile->layout->groupsPath,
            ],
            static fn(string|bool|null $value): bool => $value !== null && $value !== false,
        );
    }

    /**
     * @throws InvalidInputException
     */
    public function toProfile(
        string $name,
        mixed $settings,
    ): Profile {
        try {
            return $this->parse(
                $name,
                $settings,
            );
        } catch (InvalidInputException $e) {
            throw new InvalidInputException(
                sprintf(
                    'The profile "%s" cannot be used. %s',
                    $name,
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }
    }

    private function parse(
        string $name,
        mixed $settings,
    ): Profile {
        if (!is_array($settings)) {
            throw new InvalidInputException('Its settings are not a JSON object.');
        }
        $this->assertKnown($settings);

        return new Profile(
            $name,
            $this->target($settings),
            $this->text(
                self::BIND_DN,
                $settings[self::BIND_DN] ?? null,
            ),
            $this->file(
                self::PASSWORD_FILE,
                $settings[self::PASSWORD_FILE] ?? null,
            ),
            new DirectoryLayout(
                $this->text(
                    self::BASE_DN,
                    $settings[self::BASE_DN] ?? null,
                ),
                $this->text(
                    self::USERS_PATH,
                    $settings[self::USERS_PATH] ?? null,
                ),
                $this->text(
                    self::GROUPS_PATH,
                    $settings[self::GROUPS_PATH] ?? null,
                ),
            ),
        );
    }

    /**
     * @param array<mixed> $settings
     */
    private function assertKnown(array $settings): void
    {
        $unknown = array_diff(
            array_keys($settings),
            self::SETTINGS,
        );
        if ($unknown === []) {
            return;
        }

        throw new InvalidInputException(sprintf(
            'It has settings this version does not know: %s.',
            implode(
                ', ',
                $unknown,
            ),
        ));
    }

    /**
     * @param array<mixed> $settings
     */
    private function target(array $settings): ServerTarget
    {
        $uri = $this->text(
            self::URI,
            $settings[self::URI] ?? null,
        );
        if ($uri === null) {
            throw new InvalidInputException('It has no uri.');
        }
        $useStartTls = $settings[self::START_TLS] ?? false;
        if (!is_bool($useStartTls)) {
            throw new InvalidInputException('Its startTls must be true or false.');
        }

        return new ServerTarget(
            ServerUri::parse($uri),
            $useStartTls,
            $this->file(
                self::CA_FILE,
                $settings[self::CA_FILE] ?? null,
            ),
        );
    }

    private function text(
        string $key,
        mixed $value,
    ): ?string {
        if ($value !== null && (!is_string($value) || $value === '')) {
            throw new InvalidInputException("Its $key must be text and not empty.");
        }

        return $value;
    }

    private function file(
        string $key,
        mixed $value,
    ): ?string {
        $path = $this->text(
            $key,
            $value,
        );
        if ($path !== null && !AbsolutePath::isAbsolute($path)) {
            throw new InvalidInputException("Its $key must be a full path.");
        }

        return $path;
    }
}
