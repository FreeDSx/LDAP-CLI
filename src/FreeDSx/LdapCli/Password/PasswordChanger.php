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

namespace FreeDSx\LdapCli\Password;

use FreeDSx\Ldap\Controls;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\Request\PasswordModifyRequest;
use FreeDSx\Ldap\Operation\Response\PasswordModifyResponse;
use FreeDSx\LdapCli\Exception\PasswordChangeFailedException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;
use SensitiveParameter;
use Throwable;

/**
 * Changes the password of an entry with an RFC 3062 request.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class PasswordChanger
{
    /**
     * Has the server choose the password when none is given, and returns the one it chose.
     *
     * @throws PasswordChangeFailedException
     * @throws UnfinishedChangeException
     */
    public function change(
        LdapClient $client,
        string $dn,
        #[SensitiveParameter]
        ?string $password,
    ): ?string {
        try {
            $response = $client
                ->sendAndReceive(
                    new PasswordModifyRequest(
                        userIdentity: $dn,
                        newPassword: $password,
                    ),
                    Controls::pwdPolicy(criticality: false),
                )
                ->getResponse();
        } catch (Throwable $e) {
            throw new PasswordChangeFailedException(
                $dn,
                $e,
            );
        }
        if ($password !== null) {
            return null;
        }

        $generated = $response instanceof PasswordModifyResponse
            ? $response->getGeneratedPassword()
            : null;
        if ($generated === null || $generated === '') {
            throw new UnfinishedChangeException(
                "The password of $dn was changed, but the server did not return the new one. Set another password.",
            );
        }

        return $generated;
    }
}
