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

namespace FreeDSx\LdapCli\Entry\PasswordPolicy;

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use Throwable;

/**
 * Changes some settings of a password policy, all of them or none.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class PolicyChanger
{
    /**
     * @param array<string, string|null> $values by attribute, where null is for none
     *
     * @throws RuntimeException
     */
    public function change(
        LdapClient $client,
        PolicyReference $policy,
        array $values,
    ): void {
        $changes = [];
        foreach ($values as $attribute => $value) {
            $changes[] = $value === null
                ? Change::replace($attribute)
                : Change::replace(
                    $attribute,
                    $value,
                );
        }

        try {
            $client->sendAndReceive(Operations::modify(
                $policy->dn,
                ...$changes,
            ));
        } catch (Throwable $e) {
            if (PolicyAccessException::isCause($policy->dn, $e)) {
                throw new PolicyAccessException($e);
            }

            throw new EntryChangeFailedException(
                $policy->dn,
                'changed',
                $e,
            );
        }
    }
}
