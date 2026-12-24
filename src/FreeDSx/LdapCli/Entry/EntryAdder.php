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
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Exception\AddFailedException;
use Generator;
use Throwable;

/**
 * Adds entries one at a time, stopping at the first failure.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class EntryAdder
{
    /**
     * Yields each entry once it is added.
     *
     * @param list<NewEntry> $entries
     * @return Generator<int, NewEntry>
     *
     * @throws AddFailedException
     */
    public function add(
        LdapClient $client,
        array $entries,
    ): Generator {
        foreach ($entries as $added => $entry) {
            try {
                $client->sendAndReceive(
                    Operations::add($entry->entry),
                    ...$entry->controls,
                );
            } catch (Throwable $e) {
                throw new AddFailedException(
                    $entry,
                    $added,
                    $e,
                );
            }

            yield $entry;
        }
    }
}
