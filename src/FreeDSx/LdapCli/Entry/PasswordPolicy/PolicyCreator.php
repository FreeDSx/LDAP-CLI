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
use FreeDSx\Ldap\Entry\Rdn;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Schema\Definition\AttributeTypeOid;
use FreeDSx\Ldap\Schema\Definition\ObjectClassOid;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;

use function iterator_to_array;

/**
 * Stores a new password policy, among the shared ones or for a branch.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class PolicyCreator
{
    /**
     * Covers everything under the branch, while a policy without it covers nothing.
     */
    private const WHOLE_BRANCH = '{ }';

    public function __construct(
        private EntryAdder $entries,
        private BranchPreparer $branches,
    ) {}

    /**
     * @throws RuntimeException
     */
    public function create(
        LdapClient $client,
        PolicyReference $policy,
        PolicySettings $settings,
    ): void {
        $isBranchChanged = $policy->branch !== null && $this->branches->prepare(
            $client,
            $policy->branch,
        );
        try {
            $this->add(
                $client,
                $policy,
                $settings,
            );
        } catch (AddFailedException $e) {
            if (!$isBranchChanged) {
                throw $e;
            }

            throw new UnfinishedChangeException(
                "$policy->branch was given an administrativeRole before that.",
                previous: $e,
            );
        }
    }

    private function add(
        LdapClient $client,
        PolicyReference $policy,
        PolicySettings $settings,
    ): void {
        $entry = $this->entry(
            $policy,
            $settings,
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

    private function entry(
        PolicyReference $policy,
        PolicySettings $settings,
    ): Entry {
        $name = (new Dn($policy->dn))
            ->getRdn()
            ->getValue();
        $placement = $policy->branch === null
            ? [
                'objectClass' => [
                    ObjectClassOid::NAME_FREEDSX_SERVER_CONFIG,
                    PolicyReader::OBJECT_CLASS,
                ],
            ]
            : [
                'objectClass' => [
                    ObjectClassOid::NAME_SUBENTRY,
                    PolicyReader::OBJECT_CLASS,
                ],
                AttributeTypeOid::NAME_SUBTREE_SPECIFICATION => self::WHOLE_BRANCH,
            ];

        return Entry::fromArray(
            $policy->dn,
            [
                ...$placement,
                'cn' => Rdn::unescape($name),
                'pwdAttribute' => 'userPassword',
                ...$settings->values,
            ],
        );
    }
}
