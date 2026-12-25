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

use FreeDSx\LdapCli\Entry\User\UserReference;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserReferenceTest extends TestCase
{
    #[DataProvider('dnProvider')]
    public function test_it_should_take_a_dn_of_several_parts_as_it_is(string $text): void
    {
        self::assertSame(
            $text,
            UserReference::parse($text)->dn,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dnProvider(): iterable
    {
        yield 'plain' => ['uid=amy,ou=staff,dc=example,dc=com'];
        yield 'with spaces' => ['uid=amy, ou=staff, dc=example, dc=com'];
        yield 'with an escaped comma' => ['uid=lee\2c bob,ou=staff,dc=example,dc=com'];
    }

    #[DataProvider('searchProvider')]
    public function test_it_should_search_for_anything_else(
        string $text,
        string $attribute,
        string $value,
    ): void {
        $user = UserReference::parse($text);

        self::assertNull($user->dn);
        self::assertSame(
            $attribute,
            $user->attribute,
        );
        self::assertSame(
            $value,
            $user->value,
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function searchProvider(): iterable
    {
        yield 'a username' => [
            'amy',
            'uid',
            'amy',
        ];
        yield 'a username with a comma' => [
            'lee, bob',
            'uid',
            'lee, bob',
        ];
        yield 'a pair that is also a DN of one part' => [
            'cn=Amy Lee',
            'cn',
            'Amy Lee',
        ];
        yield 'a name with a comma' => [
            'cn=Lee, Amy (Sales)',
            'cn',
            'Lee, Amy (Sales)',
        ];
        yield 'a value with an equals sign' => [
            'description=a=b',
            'description',
            'a=b',
        ];
    }

    #[DataProvider('invalidProvider')]
    public function test_it_should_refuse_what_names_no_one(
        string $text,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        UserReference::parse($text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'nothing' => [
            '',
            'The user is empty.',
        ];
        yield 'no value' => [
            'uid=',
            'Give the user as a username, name=value or a full DN.',
        ];
        yield 'no name' => [
            '=amy',
            'Give the user as a username, name=value or a full DN.',
        ];
        yield 'an invalid name' => [
            'first name=Amy',
            'Give the user as a username, name=value or a full DN.',
        ];
    }
}
