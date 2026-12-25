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
 * Adds members to a group.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Add members to a group',
)]
class GroupMembersAddCommand extends GroupMembersCommand
{
    public const NAME = 'group:members:add';

    protected function change(
        LdapClient $client,
        string $group,
        array $members,
    ): array {
        return $this->changer->add(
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
            ? "Added $member to $group"
            : "$member is already a member of $group.";
    }
}
