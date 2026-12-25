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
use FreeDSx\LdapCli\Entry\NewEntry;
use Throwable;

/**
 * An entry was not added, or the server never said whether it was.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class AddFailedException extends ChangeFailedException
{
    public function __construct(
        public readonly NewEntry $entry,
        public readonly int $added,
        Throwable $reason,
    ) {
        parent::__construct(
            'The entry was not added.',
            $reason,
        );
    }

    public function isUnchanged(): bool
    {
        return $this->added === 0
            && parent::isUnchanged();
    }

    public function isParentMissing(): bool
    {
        return $this->reason instanceof OperationException
            && $this->reason->getCode() === ResultCode::NO_SUCH_OBJECT;
    }
}
