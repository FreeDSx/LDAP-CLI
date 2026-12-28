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
use FreeDSx\Ldap\Entry\Rdn;
use FreeDSx\Ldap\Server\Configuration\Directory\ConfigDn;
use FreeDSx\LdapCli\Exception\InvalidInputException;

use function count;
use function str_contains;

/**
 * Which password policy is meant, by its name among the shared ones or by DN.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class PolicyReference
{
    /**
     * @param string|null $branch the DN of the branch a new policy is for, unless it is shared
     */
    private function __construct(
        public string $dn,
        public ?string $branch = null,
    ) {}

    /**
     * @throws InvalidInputException
     */
    public static function named(string $name): self
    {
        return new self(self::rdn($name) . ',' . ConfigDn::PasswordPolicies->value);
    }

    /**
     * @throws InvalidInputException
     */
    public static function ofBranch(
        string $name,
        string $branch,
    ): self {
        if ($branch === '' || !Dn::isValid($branch)) {
            throw new InvalidInputException('Give --branch a full DN such as ou=staff,dc=example,dc=com.');
        }

        $dn = new Dn($branch);

        if (ConfigDn::Root->contains($dn) || ConfigDn::Shared->contains($dn)) {
            throw new InvalidInputException(
                "$branch holds settings of the server, and cannot have a password policy for the users under it.",
            );
        }

        return new self(
            self::rdn($name) . ",$branch",
            $branch,
        );
    }

    /**
     * Reads a name or a full DN.
     *
     * @throws InvalidInputException
     */
    public static function parse(string $text): self
    {
        if (Dn::isValid($text) && count(new Dn($text)) > 1) {
            return new self($text);
        }
        if (str_contains($text, '=')) {
            throw new InvalidInputException('Give the password policy by name or as a full DN.');
        }

        return self::named($text);
    }

    /**
     * What to type for the policy at a DN, which is the DN itself when no name leads back to it.
     */
    public static function nameOf(string $dn): string
    {
        $policy = new Dn($dn);
        $name = Rdn::unescape($policy
            ->getRdn()
            ->getValue());

        if ($name === '' || str_contains($name, '=')) {
            return $dn;
        }

        return $policy->equals(new Dn(self::named($name)->dn))
            ? $name
            : $dn;
    }

    /**
     * @throws InvalidInputException
     */
    private static function rdn(string $name): string
    {
        if ($name === '') {
            throw new InvalidInputException('The name of the password policy is empty.');
        }
        if (str_contains($name, '=')) {
            throw new InvalidInputException('Give the password policy a name such as staff, and not a DN.');
        }

        return 'cn=' . Rdn::escape($name);
    }
}
