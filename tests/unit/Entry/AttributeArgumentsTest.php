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

use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttributeArgumentsTest extends TestCase
{
    private const DN = 'cn=amy,dc=example,dc=com';

    private AttributeArguments $subject;

    protected function setUp(): void
    {
        $this->subject = new AttributeArguments();
    }

    public function test_it_should_group_the_values_of_a_repeated_name(): void
    {
        $entry = $this->subject->toEntry(
            self::DN,
            [
                'description=a=b',
                'cn;lang-en=Amy',
                'Description=',
                '2.5.4.20=555',
            ],
        );

        self::assertSame(
            [
                'description' => [
                    'a=b',
                    '',
                ],
                'cn;lang-en' => ['Amy'],
                '2.5.4.20' => ['555'],
            ],
            $entry->entry->toArray(),
        );
    }

    public function test_it_should_leave_a_password_without_a_value_to_be_asked_for(): void
    {
        $entry = $this->subject->toEntry(
            self::DN,
            [
                'cn=amy',
                'userPassword',
            ],
        );

        self::assertTrue($entry->hasPassword());
        self::assertCount(
            1,
            $entry->missingPasswords(),
        );
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invalidArgumentsProvider')]
    public function test_it_should_refuse_what_is_not_an_entry(
        string $dn,
        array $arguments,
    ): void {
        $this->expectException(InvalidInputException::class);

        $this->subject->toEntry(
            $dn,
            $arguments,
        );
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function invalidArgumentsProvider(): iterable
    {
        yield 'an empty DN' => [
            '',
            ['cn=amy'],
        ];
        yield 'an invalid DN' => [
            'amy',
            ['cn=amy'],
        ];
        yield 'no attributes' => [
            self::DN,
            [],
        ];
        yield 'no separator' => [
            self::DN,
            ['cn'],
        ];
        yield 'no name' => [
            self::DN,
            ['=amy'],
        ];
        yield 'a space after the name' => [
            self::DN,
            ['userPassword =secret'],
        ];
        yield 'a password' => [
            self::DN,
            ['USERPASSWORD=secret'],
        ];
        yield 'a password with an option' => [
            self::DN,
            ['userPassword;x-old=secret'],
        ];
        yield 'a password by OID' => [
            self::DN,
            ['2.5.4.35=secret'],
        ];
        yield 'an OID with a prefix' => [
            self::DN,
            ['oid.2.5.4.35=secret'],
        ];
    }
}
