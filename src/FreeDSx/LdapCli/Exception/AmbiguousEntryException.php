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
 * More than one entry holds the value that was to name a single one.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class AmbiguousEntryException extends RuntimeException
{
    /**
     * @param list<string> $dns
     */
    public function __construct(
        public readonly string $searched,
        public readonly array $dns,
    ) {
        parent::__construct('More than one entry was found.');
    }
}
