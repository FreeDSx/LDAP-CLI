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
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\IncompleteSearchException;
use FreeDSx\LdapCli\Exception\RuntimeException;

use function iterator_to_array;
use function sprintf;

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
        private EntryAdder $entries,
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

        try {
            iterator_to_array($this->entries->add(
                $client,
                [$request],
            ));
        } catch (AddFailedException $e) {
            if (!$this->isMissing($e)) {
                throw $e;
            }

            throw new RuntimeException(
                sprintf(
                    '%s does not exist. Create it with entry:create, or choose another location with --users-path or in the profile.',
                    $layout->usersDn(),
                ),
                previous: $e,
            );
        }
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

    private function isMissing(AddFailedException $failure): bool
    {
        return $failure->reason instanceof OperationException
            && $failure->reason->getCode() === ResultCode::NO_SUCH_OBJECT;
    }
}
