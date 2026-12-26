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

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Schema\Definition\PasswordPolicyOid;
use FreeDSx\Ldap\Search\Filters;
use FreeDSx\Ldap\Server\Configuration\Directory\ConfigDn;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySetting;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Throwable;

use function array_column;

/**
 * Reads the password policies a server has, and which one is the default.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class PolicyReader
{
    public const OBJECT_CLASS = PasswordPolicyOid::NAME_PWD_POLICY;

    /**
     * @throws RuntimeException
     */
    public function read(
        LdapClient $client,
        PolicyReference $policy,
    ): Entry {
        try {
            $entry = $client->read(
                $policy->dn,
                [
                    'objectClass',
                    ...array_column(
                        PolicySetting::cases(),
                        'value',
                    ),
                ],
            );
        } catch (Throwable $e) {
            $this->fail(
                $policy->dn,
                $e,
            );
        }
        if ($entry === null) {
            throw new EntryNotFoundException("$policy->dn does not exist, or you cannot read it.");
        }

        $isPolicy = $entry
            ->get('objectClass')
            ?->has(
                self::OBJECT_CLASS,
                caseSensitive: false,
            );
        if ($isPolicy !== true) {
            throw new RuntimeException("$policy->dn is not a password policy.");
        }

        return $entry;
    }

    /**
     * @return list<string> the DNs of the shared policies
     *
     * @throws RuntimeException
     */
    public function shared(LdapClient $client): array
    {
        try {
            $entries = $client->search(Operations::list(
                Filters::equal(
                    'objectClass',
                    self::OBJECT_CLASS,
                ),
                ConfigDn::PasswordPolicies->value,
                'cn',
            ));
        } catch (Throwable $e) {
            $this->fail(
                ConfigDn::PasswordPolicies->value,
                $e,
            );
        }

        $dns = [];
        foreach ($entries as $entry) {
            $dns[] = $entry
                ->getDn()
                ->toString();
        }

        return $dns;
    }

    /**
     * The policy of everyone who has no other, if there is one.
     *
     * @throws RuntimeException
     */
    public function defaultDn(LdapClient $client): ?Dn
    {
        try {
            $dn = $client
                ->read(
                    ConfigDn::Password->value,
                    [PasswordPolicyOid::NAME_FREEDSX_PASSWORD_DEFAULT_POLICY],
                )
                ?->get(PasswordPolicyOid::NAME_FREEDSX_PASSWORD_DEFAULT_POLICY)
                ?->firstValue();
        } catch (Throwable $e) {
            $this->fail(
                ConfigDn::Password->value,
                $e,
            );
        }

        return $dn === null
            ? null
            : new Dn($dn);
    }

    private function fail(
        string $dn,
        Throwable $reason,
    ): never {
        if (ConfigDn::Shared->contains(new Dn($dn)) && PolicyAccessException::isCause($reason)) {
            throw new PolicyAccessException($reason);
        }

        throw new SearchFailedException(
            $dn,
            $reason,
        );
    }
}
