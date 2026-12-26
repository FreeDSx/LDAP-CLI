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

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Server\Configuration\Directory\ConfigDn;
use Throwable;

/**
 * The account that is logged in may not see or change the shared password policies.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class PolicyAccessException extends RuntimeException
{
    public function __construct(Throwable $reason)
    {
        parent::__construct(
            'Only the manager of the server can see or change its shared password policies. '
            . 'Give the DN of the manager with --bind-dn.',
            previous: $reason,
        );
    }

    public static function isCause(
        string $dn,
        Throwable $reason,
    ): bool {
        return $reason instanceof OperationException
            && $reason->getCode() === ResultCode::INSUFFICIENT_ACCESS_RIGHTS
            && ConfigDn::Shared->contains(new Dn($dn));
    }
}
