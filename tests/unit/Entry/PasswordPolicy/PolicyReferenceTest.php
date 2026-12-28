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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\PasswordPolicy;

use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PolicyReferenceTest extends TestCase
{
    #[DataProvider('textProvider')]
    public function test_it_should_take_a_name_or_a_full_dn(
        string $text,
        string $dn,
    ): void {
        self::assertSame(
            $dn,
            PolicyReference::parse($text)->dn,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textProvider(): iterable
    {
        yield 'a name' => [
            'staff',
            'cn=staff,cn=password policies,cn=shared',
        ];
        yield 'a name that has to be escaped' => [
            'staff, (old)',
            'cn=staff\2c (old),cn=password policies,cn=shared',
        ];
        yield 'a full DN' => [
            'cn=staff,ou=policies,dc=example,dc=com',
            'cn=staff,ou=policies,dc=example,dc=com',
        ];
    }

    #[DataProvider('refusedProvider')]
    public function test_it_should_refuse_what_is_neither(
        string $text,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        PolicyReference::parse($text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'nothing' => [
            '',
            'The name of the password policy is empty.',
        ];
        yield 'an attribute and value' => [
            'cn=staff',
            'Give the password policy by name or as a full DN.',
        ];
    }

    public function test_it_should_not_take_a_dn_for_the_name_of_a_new_policy(): void
    {
        $this->expectExceptionObject(new InvalidInputException(
            'Give the password policy a name such as staff, and not a DN.',
        ));

        PolicyReference::named('cn=staff,ou=policies,dc=example,dc=com');
    }

    public function test_it_should_name_a_policy_under_its_branch(): void
    {
        $policy = PolicyReference::ofBranch(
            'staff, (old)',
            'ou=staff,dc=example,dc=com',
        );

        self::assertSame(
            'cn=staff\2c (old),ou=staff,dc=example,dc=com',
            $policy->dn,
        );
        self::assertSame(
            'ou=staff,dc=example,dc=com',
            $policy->branch,
        );
    }

    #[DataProvider('refusedBranchProvider')]
    public function test_it_should_refuse_a_branch_that_cannot_hold_users(
        string $branch,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        PolicyReference::ofBranch(
            'staff',
            $branch,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedBranchProvider(): iterable
    {
        yield 'nothing' => [
            '',
            'Give --branch a full DN such as ou=staff,dc=example,dc=com.',
        ];
        yield 'a name' => [
            'staff',
            'Give --branch a full DN such as ou=staff,dc=example,dc=com.',
        ];
        yield 'the manager' => [
            'CN=Manager, cn=config',
            'CN=Manager, cn=config holds settings of the server, '
            . 'and cannot have a password policy for the users under it.',
        ];
        yield 'the shared settings' => [
            'cn=shared',
            'cn=shared holds settings of the server, and cannot have a password policy for the users under it.',
        ];
    }

    public function test_it_should_return_a_name_as_it_is_typed(): void
    {
        self::assertSame(
            'staff, (old)',
            PolicyReference::nameOf(PolicyReference::named('staff, (old)')->dn),
        );
    }

    #[DataProvider('unnamedProvider')]
    public function test_it_should_return_the_dn_when_no_name_leads_back_to_it(string $dn): void
    {
        self::assertSame(
            $dn,
            PolicyReference::nameOf($dn),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unnamedProvider(): iterable
    {
        yield 'a name with an equals sign' => ['cn=a=b,cn=password policies,cn=shared'];
        yield 'a name of two parts' => [
            'cn=staff+pwdAttribute=userPassword,cn=password policies,cn=shared',
        ];
        yield 'a policy kept somewhere else' => ['cn=staff,ou=policies,dc=example,dc=com'];
    }
}
