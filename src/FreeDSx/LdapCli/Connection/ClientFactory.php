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

use FreeDSx\Ldap\ClientOptions;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Connection\Server\ServerTarget;

use function trim;

/**
 * Builds a client for a server, without connecting.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class ClientFactory
{
    public function create(ServerTarget $target): LdapClient
    {
        $server = $target->server;
        $options = (new ClientOptions())
            ->setServers([$server->address])
            ->setUseSsl($server->isSsl)
            ->setSslCaCert($target->caFile)
            // A certificate names an IPv6 address without its brackets.
            ->setSslPeerName($server->isSocket ? null : trim($server->address, '[]'));

        return new LdapClient(
            $server->isSocket
                ? $options->setTransport('unix')
                : $options->setPort($server->port),
        );
    }
}
