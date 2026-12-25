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
    private const USERS = 'users';

    private const GROUPS = 'groups';

    /**
     * @throws InvalidInputException
     */
    public function __construct(
        public ?string $baseDn = null,
        public ?string $usersPath = null,
        public ?string $groupsPath = null,
    ) {
        if ($baseDn !== null && !$this->isValid($baseDn)) {
            throw new InvalidInputException('The base DN is not valid.');
        }
        $this->assertPath(
            self::USERS,
            $usersPath,
        );
        $this->assertPath(
            self::GROUPS,
            $groupsPath,
        );
    }

    /**
     * @throws InvalidInputException
     */
    public function usersDn(): string
    {
        return $this->locationOf(
            self::USERS,
            $this->usersPath,
        );
    }

    /**
     * @throws InvalidInputException
     */
    public function groupsDn(): string
    {
        return $this->locationOf(
            self::GROUPS,
            $this->groupsPath,
        );
    }

    private function locationOf(
        string $kind,
        ?string $path,
    ): string {
        if ($path === null) {
            throw new InvalidInputException(
                "There is no location for $kind. Use --base-dn and --$kind-path, or save them with profile:set.",
            );
        }

        return "$path,$this->baseDn";
    }

    private function assertPath(
        string $kind,
        ?string $path,
    ): void {
        if ($path === null) {
            return;
        }
        if ($this->baseDn === null) {
            throw new InvalidInputException("The $kind path (--$kind-path) needs a base DN (--base-dn).");
        }
        if (!$this->isValid($path)) {
            throw new InvalidInputException("The $kind path is not valid.");
        }
        if ((new Dn($path))->isDescendantOf(new Dn($this->baseDn))) {
            throw new InvalidInputException("The $kind path ends with the base DN. Leave that part off.");
        }
    }

    private function isValid(string $dn): bool
    {
        return $dn !== ''
            && Dn::isValid($dn);
    }
}
