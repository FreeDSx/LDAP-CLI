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

namespace FreeDSx\LdapCli\Connection;

use SensitiveParameter;

/**
 * The DN and password of a simple bind.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class BindCredentials
{
    public function __construct(
        public string $dn,
        #[SensitiveParameter]
        public string $password,
    ) {}
}
