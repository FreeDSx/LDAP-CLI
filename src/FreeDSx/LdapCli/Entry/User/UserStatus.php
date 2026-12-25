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

namespace FreeDSx\LdapCli\Entry\User;

use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Schema\Definition\PasswordPolicyOid;
use Throwable;

/**
 * What stands between a user and a normal login, as far as it can be read.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class UserStatus
{
    public function __construct(
        public bool $mustChangePassword = false,
        public bool $isDisabled = false,
    ) {}

    /**
     * Leaves out what cannot be read, as it never decides whether a command succeeds.
     */
    public static function read(
        LdapClient $client,
        string $dn,
    ): self {
        try {
            $entry = $client->read(
                $dn,
                [
                    PasswordPolicyOid::NAME_PWD_RESET,
                    AccountLock::ATTRIBUTE,
                ],
            );
        } catch (Throwable) {
            return new self();
        }

        return new self(
            mustChangePassword: $entry
                ?->get(PasswordPolicyOid::NAME_PWD_RESET)
                ?->has('TRUE') ?? false,
            isDisabled: AccountLock::of($entry)->isDisabled(),
        );
    }
}
