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

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Exception\AccountChangeFailedException;
use FreeDSx\LdapCli\Exception\IdentityFailedException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Throwable;

use function stripos;
use function strlen;
use function substr;

/**
 * Unlocks, disables and enables an account, never taking one kind of lock for the other.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class AccountChanger
{
    private const DN_IDENTITY = 'dn:';

    private const NEVER_A_LOCK = '19700101000000Z';

    /**
     * Returns false when the account is not locked.
     *
     * @throws RuntimeException
     */
    public function unlock(
        LdapClient $client,
        string $dn,
    ): bool {
        $lock = AccountLock::of($this->read(
            $client,
            $dn,
        ));
        if ($lock->isDisabled()) {
            throw new RuntimeException("$dn is disabled, not locked by failed logins. Use user:enable.");
        }

        return $this->remove(
            $client,
            $dn,
            $lock->values ?: [self::NEVER_A_LOCK],
            $lock,
            'unlocked',
        );
    }

    /**
     * Returns false when the account is not disabled.
     *
     * @throws RuntimeException
     */
    public function enable(
        LdapClient $client,
        string $dn,
    ): bool {
        $lock = AccountLock::of($this->read(
            $client,
            $dn,
        ));
        if ($lock->isLockedOut()) {
            throw new RuntimeException("$dn is not disabled, but locked by failed logins. Use user:unlock.");
        }

        return $this->remove(
            $client,
            $dn,
            $lock->values ?: [AccountLock::DISABLED],
            $lock,
            'enabled',
        );
    }

    /**
     * Returns false when the account is already disabled.
     *
     * @throws RuntimeException
     */
    public function disable(
        LdapClient $client,
        string $dn,
    ): bool {
        $entry = $this->read(
            $client,
            $dn,
        );
        $this->assertNotLoggedInAs(
            $client,
            $entry->getDn(),
        );
        if (AccountLock::of($entry)->isDisabled()) {
            return false;
        }

        $this->modify(
            $client,
            $dn,
            Change::replace(
                AccountLock::ATTRIBUTE,
                AccountLock::DISABLED,
            ),
            'disabled',
        );

        return true;
    }

    private function read(
        LdapClient $client,
        string $dn,
    ): Entry {
        try {
            $entry = $client->read(
                $dn,
                [AccountLock::ATTRIBUTE],
            );
        } catch (Throwable $e) {
            throw new SearchFailedException(
                $dn,
                $e,
            );
        }

        return $entry
            ?? throw new RuntimeException("$dn does not exist, or you cannot read it.");
    }

    /**
     * Keeps the last administrator from being locked out of the server.
     */
    private function assertNotLoggedInAs(
        LdapClient $client,
        Dn $dn,
    ): void {
        $identity = $this->identity($client);
        if ($identity === '') {
            return;
        }
        if (stripos($identity, self::DN_IDENTITY) !== 0) {
            throw new RuntimeException(
                "The server says you are logged in as $identity, which is not a DN. Nothing was changed.",
            );
        }

        $own = new Dn(substr(
            $identity,
            strlen(self::DN_IDENTITY),
        ));
        if ($own->equals($dn)) {
            throw new RuntimeException("You are logged in as {$dn->toString()}. Use another account to disable it.");
        }
    }

    private function identity(LdapClient $client): string
    {
        try {
            return (string) $client->whoami();
        } catch (Throwable $e) {
            throw new IdentityFailedException($e);
        }
    }

    /**
     * Asks the server even when no lock was read, as only it knows whether the rights are missing.
     *
     * @param array<string> $values
     */
    private function remove(
        LdapClient $client,
        string $dn,
        array $values,
        AccountLock $lock,
        string $outcome,
    ): bool {
        try {
            // Naming the values makes the server refuse this if the account was changed since they were read.
            $this->modify(
                $client,
                $dn,
                Change::delete(
                    AccountLock::ATTRIBUTE,
                    ...$values,
                ),
                $outcome,
            );
        } catch (AccountChangeFailedException $e) {
            if (!$e->isValueMissing()) {
                throw $e;
            }
            if ($lock->values === []) {
                return false;
            }

            throw new RuntimeException(
                "$dn was not $outcome, as the account was changed in the meantime. Run the command again.",
                previous: $e,
            );
        }

        return true;
    }

    private function modify(
        LdapClient $client,
        string $dn,
        Change $change,
        string $outcome,
    ): void {
        try {
            $client->sendAndReceive(Operations::modify(
                $dn,
                $change,
            ));
        } catch (Throwable $e) {
            throw new AccountChangeFailedException(
                $dn,
                $outcome,
                $e,
            );
        }
    }
}
