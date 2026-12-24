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

namespace FreeDSx\LdapCli\Connection\Settings\Source;

use SensitiveParameter;

/**
 * Reads the connection settings from environment variables.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class EnvironmentSource
{
    public const URI = 'FREEDSX_LDAP_URI';

    public const PROFILE = 'FREEDSX_LDAP_PROFILE';

    public const BIND_DN = 'FREEDSX_LDAP_BIND_DN';

    public const PASSWORD = 'FREEDSX_LDAP_PASSWORD';

    /**
     * @param array<string, string> $environment
     */
    public function __construct(
        #[SensitiveParameter]
        private array $environment,
    ) {}

    public function read(): ConnectionValues
    {
        return new ConnectionValues(
            new ServerValues($this->value(self::URI)),
            new CredentialValues(
                bindDn: $this->value(self::BIND_DN),
                password: $this->value(self::PASSWORD),
            ),
            profile: $this->value(self::PROFILE),
        );
    }

    private function value(string $name): ?string
    {
        $value = $this->environment[$name] ?? '';

        return $value === ''
            ? null
            : $value;
    }
}
