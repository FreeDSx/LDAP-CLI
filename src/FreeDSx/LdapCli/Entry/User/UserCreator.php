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

use FreeDSx\Ldap\Controls;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryPlacer;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\IncompleteSearchException;
use FreeDSx\LdapCli\Exception\RuntimeException;

/**
 * Creates a user whose username is not taken, as a username held twice cannot be used to log in.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class UserCreator
{
    public function __construct(
        private EntryFinder $finder,
        private EntryPlacer $entries,
    ) {}

    /**
     * @throws RuntimeException
     */
    public function create(
        LdapClient $client,
        string $uid,
        NewEntry $entry,
        DirectoryLayout $layout,
    ): void {
        $this->assertNotTaken(
            $client,
            $uid,
            (string) $layout->baseDn,
        );
        // Without this, a server does not say which rule of the password policy refused the password.
        $request = new NewEntry(
            $entry->entry,
            [Controls::pwdPolicy(criticality: false)],
        );
        $this->entries->add(
            $client,
            $request,
            $layout->usersDn(),
            LayoutOptions::USERS_PATH,
        );
    }

    private function assertNotTaken(
        LdapClient $client,
        string $uid,
        string $baseDn,
    ): void {
        try {
            $holders = $this->finder->find(
                $client,
                $baseDn,
                'uid',
                $uid,
            );
        } catch (IncompleteSearchException $e) {
            $holders = $e->dns ?: throw $e;
        }
        if ($holders === []) {
            return;
        }

        throw new RuntimeException("The username $uid is taken by $holders[0].");
    }
}
