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

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Schema\Definition\ObjectClassOid;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\RuntimeException;

use function iterator_to_array;

/**
 * Stores a new password policy among the shared ones.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class PolicyCreator
{
    public function __construct(private EntryAdder $entries) {}

    /**
     * @throws RuntimeException
     */
    public function create(
        LdapClient $client,
        PolicyReference $policy,
        PolicySettings $settings,
    ): void {
        $entry = Entry::fromArray(
            $policy->dn,
            [
                'objectClass' => [
                    ObjectClassOid::NAME_FREEDSX_SERVER_CONFIG,
                    PolicyReader::OBJECT_CLASS,
                ],
                'cn' => PolicyReference::nameOf($policy->dn),
                'pwdAttribute' => 'userPassword',
                ...$settings->values,
            ],
        );
        try {
            iterator_to_array($this->entries->add(
                $client,
                [new NewEntry($entry)],
            ));
        } catch (AddFailedException $e) {
            if (PolicyAccessException::isCause($policy->dn, $e->reason)) {
                throw new PolicyAccessException($e);
            }

            throw $e;
        }
    }
}
