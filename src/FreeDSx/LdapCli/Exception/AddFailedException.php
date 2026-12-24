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
use FreeDSx\LdapCli\Entry\NewEntry;
use Throwable;

/**
 * An entry was not added, or the server never said whether it was.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class AddFailedException extends RuntimeException
{
    public function __construct(
        public readonly NewEntry $entry,
        public readonly int $added,
        public readonly Throwable $reason,
    ) {
        parent::__construct(
            'The entry was not added.',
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

    public function isUnchanged(): bool
    {
        return $this->added === 0
            && $this->isRefused();
    }
}
