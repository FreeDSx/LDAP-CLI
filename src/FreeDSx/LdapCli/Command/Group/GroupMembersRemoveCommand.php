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

namespace FreeDSx\LdapCli\Command\Group;

use FreeDSx\Ldap\LdapClient;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Removes members from a group.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Remove members from a group',
)]
class GroupMembersRemoveCommand extends GroupMembersCommand
{
    public const NAME = 'group:members:remove';

    protected function change(
        LdapClient $client,
        string $group,
        array $members,
    ): array {
        return $this->changer->remove(
            $client,
            $group,
            $members,
        );
    }

    protected function describe(
        string $member,
        string $group,
        bool $isChanged,
    ): string {
        return $isChanged
            ? "Removed $member from $group"
            : "$member is not a member of $group.";
    }
}
