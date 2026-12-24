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

namespace FreeDSx\LdapCli\Directory;

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\LdapCli\Exception\InvalidInputException;

/**
 * Where a directory keeps its entries, as far as the user says.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class DirectoryLayout
{
    /**
     * @throws InvalidInputException
     */
    public function __construct(
        public ?string $baseDn = null,
        public ?string $usersPath = null,
    ) {
        if ($baseDn !== null && !$this->isValid($baseDn)) {
            throw new InvalidInputException('The base DN is not valid.');
        }
        if ($usersPath !== null) {
            $this->assertUsersPath(
                $usersPath,
                $baseDn,
            );
        }
    }

    /**
     * @throws InvalidInputException
     */
    public function usersDn(): string
    {
        if ($this->usersPath === null) {
            throw new InvalidInputException(
                'There is no location for users. Use --base-dn and --users-path, or save them with profile:set.',
            );
        }

        return "$this->usersPath,$this->baseDn";
    }

    private function assertUsersPath(
        string $usersPath,
        ?string $baseDn,
    ): void {
        if ($baseDn === null) {
            throw new InvalidInputException('The users path (--users-path) needs a base DN (--base-dn).');
        }
        if (!$this->isValid($usersPath)) {
            throw new InvalidInputException('The users path is not valid.');
        }
        if ((new Dn($usersPath))->isDescendantOf(new Dn($baseDn))) {
            throw new InvalidInputException('The users path ends with the base DN. Leave that part off.');
        }
    }

    private function isValid(string $dn): bool
    {
        return $dn !== ''
            && Dn::isValid($dn);
    }
}
