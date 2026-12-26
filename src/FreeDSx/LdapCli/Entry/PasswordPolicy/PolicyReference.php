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
    private function __construct(public string $dn) {}

    /**
     * @throws InvalidInputException
     */
    public static function named(string $name): self
    {
        if ($name === '') {
            throw new InvalidInputException('The name of the password policy is empty.');
        }
        if (str_contains($name, '=')) {
            throw new InvalidInputException('Give the password policy a name such as staff, and not a DN.');
        }

        return new self('cn=' . Rdn::escape($name) . ',' . ConfigDn::PasswordPolicies->value);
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
}
