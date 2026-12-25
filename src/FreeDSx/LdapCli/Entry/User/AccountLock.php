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

namespace FreeDSx\LdapCli\Entry\User;

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Schema\Definition\PasswordPolicyOid;

use function str_starts_with;

/**
 * What keeps an account from logging in: too many failed logins, or being disabled.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class AccountLock
{
    public const ATTRIBUTE = PasswordPolicyOid::NAME_PWD_ACCOUNT_LOCKED_TIME;

    public const DISABLED = PasswordPolicyOid::PERMANENT_LOCK_SENTINEL;

    private const YEAR_ZERO = '0000';

    /**
     * @param array<string> $values
     */
    private function __construct(public array $values) {}

    public static function of(?Entry $entry): self
    {
        return new self($entry?->get(self::ATTRIBUTE)?->getValues() ?? []);
    }

    public function isDisabled(): bool
    {
        foreach ($this->values as $value) {
            // The disabled time has several spellings, and no real lockout is in the year zero.
            if (str_starts_with($value, self::YEAR_ZERO)) {
                return true;
            }
        }

        return false;
    }

    public function isLockedOut(): bool
    {
        return $this->values !== []
            && !$this->isDisabled();
    }
}
