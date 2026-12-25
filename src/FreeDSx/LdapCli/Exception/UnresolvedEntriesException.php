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

namespace FreeDSx\LdapCli\Exception;

/**
 * Some of the entries to use were not found, which was known before anything was changed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class UnresolvedEntriesException extends RuntimeException
{
    /**
     * @param non-empty-list<EntryNotFoundException|AmbiguousEntryException> $failures
     */
    public function __construct(public readonly array $failures)
    {
        parent::__construct('Some entries were not found.');
    }
}
