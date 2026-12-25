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

use function array_intersect;
use function array_map;
use function explode;
use function strtolower;

/**
 * The "name=value" arguments given besides what a command builds itself.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ExtraAttributes
{
    public const COMMON_NAME = [
        'cn',
        'commonname',
        '2.5.4.3',
    ];

    /**
     * @param list<string> $arguments
     */
    public function __construct(public array $arguments) {}

    /**
     * Whether one is given by any of these names, leaving out those with an option such as a language.
     *
     * @param list<string> $names
     */
    public function has(array $names): bool
    {
        return array_intersect(
            $this->names(),
            $names,
        ) !== [];
    }

    /**
     * @param list<string> $names
     */
    public function hasWithAnyOption(array $names): bool
    {
        return array_intersect(
            array_map(
                Attribute::normalizeName(...),
                $this->names(),
            ),
            $names,
        ) !== [];
    }

    public function hasPassword(): bool
    {
        foreach ($this->names() as $name) {
            if (NewEntry::isPassword(new Attribute($name))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return array_map(
            static fn(string $argument): string => strtolower(explode(
                '=',
                $argument,
                2,
            )[0]),
            $this->arguments,
        );
    }
}
