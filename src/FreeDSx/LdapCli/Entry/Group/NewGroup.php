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

use FreeDSx\Ldap\Entry\Rdn;
use FreeDSx\LdapCli\Entry\ExtraAttributes;
use FreeDSx\LdapCli\Exception\InvalidInputException;

/**
 * A group to create, before it is known where.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class NewGroup
{
    /**
     * @throws InvalidInputException
     */
    public function __construct(
        private string $name,
        private ?string $description = null,
        private ExtraAttributes $attributes = new ExtraAttributes([]),
    ) {
        if ($name === '') {
            throw new InvalidInputException('The name of the group is empty.');
        }
        if ($description === '') {
            throw new InvalidInputException('The description cannot be empty.');
        }
        if ($attributes->has(ExtraAttributes::COMMON_NAME)) {
            throw new InvalidInputException('The name of the group is the cn. It cannot be given again.');
        }
        if ($attributes->hasPassword()) {
            throw new InvalidInputException('A group cannot have a password.');
        }
    }

    public function rdn(): string
    {
        return 'cn=' . Rdn::escape($this->name);
    }

    /**
     * Every attribute as "name=value".
     *
     * @return list<string>
     */
    public function toArguments(): array
    {
        return [
            'objectClass=groupOfNames',
            "cn=$this->name",
            ...($this->description === null ? [] : ["description=$this->description"]),
            ...$this->attributes->arguments,
        ];
    }
}
