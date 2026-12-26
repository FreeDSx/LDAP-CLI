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

namespace FreeDSx\LdapCli\Entry\PasswordPolicy;

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Schema\Definition\Nis\ObjectClassOid as NisObjectClassOid;
use FreeDSx\Ldap\Schema\Definition\ObjectClassOid;
use FreeDSx\Ldap\Schema\Definition\PasswordPolicyOid;
use FreeDSx\Ldap\Server\Configuration\Directory\ConfigDn;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Generator;
use Throwable;

/**
 * Changes which password policy a user has, and which one is the default.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class PolicyAssigner
{
    public const WARNING = 'Users whose password is too old for it, or who have not logged in for too long, '
        . 'can no longer log in.';

    private const GROUPS_AND_BRANCHES = [
        ObjectClassOid::NAME_GROUP_OF_NAMES,
        ObjectClassOid::NAME_GROUP_OF_UNIQUE_NAMES,
        NisObjectClassOid::NAME_POSIX_GROUP,
        ObjectClassOid::NAME_ORGANIZATIONAL_UNIT,
        ObjectClassOid::NAME_ORGANIZATION,
        ObjectClassOid::NAME_DOMAIN,
    ];

    public function __construct(private PolicyReader $policies) {}

    /**
     * Checks what the server does not, as it takes any entry for a policy and for a user.
     *
     * @param list<string> $users
     *
     * @throws RuntimeException
     */
    public function assertCanAssign(
        LdapClient $client,
        PolicyReference $policy,
        array $users,
    ): void {
        try {
            $this->policies->read(
                $client,
                $policy,
            );
        } catch (PolicyAccessException) {
            // An administrator can assign a shared policy without reading it, and the server checks those itself.
        }

        foreach ($users as $user) {
            $this->assertIsUser(
                $client,
                $user,
            );
        }
    }

    /**
     * Yields each user once it has the policy.
     *
     * @param list<string> $users
     *
     * @return Generator<int, string>
     *
     * @throws RuntimeException
     */
    public function assign(
        LdapClient $client,
        PolicyReference $policy,
        array $users,
    ): Generator {
        foreach ($users as $changedBefore => $user) {
            $this->modify(
                $client,
                $user,
                Change::replace(
                    PasswordPolicyOid::NAME_FREEDSX_PASSWORD_POLICY,
                    $policy->dn,
                ),
                'given the policy',
                $changedBefore,
            );

            yield $user;
        }
    }

    /**
     * Yields each user once it is done, with false for one that had no policy of its own.
     *
     * @param list<string> $users
     *
     * @return Generator<string, bool>
     *
     * @throws RuntimeException
     */
    public function unassign(
        LdapClient $client,
        array $users,
    ): Generator {
        $changed = 0;
        foreach ($users as $user) {
            $isChanged = $this->remove(
                $client,
                $user,
                $changed,
            );
            $changed += (int) $isChanged;

            yield $user => $isChanged;
        }
    }

    /**
     * @throws RuntimeException
     */
    public function makeDefault(
        LdapClient $client,
        PolicyReference $policy,
    ): void {
        try {
            $client->sendAndReceive(Operations::modify(
                ConfigDn::Password->value,
                Change::replace(
                    PasswordPolicyOid::NAME_FREEDSX_PASSWORD_DEFAULT_POLICY,
                    $policy->dn,
                ),
            ));
        } catch (Throwable $e) {
            if (PolicyAccessException::isCause(ConfigDn::Password->value, $e)) {
                throw new PolicyAccessException($e);
            }

            throw new EntryChangeFailedException(
                $policy->dn,
                'made the default',
                $e,
            );
        }
    }

    private function assertIsUser(
        LdapClient $client,
        string $user,
    ): void {
        try {
            $classes = $client
                ->read(
                    $user,
                    ['objectClass'],
                )
                ?->get('objectClass');
        } catch (Throwable $e) {
            throw new SearchFailedException(
                $user,
                $e,
            );
        }

        foreach (self::GROUPS_AND_BRANCHES as $objectClass) {
            $isFound = $classes?->has(
                $objectClass,
                caseSensitive: false,
            );
            if ($isFound === true) {
                throw new RuntimeException(
                    "$user is a group or a branch, and the users in it would not get the policy. "
                    . 'Give the users instead. Nothing was changed.',
                );
            }
        }
    }

    private function remove(
        LdapClient $client,
        string $user,
        int $changedBefore,
    ): bool {
        try {
            $this->modify(
                $client,
                $user,
                Change::delete(PasswordPolicyOid::NAME_FREEDSX_PASSWORD_POLICY),
                'changed',
                $changedBefore,
            );
        } catch (EntryChangeFailedException $e) {
            if ($e->isValueMissing()) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    private function modify(
        LdapClient $client,
        string $user,
        Change $change,
        string $outcome,
        int $changedBefore,
    ): void {
        try {
            $client->sendAndReceive(Operations::modify(
                $user,
                $change,
            ));
        } catch (Throwable $e) {
            throw new EntryChangeFailedException(
                $user,
                $outcome,
                $e,
                $changedBefore,
            );
        }
    }
}
