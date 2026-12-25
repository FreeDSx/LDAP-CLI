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

use FreeDSx\Ldap\Entry\Attribute;
use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\LdapCli\Exception\InvalidInputException;

use function count;
use function explode;
use function str_contains;

/**
 * Which entry is meant, by DN or by a value to search for.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class EntryReference
{
    private function __construct(
        public EntryKind $kind,
        public ?string $dn,
        public string $attribute = '',
        public string $value = '',
    ) {}

    /**
     * Reads a full DN, "name=value" or a name.
     *
     * @throws InvalidInputException
     */
    public static function parse(
        EntryKind $kind,
        string $text,
    ): self {
        if ($text === '') {
            throw new InvalidInputException("The $kind->value is empty.");
        }
        // A DN with a single part looks the same as a name and value, and none of these are at the top of a directory.
        if (Dn::isValid($text) && count(new Dn($text)) > 1) {
            return new self(
                $kind,
                $text,
            );
        }
        if (!str_contains($text, '=')) {
            return new self(
                $kind,
                null,
                $kind->nameAttribute(),
                $text,
            );
        }

        return self::fromPair(
            $kind,
            $text,
        );
    }

    /**
     * The value to search for, as "name=value".
     */
    public function searched(): string
    {
        return "$this->attribute=$this->value";
    }

    private static function fromPair(
        EntryKind $kind,
        string $text,
    ): self {
        [$attribute, $value] = explode(
            '=',
            $text,
            2,
        );
        if ($value === '' || !Attribute::isValidDescription($attribute)) {
            throw new InvalidInputException("Give the $kind->value by name, as attribute=value or as a full DN.");
        }

        return new self(
            $kind,
            null,
            $attribute,
            $value,
        );
    }
}
