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
 * The server did not say which account is logged in, and nothing was changed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class IdentityFailedException extends RuntimeException
{
    public function __construct(public readonly Throwable $reason)
    {
        parent::__construct(
            'The logged in account is not known.',
            previous: $reason,
        );
    }
}
