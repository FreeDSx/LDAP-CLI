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
use FreeDSx\Ldap\Exception\ReferralException;
use Throwable;

/**
 * A change was not made, or the server never said whether it was.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
abstract class ChangeFailedException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly Throwable $reason,
    ) {
        parent::__construct(
            $message,
            previous: $reason,
        );
    }

    /**
     * Whether the server answered, as opposed to the outcome being unknown.
     */
    public function isRefused(): bool
    {
        return $this->reason instanceof OperationException
            || $this->reason instanceof ReferralException;
    }

    /**
     * Whether nothing at all was changed by the command.
     */
    public function isUnchanged(): bool
    {
        return $this->isRefused();
    }
}
