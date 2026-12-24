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
 * The server referred a search, or a part of it, to another server.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class IncompleteSearchException extends RuntimeException
{
    /**
     * @param list<string> $dns
     */
    public function __construct(
        string $message,
        public readonly array $dns,
    ) {
        parent::__construct($message);
    }
}
