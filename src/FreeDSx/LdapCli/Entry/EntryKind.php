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

/**
 * What an entry is wanted for, which decides how it is found by name.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
enum EntryKind: string
{
    case User = 'user';

    case Group = 'group';

    case Member = 'member';

    public function nameAttribute(): string
    {
        return $this === self::Group
            ? 'cn'
            : 'uid';
    }

    /**
     * The object class the entry has to have, if it matters.
     */
    public function objectClass(): ?string
    {
        return $this === self::Group
            ? 'groupOfNames'
            : null;
    }
}
