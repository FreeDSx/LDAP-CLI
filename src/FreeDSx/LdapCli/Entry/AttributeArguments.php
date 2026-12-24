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
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\LdapCli\Exception\InvalidInputException;

use function array_values;
use function explode;
use function strtolower;

/**
 * Builds an entry from a DN and "name=value" arguments.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class AttributeArguments
{
    /**
     * Leaves a password attribute given without a value empty.
     *
     * @param list<string> $arguments
     *
     * @throws InvalidInputException
     */
    public function toEntry(
        string $dn,
        array $arguments,
    ): NewEntry {
        if ($arguments === []) {
            throw new InvalidInputException('Give at least one attribute as name=value.');
        }

        $entry = new NewEntry(new Entry(
            $dn,
            ...$this->attributes($arguments),
        ));
        $problem = $entry->problem();
        if ($problem !== null) {
            throw new InvalidInputException("$problem.");
        }

        return $entry;
    }

    /**
     * @param list<string> $arguments
     * @return list<Attribute>
     */
    private function attributes(array $arguments): array
    {
        $attributes = [];
        foreach ($arguments as $argument) {
            $parts = explode(
                '=',
                $argument,
                2,
            );
            $name = $parts[0];
            $value = $parts[1] ?? null;
            $this->assertIsUsable(
                $name,
                $value,
            );

            $attribute = $attributes[strtolower($name)] ??= new Attribute($name);
            if ($value !== null) {
                $attribute->add($value);
            }
        }

        return array_values($attributes);
    }

    private function assertIsUsable(
        string $name,
        ?string $value,
    ): void {
        $isPassword = $name !== '' && NewEntry::isPassword(new Attribute($name));
        if ($name === '' || ($value === null && !$isPassword)) {
            throw new InvalidInputException('Write each attribute as name=value.');
        }
        if ($value !== null && $isPassword) {
            throw new InvalidInputException(
                'A password given as an argument is not secure. '
                . "Give $name without a value to be asked for it, or use --ldif.",
            );
        }
    }
}
