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
 * Who to bind as and where the password is, as far as one source says.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class CredentialValues
{
    public function __construct(
        public ?string $bindDn = null,
        public ?string $passwordFile = null,
        #[SensitiveParameter]
        public ?string $password = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->bindDn === null
            && $this->passwordFile === null
            && $this->password === null;
    }
}
