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

namespace Tests\Unit\FreeDSx\LdapCli\Entry;

use FreeDSx\LdapCli\Entry\EntryKind;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EntryReferenceTest extends TestCase
{
    #[DataProvider('dnProvider')]
    public function test_it_should_take_a_dn_of_several_parts_as_it_is(string $text): void
    {
        self::assertSame(
            $text,
            EntryReference::parse(
                EntryKind::User,
                $text,
            )->dn,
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
        EntryKind $kind,
        string $text,
        string $attribute,
        string $value,
    ): void {
        $reference = EntryReference::parse(
            $kind,
            $text,
        );

        self::assertNull($reference->dn);
        self::assertSame(
            $attribute,
            $reference->attribute,
        );
        self::assertSame(
            $value,
            $reference->value,
        );
    }

    /**
     * @return iterable<string, array{EntryKind, string, string, string}>
     */
    public static function searchProvider(): iterable
    {
        yield 'a username' => [
            EntryKind::User,
            'amy',
            'uid',
            'amy',
        ];
        yield 'a member by username' => [
            EntryKind::Member,
            'amy',
            'uid',
            'amy',
        ];
        yield 'a group name' => [
            EntryKind::Group,
            'developers',
            'cn',
            'developers',
        ];
        yield 'a username with a comma' => [
            EntryKind::User,
            'lee, bob',
            'uid',
            'lee, bob',
        ];
        yield 'a pair that is also a DN of one part' => [
            EntryKind::User,
            'cn=Amy Lee',
            'cn',
            'Amy Lee',
        ];
        yield 'a name with a comma' => [
            EntryKind::User,
            'cn=Lee, Amy (Sales)',
            'cn',
            'Lee, Amy (Sales)',
        ];
        yield 'a value with an equals sign' => [
            EntryKind::User,
            'description=a=b',
            'description',
            'a=b',
        ];
    }

    #[DataProvider('invalidProvider')]
    public function test_it_should_refuse_what_names_nothing(
        EntryKind $kind,
        string $text,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        EntryReference::parse(
            $kind,
            $text,
        );
    }

    /**
     * @return iterable<string, array{EntryKind, string, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'nothing' => [
            EntryKind::User,
            '',
            'The user is empty.',
        ];
        yield 'no value' => [
            EntryKind::User,
            'uid=',
            'Give the user by name, as attribute=value or as a full DN.',
        ];
        yield 'no name' => [
            EntryKind::Member,
            '=amy',
            'Give the member by name, as attribute=value or as a full DN.',
        ];
        yield 'an invalid name' => [
            EntryKind::Group,
            'first name=Amy',
            'Give the group by name, as attribute=value or as a full DN.',
        ];
    }
}
