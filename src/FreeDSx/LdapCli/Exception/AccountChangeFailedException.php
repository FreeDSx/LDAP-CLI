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

use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\Operation\ResultCode;
use Throwable;

/**
 * An account was not unlocked, disabled or enabled, or the server never said whether it was.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class AccountChangeFailedException extends ChangeFailedException
{
    public function __construct(
        public readonly string $dn,
        public readonly string $outcome,
        Throwable $reason,
    ) {
        parent::__construct(
            'The account was not changed.',
            $reason,
        );
    }

    /**
     * Whether the value to remove was not there.
     */
    public function isValueMissing(): bool
    {
        return $this->reason instanceof OperationException
            && $this->reason->getCode() === ResultCode::NO_SUCH_ATTRIBUTE;
    }
}
