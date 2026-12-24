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
    public function chooseServer(
        ConnectionValues $options,
        ConnectionValues $profile,
        ConnectionValues $environment,
    ): ServerUri {
        return ServerUri::parse(
            $options->server->uri
                ?? $profile->server->uri
                ?? $environment->server->uri
                ?? throw new InvalidInputException(
                    'No server was given. Use --uri or FREEDSX_LDAP_URI, or save a profile named "default".',
                ),
        );
    }

    /**
     * @throws InvalidInputException
     */
    public function resolve(
        ConnectionValues $options,
        ConnectionValues $profile,
        ConnectionValues $environment,
    ): ResolvedConnection {
        $server = $this->chooseServer(
            $options,
            $profile,
            $environment,
        );
        $target = $this->target(
            $server,
            $options,
            $profile,
        );
        $isOtherServer = $this->isForOtherServer(
            $environment,
            $profile,
            $server,
        );
        $credentials = $this->credentials(
            $options->credentials,
            $profile->credentials,
            $isOtherServer
                ? new CredentialValues()
                : $environment->credentials,
        );

        return new ResolvedConnection(
            $target,
            $credentials,
            $target->isPrivate() || $options->allowCleartext,
            $profile->layout,
            $isOtherServer
                ? $this->otherServerNote($environment->credentials)
                : $this->unusedNote(
                    $options->credentials,
                    $credentials,
                    $environment->credentials,
                ),
        );
    }

    private function target(
        ServerUri $server,
        ConnectionValues $options,
        ConnectionValues $profile,
    ): ServerTarget {
        $target = new ServerTarget(
            $server,
            $options->server->useStartTls || $profile->server->useStartTls,
            $options->server->caFile ?? $profile->server->caFile,
        );
        if ($options->allowCleartext && $target->isPrivate()) {
            throw new InvalidInputException('The --allow-cleartext option is only for an unencrypted ldap:// connection.');
        }

        return $target;
    }

    private function isForOtherServer(
        ConnectionValues $environment,
        ConnectionValues $profile,
        ServerUri $server,
    ): bool {
        if ($environment->profile !== null && $environment->profile !== $profile->profile) {
            return true;
        }

        return $environment->server->uri !== null
            && $environment->server->uri !== $server->uri;
    }

    private function credentials(
        CredentialValues $options,
        CredentialValues $profile,
        CredentialValues $environment,
    ): CredentialValues {
        $bindDn = $options->bindDn
            ?? $profile->bindDn
            ?? $environment->bindDn;
        if ($bindDn === null && $options->passwordFile !== null) {
            throw new InvalidInputException('The --password-file option needs a DN to bind as. Use --bind-dn.');
        }
        if ($bindDn === null) {
            return new CredentialValues();
        }

        $passwordFile = $options->passwordFile;
        if ($profile->bindDn === $bindDn) {
            $passwordFile ??= $profile->passwordFile;
        }
        if ($passwordFile !== null || $this->isOtherDn($bindDn, $environment)) {
            return new CredentialValues(
                $bindDn,
                $passwordFile,
            );
        }

        return new CredentialValues(
            $bindDn,
            password: $environment->password,
        );
    }

    private function isOtherDn(
        ?string $bindDn,
        CredentialValues $environment,
    ): bool {
        return $environment->bindDn !== null
            && $environment->bindDn !== $bindDn;
    }

    private function otherServerNote(CredentialValues $environment): ?string
    {
        return $environment->isEmpty()
            ? null
            : 'Ignoring the credentials in the environment. They are for another server or profile.';
    }

    /**
     * Stays silent about what a typed option replaced.
     */
    private function unusedNote(
        CredentialValues $options,
        CredentialValues $chosen,
        CredentialValues $environment,
    ): ?string {
        $isOtherDn = $this->isOtherDn(
            $chosen->bindDn,
            $environment,
        );
        if ($isOtherDn && $options->bindDn === null) {
            return 'Ignoring the credentials in the environment. The profile names another DN.';
        }
        if ($environment->password === null || $options->passwordFile !== null) {
            return null;
        }

        return match (true) {
            $isOtherDn => 'Ignoring the password in the environment. FREEDSX_LDAP_BIND_DN names another DN.',
            $chosen->passwordFile !== null => 'Ignoring the password in the environment. The profile names a password file.',
            default => null,
        };
    }
}
