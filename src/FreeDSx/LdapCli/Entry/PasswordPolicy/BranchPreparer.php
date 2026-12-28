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
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Schema\Definition\AttributeTypeOid;
use FreeDSx\Ldap\Schema\Definition\Nis\ObjectClassOid as NisObjectClassOid;
use FreeDSx\Ldap\Schema\Definition\ObjectClassOid;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Throwable;

/**
 * Makes sure that a branch can hold a password policy of its own.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class BranchPreparer
{
    public const GROUPS = [
        ObjectClassOid::NAME_GROUP_OF_NAMES,
        ObjectClassOid::NAME_GROUP_OF_UNIQUE_NAMES,
        NisObjectClassOid::NAME_POSIX_GROUP,
    ];

    private const WITHOUT_USERS = [
        ObjectClassOid::NAME_SUBENTRY,
        ObjectClassOid::NAME_ALIAS,
    ];

    /**
     * The role of schema areas in RFC 3672, as it has none for password policies and the server takes any.
     */
    private const ROLE = '2.5.23.4';

    public function __construct(private PolicyReader $policies) {}

    /**
     * Returns whether the entry of the branch had to be changed.
     *
     * @throws RuntimeException
     */
    public function prepare(
        LdapClient $client,
        string $branch,
    ): bool {
        $entry = $this->read(
            $client,
            $branch,
        );
        $this->assertIsBranch($entry);
        $this->assertHasNoPolicy(
            $client,
            $branch,
        );
        if ($entry->has(AttributeTypeOid::NAME_ADMINISTRATIVE_ROLE)) {
            return false;
        }

        $this->addRole(
            $client,
            $branch,
        );

        return true;
    }

    private function read(
        LdapClient $client,
        string $branch,
    ): Entry {
        try {
            $entry = $client->read(
                $branch,
                [
                    'objectClass',
                    AttributeTypeOid::NAME_ADMINISTRATIVE_ROLE,
                ],
            );
        } catch (Throwable $e) {
            throw new SearchFailedException(
                $branch,
                $e,
            );
        }

        return $entry ?? throw new EntryNotFoundException("$branch does not exist, or you cannot read it.");
    }

    private function assertIsBranch(Entry $entry): void
    {
        $dn = $entry->getDn();
        $isGroup = $this->isAnyOf(
            $entry,
            self::GROUPS,
        );
        if ($isGroup) {
            throw new RuntimeException(
                "$dn is a group, and its members would not get the policy. "
                . 'Give the branch that the users are under.',
            );
        }

        $isWithoutUsers = $this->isAnyOf(
            $entry,
            self::WITHOUT_USERS,
        );
        if ($isWithoutUsers) {
            throw new RuntimeException(
                "$dn is not a branch, as no users can be under it. Give the branch that the users are under.",
            );
        }
    }

    /**
     * @param list<string> $objectClasses
     */
    private function isAnyOf(
        Entry $entry,
        array $objectClasses,
    ): bool {
        $actual = $entry->get('objectClass');
        foreach ($objectClasses as $objectClass) {
            $isFound = $actual?->has(
                $objectClass,
                caseSensitive: false,
            );
            if ($isFound === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * The server takes a second policy, but does not define which of the two applies.
     */
    private function assertHasNoPolicy(
        LdapClient $client,
        string $branch,
    ): void {
        $existing = $this->policies->ofBranch(
            $client,
            $branch,
        );
        if ($existing === []) {
            return;
        }

        throw new RuntimeException(
            "$branch already has the password policy $existing[0]. Use password-policy:edit to change it.",
        );
    }

    private function addRole(
        LdapClient $client,
        string $branch,
    ): void {
        try {
            $client->sendAndReceive(Operations::modify(
                $branch,
                Change::add(
                    AttributeTypeOid::NAME_ADMINISTRATIVE_ROLE,
                    self::ROLE,
                ),
            ));
        } catch (Throwable $e) {
            throw new EntryChangeFailedException(
                $branch,
                'given an administrativeRole',
                $e,
            );
        }
    }
}
