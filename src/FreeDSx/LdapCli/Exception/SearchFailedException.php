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

use Throwable;

/**
 * A search failed, which never changes anything.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class SearchFailedException extends RuntimeException
{
    public function __construct(
        public readonly string $baseDn,
        public readonly Throwable $reason,
    ) {
        parent::__construct(
            'The search failed.',
            previous: $reason,
        );
    }
}
