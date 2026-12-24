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
 * A password was not changed, or the server never said whether it was.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class PasswordChangeFailedException extends ChangeFailedException
{
    public function __construct(
        public readonly string $dn,
        Throwable $reason,
    ) {
        parent::__construct(
            'The password was not changed.',
            $reason,
        );
    }
}
