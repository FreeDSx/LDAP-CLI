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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\User;

use FreeDSx\LdapCli\Entry\ExtraAttributes;
use FreeDSx\LdapCli\Entry\User\NewUser;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function in_array;

final class NewUserTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('userProvider')]
    public function test_it_should_build_the_full_name_unless_one_was_given(
        NewUser $user,
        array $expected,
    ): void {
        self::assertSame(
            $expected,
            $user->toArguments(),
        );
    }

    /**
     * @return iterable<string, array{NewUser, list<string>}>
     */
    public static function userProvider(): iterable
    {
        yield 'only a last name' => [
            new NewUser(
                'amy',
                'Lee',
            ),
            [
                'objectClass=inetOrgPerson',
                'uid=amy',
                'sn=Lee',
                'cn=Lee',
            ],
        ];
        yield 'every option' => [
            new NewUser(
                'amy',
                'Lee',
                'Amy',
                'amy@example.com',
                new ExtraAttributes(['title=Engineer']),
            ),
            [
                'objectClass=inetOrgPerson',
                'uid=amy',
                'sn=Lee',
                'givenName=Amy',
                'mail=amy@example.com',
                'cn=Amy Lee',
                'title=Engineer',
            ],
        ];
        yield 'another full name' => [
            new NewUser(
                'amy',
                'Lee',
                attributes: new ExtraAttributes(['CN=Dr. Amy Lee']),
            ),
            [
                'objectClass=inetOrgPerson',
                'uid=amy',
                'sn=Lee',
                'CN=Dr. Amy Lee',
            ],
        ];
    }

    #[DataProvider('fullNameProvider')]
    public function test_it_should_only_leave_out_the_full_name_for_one_without_options(
        string $attribute,
        bool $isBuilt,
    ): void {
        $user = new NewUser(
            'amy',
            'Lee',
            attributes: new ExtraAttributes([$attribute]),
        );

        self::assertSame(
            $isBuilt,
            in_array(
                'cn=Lee',
                $user->toArguments(),
                true,
            ),
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function fullNameProvider(): iterable
    {
        yield 'its long name' => [
            'commonName=Amy',
            false,
        ];
        yield 'its OID' => [
            '2.5.4.3=Amy',
            false,
        ];
        yield 'one in another language' => [
            'cn;lang-fr=Aimée',
            true,
        ];
    }

    public function test_it_should_escape_the_username_in_the_dn(): void
    {
        $user = new NewUser(
            'amy,ou=admins',
            'Lee',
        );

        self::assertSame(
            'uid=amy\2cou=admins',
            $user->rdn(),
        );
    }

    /**
     * @param list<string> $attributes
     */
    #[DataProvider('invalidUserProvider')]
    public function test_it_should_refuse_a_user_it_cannot_create(
        string $uid,
        string $lastName,
        array $attributes,
        string $message,
    ): void {
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        new NewUser(
            $uid,
            $lastName,
            attributes: new ExtraAttributes($attributes),
        );
    }

    /**
     * @return iterable<string, array{string, string, list<string>, string}>
     */
    public static function invalidUserProvider(): iterable
    {
        yield 'no username' => [
            '',
            'Lee',
            [],
            'The username is empty.',
        ];
        yield 'no last name' => [
            'amy',
            '',
            [],
            'Use --last-name.',
        ];
        yield 'another uid' => [
            'amy',
            'Lee',
            ['UID=bob'],
            'The username is the uid.',
        ];
        yield 'another uid with an option' => [
            'amy',
            'Lee',
            ['uid;lang-en=bob'],
            'The username is the uid.',
        ];
        yield 'another uid by its long name' => [
            'amy',
            'Lee',
            ['userid=bob'],
            'The username is the uid.',
        ];
        yield 'another uid by its OID' => [
            'amy',
            'Lee',
            ['0.9.2342.19200300.100.1.1=bob'],
            'The username is the uid.',
        ];
        yield 'a typed password' => [
            'amy',
            'Lee',
            ['userPassword=secret'],
            'The password cannot be given as an attribute.',
        ];
        yield 'a password to be asked for' => [
            'amy',
            'Lee',
            ['userPassword'],
            'The password cannot be given as an attribute.',
        ];
    }
}
