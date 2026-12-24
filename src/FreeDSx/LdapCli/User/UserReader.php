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

namespace FreeDSx\LdapCli\User;

use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Schema\Definition\PasswordPolicyOid;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Exception\AmbiguousUserException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use Throwable;

use function count;

/**
 * Finds the one user that is meant and reads what state the account is in.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class UserReader
{
    public function __construct(private EntryFinder $finder) {}

    /**
     * @throws InvalidInputException
     */
    public function assertCanFind(
        UserReference $user,
        DirectoryLayout $layout,
    ): void {
        if ($user->dn !== null || $layout->baseDn !== null) {
            return;
        }

        throw new InvalidInputException(
            'There is no base DN to find the user below. Use --base-dn, save it with profile:set, or give the full DN.',
        );
    }

    /**
     * A full DN is taken as it is, without checking that it exists.
     *
     * @throws RuntimeException
     */
    public function find(
        LdapClient $client,
        UserReference $user,
        DirectoryLayout $layout,
    ): string {
        if ($user->dn !== null) {
            return $user->dn;
        }

        $found = $this->finder->find(
            $client,
            (string) $layout->baseDn,
            $user->attribute,
            $user->value,
        );
        if ($found === []) {
            throw new RuntimeException(
                "No entry below $layout->baseDn has $user->attribute=$user->value, or you cannot read it.",
            );
        }
        if (count($found) > 1) {
            throw new AmbiguousUserException(
                "$user->attribute=$user->value",
                $found,
            );
        }

        // A server takes an empty DN in a password change for the user who is logged in.
        if ($found[0] === '') {
            throw new RuntimeException("The server returned an entry without a DN for $user->attribute=$user->value.");
        }

        return $found[0];
    }

    /**
     * Leaves out what cannot be read, as it never decides whether a command succeeds.
     */
    public function status(
        LdapClient $client,
        string $dn,
    ): UserStatus {
        try {
            $entry = $client->read(
                $dn,
                [
                    PasswordPolicyOid::NAME_PWD_RESET,
                    PasswordPolicyOid::NAME_PWD_ACCOUNT_LOCKED_TIME,
                ],
            );
        } catch (Throwable) {
            return new UserStatus();
        }

        return new UserStatus(
            mustChangePassword: $entry
                ?->get(PasswordPolicyOid::NAME_PWD_RESET)
                ?->has('TRUE') ?? false,
            isDisabled: $entry
                ?->get(PasswordPolicyOid::NAME_PWD_ACCOUNT_LOCKED_TIME)
                ?->has(PasswordPolicyOid::PERMANENT_LOCK_SENTINEL) ?? false,
        );
    }
}
