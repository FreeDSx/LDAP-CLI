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

use FreeDSx\Ldap\Control\Control;
use FreeDSx\Ldap\Entry\Attribute;
use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\Entry\Entry;

use function array_filter;
use function array_values;
use function in_array;
use function strtolower;

/**
 * An entry to add, with the controls to send and where it was read from.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class NewEntry
{
    private const PASSWORD_NAMES = [
        'userpassword',
        '2.5.4.35',
    ];

    /**
     * @param list<Control> $controls
     */
    public function __construct(
        public Entry $entry,
        public array $controls = [],
        public ?int $line = null,
    ) {}

    public function dn(): string
    {
        return $this->entry
            ->getDn()
            ->toString();
    }

    /**
     * The same entry, placed below the given DN.
     */
    public function under(string $parentDn): self
    {
        return new self(
            new Entry(
                "{$this->dn()},$parentDn",
                ...$this->entry->getAttributes(),
            ),
            $this->controls,
            $this->line,
        );
    }

    /**
     * What makes the entry impossible to add on any server, if anything.
     */
    public function problem(): ?string
    {
        if ($this->dn() === '' || !Dn::isValid($this->dn())) {
            return 'The DN is not valid';
        }
        foreach ($this->entry->getAttributes() as $attribute) {
            if (!Attribute::isValidDescription($attribute->getDescription())) {
                return 'An attribute name is not valid';
            }
        }

        return null;
    }

    public static function isPassword(Attribute $attribute): bool
    {
        return in_array(
            strtolower($attribute->getName()),
            self::PASSWORD_NAMES,
            true,
        );
    }

    public function hasPassword(): bool
    {
        foreach ($this->entry->getAttributes() as $attribute) {
            if (self::isPassword($attribute)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The password attributes that were named without a value.
     *
     * @return list<Attribute>
     */
    public function missingPasswords(): array
    {
        return array_values(array_filter(
            $this->entry->getAttributes(),
            static fn(Attribute $attribute): bool => self::isPassword($attribute)
                && $attribute->getValues() === [],
        ));
    }
}
