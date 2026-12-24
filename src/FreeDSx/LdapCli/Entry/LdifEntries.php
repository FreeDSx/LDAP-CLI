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

use FreeDSx\Ldap\Exception\LdifParseException;
use FreeDSx\Ldap\Ldif\LdifChangeRecord;
use FreeDSx\Ldap\Ldif\LdifChanges;
use FreeDSx\Ldap\Operation\Request\AddRequest;
use FreeDSx\LdapCli\Exception\InvalidInputException;

use function file_get_contents;
use function is_dir;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Reads the entries of an LDIF, refusing it whole when any record cannot be added.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class LdifEntries
{
    private const UTF8_MARK = "\u{FEFF}";

    private const UTF16_MARKS = [
        "\xFF\xFE",
        "\xFE\xFF",
    ];

    /**
     * @return non-empty-list<NewEntry>
     *
     * @throws InvalidInputException
     */
    public function fromFile(string $file): array
    {
        $ldif = $file === '' || is_dir($file)
            ? false
            : @file_get_contents($file);
        if ($ldif === false) {
            throw new InvalidInputException('The LDIF cannot be read.');
        }

        return $this->fromString($ldif);
    }

    /**
     * @return non-empty-list<NewEntry>
     *
     * @throws InvalidInputException
     */
    public function fromString(string $ldif): array
    {
        $entries = [];
        foreach ($this->parse($ldif) as $record) {
            $entries[] = $this->toEntry($record);
        }
        if ($entries === []) {
            throw new InvalidInputException('The LDIF holds no entries.');
        }

        return $entries;
    }

    private function parse(string $ldif): LdifChanges
    {
        foreach (self::UTF16_MARKS as $mark) {
            if (str_starts_with($ldif, $mark)) {
                throw new InvalidInputException('The LDIF is encoded as UTF-16. Save it as UTF-8.');
            }
        }
        if (str_starts_with($ldif, self::UTF8_MARK)) {
            $ldif = substr(
                $ldif,
                strlen(self::UTF8_MARK),
            );
        }

        try {
            return LdifChanges::fromString($ldif);
        } catch (LdifParseException $e) {
            throw new InvalidInputException(
                $e->getMessage(),
                previous: $e,
            );
        }
    }

    private function toEntry(LdifChangeRecord $record): NewEntry
    {
        $request = $record->request;
        if (!$request instanceof AddRequest) {
            throw new InvalidInputException(sprintf(
                'The LDIF holds a change other than an add (LDIF line %d).',
                $record->line,
            ));
        }

        $entry = new NewEntry(
            $request->getEntry(),
            $record->controls,
            $record->line,
        );
        $problem = $entry->problem();
        if ($problem !== null) {
            throw new InvalidInputException(sprintf(
                '%s (LDIF line %d).',
                $problem,
                $record->line,
            ));
        }

        return $entry;
    }
}
