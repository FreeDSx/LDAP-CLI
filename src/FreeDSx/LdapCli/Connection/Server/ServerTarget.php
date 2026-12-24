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

use FreeDSx\LdapCli\Exception\InvalidInputException;

/**
 * A server and how its connection is encrypted.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ServerTarget
{
    /**
     * @throws InvalidInputException
     */
    public function __construct(
        public ServerUri $server,
        public bool $useStartTls = false,
        public ?string $caFile = null,
    ) {
        if ($useStartTls && ($server->isSsl || $server->isSocket)) {
            throw new InvalidInputException('StartTLS (--starttls) is only for an ldap:// server.');
        }
        if ($caFile !== null && !$this->isEncrypted()) {
            throw new InvalidInputException(
                'A CA certificate (--ca-file) needs an encrypted connection. Use ldaps:// or --starttls.',
            );
        }
    }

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
