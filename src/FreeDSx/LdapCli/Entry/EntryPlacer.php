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

namespace FreeDSx\LdapCli\Entry;

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\RuntimeException;

use function iterator_to_array;

/**
 * Adds an entry at a location from the layout, saying what to do if that does not exist.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class EntryPlacer
{
    public function __construct(private EntryAdder $entries) {}

    /**
     * @throws RuntimeException
     */
    public function add(
        LdapClient $client,
        NewEntry $entry,
        string $parentDn,
        string $pathOption,
    ): void {
        try {
            iterator_to_array($this->entries->add(
                $client,
                [$entry],
            ));
        } catch (AddFailedException $e) {
            if (!$e->isParentMissing()) {
                throw $e;
            }

            throw new RuntimeException(
                "$parentDn does not exist. Create it with entry:create, "
                . "or choose another location with --$pathOption or in the profile.",
                previous: $e,
            );
        }
    }
}
