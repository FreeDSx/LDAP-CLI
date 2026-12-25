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

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Throwable;

use function array_push;
use function array_values;

/**
 * Who is a member of a group, in whichever way their DNs are written.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class CurrentMembers
{
    public const ATTRIBUTE = 'member';

    /**
     * @param array<string, true> $members
     */
    private function __construct(private array $members) {}

    /**
     * @throws RuntimeException
     */
    public static function read(
        LdapClient $client,
        string $group,
    ): self {
        try {
            $values = self::values(
                $client,
                $group,
            );
            if ($values === []) {
                // An empty list may also be one that cannot be read, which only a compare is refused for.
                $client->compare(
                    $group,
                    self::ATTRIBUTE,
                    $group,
                );
            }
        } catch (Throwable $e) {
            throw new SearchFailedException(
                $group,
                $e,
            );
        }

        $members = [];
        foreach ($values as $value) {
            $members[(new Dn($value))->normalizedString()] = true;
        }

        return new self($members);
    }

    public function has(string $dn): bool
    {
        return isset($this->members[(new Dn($dn))->normalizedString()]);
    }

    /**
     * A server may return the members of a large group one part at a time.
     *
     * @return list<string>
     */
    private static function values(
        LdapClient $client,
        string $group,
    ): array {
        $entry = $client->readOrFail(
            $group,
            [self::ATTRIBUTE],
        );
        $ranges = $client->range();
        $part = $ranges->getRanged(
            $entry,
            self::ATTRIBUTE,
        );
        if ($part === null) {
            return array_values($entry->get(self::ATTRIBUTE)?->getValues() ?? []);
        }

        $values = array_values($part->getValues());
        while ($ranges->hasMoreValues($part)) {
            $part = $ranges->getMoreValues(
                $group,
                $part,
            );
            array_push(
                $values,
                ...array_values($part->getValues()),
            );
        }

        return $values;
    }
}
