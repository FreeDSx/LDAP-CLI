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

/**
 * Which server to use and how to encrypt the connection, as far as one source says.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ServerValues
{
    public function __construct(
        public ?string $uri = null,
        public bool $useStartTls = false,
        public ?string $caFile = null,
    ) {}
}
