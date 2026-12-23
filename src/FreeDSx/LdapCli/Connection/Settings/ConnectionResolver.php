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

namespace FreeDSx\LdapCli\Connection\Settings;

use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Connection\Settings\Source\ConnectionValues;
use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Exception\InvalidInputException;

/**
 * Chooses the server, then only the credentials that belong to it.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class ConnectionResolver
{
    /**
     * @throws InvalidInputException
     */
    public function resolve(
        ConnectionValues $options,
        ConnectionValues $environment,
    ): ResolvedConnection {
        $uri = $options->uri
            ?? $environment->uri
            ?? throw new InvalidInputException('No server was given. Use --uri or FREEDSX_LDAP_URI.');
        $target = new ServerTarget(
            ServerUri::parse($uri),
            $options->useStartTls,
            $options->caFile,
        );
        $this->assertOptionsFitServer($target);
        if ($options->allowCleartext && $target->isPrivate()) {
            throw new InvalidInputException('The --allow-cleartext option is only for an unencrypted ldap:// connection.');
        }

        $isOtherServer = $environment->uri !== null
            && $environment->uri !== $uri;
        $credentials = $this->credentials(
            $options->credentials,
            $isOtherServer
                ? new CredentialValues()
                : $environment->credentials,
        );

        return new ResolvedConnection(
            $target,
            $credentials,
            $isOtherServer
                ? $this->otherServerNote($environment->credentials)
                : $this->otherDnNote(
                    $options->credentials,
                    $environment->credentials,
                ),
        );
    }

    private function credentials(
        CredentialValues $options,
        CredentialValues $environment,
    ): CredentialValues {
        $bindDn = $options->bindDn ?? $environment->bindDn;
        if ($bindDn === null && $options->passwordFile !== null) {
            throw new InvalidInputException('The --password-file option needs a DN to bind as. Use --bind-dn.');
        }
        if ($bindDn === null) {
            return new CredentialValues();
        }

        if ($options->passwordFile !== null || $this->isOtherDn($options, $environment)) {
            return new CredentialValues(
                $bindDn,
                $options->passwordFile,
            );
        }

        return new CredentialValues(
            $bindDn,
            password: $environment->password,
        );
    }

    private function assertOptionsFitServer(ServerTarget $target): void
    {
        if ($target->useStartTls && ($target->server->isSsl || $target->server->isSocket)) {
            throw new InvalidInputException('The --starttls option is only for an ldap:// server.');
        }
        if ($target->caFile !== null && !$target->isEncrypted()) {
            throw new InvalidInputException('The --ca-file option needs an encrypted connection. Use ldaps:// or --starttls.');
        }
    }

    private function isOtherDn(
        CredentialValues $options,
        CredentialValues $environment,
    ): bool {
        return $options->bindDn !== null
            && $environment->bindDn !== null
            && $options->bindDn !== $environment->bindDn;
    }

    private function otherServerNote(CredentialValues $environment): ?string
    {
        return $environment->isEmpty()
            ? null
            : 'Ignoring the bind DN and password in the environment. FREEDSX_LDAP_URI names another server.';
    }

    private function otherDnNote(
        CredentialValues $options,
        CredentialValues $environment,
    ): ?string {
        if ($environment->password === null || $options->passwordFile !== null) {
            return null;
        }

        return $this->isOtherDn($options, $environment)
            ? 'Ignoring the password in the environment. FREEDSX_LDAP_BIND_DN names another DN.'
            : null;
    }
}
