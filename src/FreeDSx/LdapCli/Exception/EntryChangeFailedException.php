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
 * An entry was not changed, or the server never said whether it was.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class EntryChangeFailedException extends ChangeFailedException
{
    /**
     * @param int $changedBefore how many other entries the command had already changed
     */
    public function __construct(
        public readonly string $dn,
        public readonly string $outcome,
        Throwable $reason,
        public readonly int $changedBefore = 0,
    ) {
        parent::__construct(
            'The entry was not changed.',
            $reason,
        );
    }

    public function isUnchanged(): bool
    {
        return $this->changedBefore === 0
            && parent::isUnchanged();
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
