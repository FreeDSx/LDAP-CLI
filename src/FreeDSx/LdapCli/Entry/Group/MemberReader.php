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

use FreeDSx\LdapCli\Entry\EntryKind;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\FileReader;

use function array_map;
use function preg_split;
use function sprintf;
use function trim;

/**
 * Reads which members are meant, as typed and from a file with one on each line.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class MemberReader
{
    /**
     * @param list<string> $typed
     *
     * @return list<EntryReference>
     *
     * @throws InvalidInputException
     */
    public function read(
        array $typed,
        ?string $file,
    ): array {
        $members = array_map(
            $this->parse(...),
            $typed,
        );
        if ($file === null) {
            return $members;
        }

        return [
            ...$members,
            ...$this->fromFile($file),
        ];
    }

    /**
     * @return non-empty-list<EntryReference>
     */
    private function fromFile(string $file): array
    {
        $lines = preg_split(
            '/\r\n|\n|\r/',
            FileReader::readTextOrInput(
                $file,
                'members file',
            ),
        ) ?: [];
        $members = [];
        foreach ($lines as $index => $line) {
            $member = trim($line);

            if ($member === '') {
                continue;
            }

            $members[] = $this->parseLine(
                $member,
                $index + 1,
            );
        }
        if ($members === []) {
            throw new InvalidInputException('The members file holds no members.');
        }

        return $members;
    }

    private function parseLine(
        string $line,
        int $number,
    ): EntryReference {
        try {
            return $this->parse($line);
        } catch (InvalidInputException $e) {
            throw new InvalidInputException(
                sprintf(
                    'Line %d of the members file is not valid. %s',
                    $number,
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }
    }

    private function parse(string $member): EntryReference
    {
        return EntryReference::parse(
            EntryKind::Member,
            $member,
        );
    }
}
