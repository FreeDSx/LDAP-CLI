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

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\EntryPlacer;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\RuntimeException;

/**
 * Creates a group together with its members, or not at all when one of them is not found.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class GroupCreator
{
    public function __construct(
        private EntryResolver $resolver,
        private EntryPlacer $entries,
    ) {}

    /**
     * Returns the DNs of the members that were found.
     *
     * @param list<EntryReference> $members
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function create(
        LdapClient $client,
        NewEntry $entry,
        array $members,
        DirectoryLayout $layout,
    ): array {
        $found = $this->resolver->findAll(
            $client,
            $members,
            $layout,
        );
        if ($found !== []) {
            $entry->entry->add(
                CurrentMembers::ATTRIBUTE,
                ...$found,
            );
        }
        $this->entries->add(
            $client,
            $entry,
            $layout->groupsDn(),
            LayoutOptions::GROUPS_PATH,
        );

        return $found;
    }
}
