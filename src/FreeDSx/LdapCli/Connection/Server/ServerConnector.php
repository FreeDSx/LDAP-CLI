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

use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Connection\BindCredentials;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\ConnectionSettings;
use FreeDSx\LdapCli\Exception\ConnectFailedException;
use Throwable;

/**
 * Connects to a server, encrypting before it binds.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ServerConnector
{
    public function __construct(private ClientFactory $clients) {}

    /**
     * @throws ConnectFailedException
     */
    public function connect(ConnectionSettings $settings): LdapClient
    {
        $client = $this->clients->create($settings->target);

        try {
            if ($settings->target->useStartTls) {
                $client->startTls();
            }
            $this->bind(
                $client,
                $settings->credentials,
            );
        } catch (Throwable $e) {
            $client->close();

            throw new ConnectFailedException(
                $settings->target->server,
                $e,
                isAnonymous: $settings->credentials === null,
            );
        }

        return $client;
    }

    private function bind(
        LdapClient $client,
        ?BindCredentials $credentials,
    ): void {
        if ($credentials === null) {
            // The client connects on its first request, which must not be a write.
            $client->sendAndReceive(Operations::bindAnonymously());

            return;
        }

        $client->bind(
            $credentials->dn,
            $credentials->password,
        );
    }
}
