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

namespace FreeDSx\LdapCli\Entry\Group;

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use Throwable;

use function array_filter;
use function array_values;

/**
 * Adds members to a group and removes them, all in one change.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class MemberChanger
{
    /**
     * Returns the ones that were not a member yet.
     *
     * @param list<string> $members
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function add(
        LdapClient $client,
        string $group,
        array $members,
    ): array {
        $this->assertNotItself(
            $group,
            $members,
        );
        $toAdd = $this->only(
            false,
            $client,
            $group,
            $members,
        );
        if ($toAdd !== []) {
            $this->modify(
                $client,
                $group,
                Change::add(
                    CurrentMembers::ATTRIBUTE,
                    ...$toAdd,
                ),
            );
        }

        return $toAdd;
    }

    /**
     * Returns the ones that were a member.
     *
     * @param list<string> $members
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function remove(
        LdapClient $client,
        string $group,
        array $members,
    ): array {
        $toRemove = $this->only(
            true,
            $client,
            $group,
            $members,
        );
        // Deleting an attribute without naming a value would remove every member.
        if ($toRemove !== []) {
            $this->modify(
                $client,
                $group,
                Change::delete(
                    CurrentMembers::ATTRIBUTE,
                    ...$toRemove,
                ),
            );
        }

        return $toRemove;
    }

    /**
     * @param list<string> $members
     */
    private function assertNotItself(
        string $group,
        array $members,
    ): void {
        $dn = new Dn($group);
        foreach ($members as $member) {
            if ($dn->equals(new Dn($member))) {
                throw new RuntimeException("$group cannot be a member of itself. Nothing was changed.");
            }
        }
    }

    /**
     * Checks this first, as the server refuses the whole change when a single member is already as it should be.
     *
     * @param list<string> $members
     *
     * @return list<string>
     */
    private function only(
        bool $isMember,
        LdapClient $client,
        string $group,
        array $members,
    ): array {
        $current = CurrentMembers::read(
            $client,
            $group,
        );

        return array_values(array_filter(
            $members,
            static fn(string $member): bool => $current->has($member) === $isMember,
        ));
    }

    private function modify(
        LdapClient $client,
        string $group,
        Change $change,
    ): void {
        try {
            $client->sendAndReceive(Operations::modify(
                $group,
                $change,
            ));
        } catch (Throwable $e) {
            throw new EntryChangeFailedException(
                $group,
                'changed',
                $e,
            );
        }
    }
}
