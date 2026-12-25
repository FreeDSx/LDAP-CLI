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

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Exception\AmbiguousEntryException;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use FreeDSx\LdapCli\Exception\UnresolvedEntriesException;
use Throwable;

use function array_values;
use function count;

/**
 * Finds the one entry that is meant by each reference.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class EntryResolver
{
    private const OBJECT_CLASS = 'objectClass';

    public function __construct(private EntryFinder $finder) {}

    /**
     * @throws InvalidInputException
     */
    public function assertCanFind(
        DirectoryLayout $layout,
        EntryReference ...$references,
    ): void {
        if ($layout->baseDn !== null) {
            return;
        }

        foreach ($references as $reference) {
            if ($reference->dn === null) {
                throw new InvalidInputException(
                    "There is no base DN to find the {$reference->kind->value} below. "
                    . 'Use --base-dn, save it with profile:set, or give the full DN.',
                );
            }
        }
    }

    /**
     * A full DN is only checked when the entry has to be of a certain kind.
     *
     * @throws RuntimeException
     */
    public function find(
        LdapClient $client,
        EntryReference $reference,
        DirectoryLayout $layout,
    ): string {
        if ($reference->dn === null) {
            return $this->search(
                $client,
                $reference,
                (string) $layout->baseDn,
            );
        }

        $objectClass = $reference->kind->objectClass();

        if ($objectClass === null) {
            return $reference->dn;
        }

        $dn = $this->finder->findByDn(
            $client,
            $reference->dn,
        );
        $this->assertIsA(
            $client,
            $dn,
            $objectClass,
        );

        return $dn;
    }

    /**
     * Finds each entry once, naming all of those that do not exist or are ambiguous.
     *
     * @param list<EntryReference> $references
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function findAll(
        LdapClient $client,
        array $references,
        DirectoryLayout $layout,
    ): array {
        $found = [];
        $failures = [];
        foreach ($references as $reference) {
            try {
                $dn = $this->findExisting(
                    $client,
                    $reference,
                    $layout,
                );
                $found[(new Dn($dn))->normalizedString()] ??= $dn;
            } catch (EntryNotFoundException|AmbiguousEntryException $e) {
                $failures[$reference->dn ?? $reference->searched()] ??= $e;
            }
        }
        if ($failures !== []) {
            throw new UnresolvedEntriesException(array_values($failures));
        }

        return array_values($found);
    }

    private function findExisting(
        LdapClient $client,
        EntryReference $reference,
        DirectoryLayout $layout,
    ): string {
        if ($reference->dn !== null) {
            return $this->finder->findByDn(
                $client,
                $reference->dn,
            );
        }

        return $this->find(
            $client,
            $reference,
            $layout,
        );
    }

    private function search(
        LdapClient $client,
        EntryReference $reference,
        string $baseDn,
    ): string {
        $objectClass = $reference->kind->objectClass();
        $searched = $reference->searched();
        $found = $this->finder->find(
            $client,
            $baseDn,
            $reference->attribute,
            $reference->value,
            $objectClass,
        );
        if ($found === []) {
            $wanted = $objectClass ?? 'entry';

            throw new EntryNotFoundException("No $wanted below $baseDn has $searched, or you cannot read it.");
        }
        if (count($found) > 1) {
            throw new AmbiguousEntryException(
                $searched,
                $found,
            );
        }

        // A server takes an empty DN in a password change for the user who is logged in.
        if ($found[0] === '') {
            throw new RuntimeException("The server returned an entry without a DN for $searched.");
        }

        return $found[0];
    }

    private function assertIsA(
        LdapClient $client,
        string $dn,
        string $objectClass,
    ): void {
        try {
            $isA = $client->compare(
                $dn,
                self::OBJECT_CLASS,
                $objectClass,
            );
        } catch (Throwable $e) {
            throw new SearchFailedException(
                $dn,
                $e,
            );
        }
        if (!$isA) {
            throw new RuntimeException("$dn is not a $objectClass.");
        }
    }
}
