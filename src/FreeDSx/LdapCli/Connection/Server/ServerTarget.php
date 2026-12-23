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

namespace FreeDSx\LdapCli\Connection\Server;

/**
 * A server and how its connection is encrypted.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ServerTarget
{
    public function __construct(
        public ServerUri $server,
        public bool $useStartTls = false,
        public ?string $caFile = null,
    ) {}

    public function isEncrypted(): bool
    {
        return $this->server->isSsl
            || $this->useStartTls;
    }

    public function isPrivate(): bool
    {
        return $this->isEncrypted()
            || $this->server->isSocket;
    }
}
