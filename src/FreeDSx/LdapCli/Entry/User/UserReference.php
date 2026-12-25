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

use FreeDSx\Ldap\Entry\Attribute;
use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\LdapCli\Exception\InvalidInputException;

use function count;
use function explode;
use function str_contains;

/**
 * Which user is meant, by DN or by a value to search for.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class UserReference
{
    private function __construct(
        public ?string $dn,
        public string $attribute = '',
        public string $value = '',
    ) {}

    /**
     * Reads a full DN, "name=value" or a username.
     *
     * @throws InvalidInputException
     */
    public static function parse(string $text): self
    {
        if ($text === '') {
            throw new InvalidInputException('The user is empty.');
        }
        // A DN with a single part looks the same as a name and value, and no user is at the top of a directory.
        if (Dn::isValid($text) && count(new Dn($text)) > 1) {
            return new self($text);
        }
        if (!str_contains($text, '=')) {
            return new self(
                null,
                'uid',
                $text,
            );
        }

        return self::fromPair($text);
    }

    private static function fromPair(string $text): self
    {
        [$attribute, $value] = explode(
            '=',
            $text,
            2,
        );
        if ($value === '' || !Attribute::isValidDescription($attribute)) {
            throw new InvalidInputException('Give the user as a username, name=value or a full DN.');
        }

        return new self(
            null,
            $attribute,
            $value,
        );
    }
}
