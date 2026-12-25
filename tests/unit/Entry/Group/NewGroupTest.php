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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\Group;

use FreeDSx\LdapCli\Entry\ExtraAttributes;
use FreeDSx\LdapCli\Entry\Group\NewGroup;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NewGroupTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('groupProvider')]
    public function test_it_should_only_have_the_attributes_that_were_given(
        NewGroup $group,
        array $expected,
    ): void {
        self::assertSame(
            $expected,
            $group->toArguments(),
        );
    }

    /**
     * @return iterable<string, array{NewGroup, list<string>}>
     */
    public static function groupProvider(): iterable
    {
        yield 'only a name' => [
            new NewGroup('developers'),
            [
                'objectClass=groupOfNames',
                'cn=developers',
            ],
        ];
        yield 'everything' => [
            new NewGroup(
                'developers',
                'Development team',
                new ExtraAttributes([
                    'cn;lang-fr=développeurs',
                    'ou=Engineering',
                ]),
            ),
            [
                'objectClass=groupOfNames',
                'cn=developers',
                'description=Development team',
                'cn;lang-fr=développeurs',
                'ou=Engineering',
            ],
        ];
    }

    public function test_it_should_escape_the_name_in_the_dn(): void
    {
        self::assertSame(
            'cn=sales\2cou=admins',
            (new NewGroup('sales,ou=admins'))->rdn(),
        );
    }

    /**
     * @param list<string> $attributes
     */
    #[DataProvider('invalidGroupProvider')]
    public function test_it_should_refuse_a_group_it_cannot_create(
        string $name,
        ?string $description,
        array $attributes,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        new NewGroup(
            $name,
            $description,
            new ExtraAttributes($attributes),
        );
    }

    /**
     * @return iterable<string, array{string, string|null, list<string>, string}>
     */
    public static function invalidGroupProvider(): iterable
    {
        yield 'no name' => [
            '',
            null,
            [],
            'The name of the group is empty.',
        ];
        yield 'an empty description' => [
            'developers',
            '',
            [],
            'The description cannot be empty.',
        ];
        yield 'another name' => [
            'developers',
            null,
            ['commonName=devs'],
            'The name of the group is the cn. It cannot be given again.',
        ];
        yield 'a password' => [
            'developers',
            null,
            ['userPassword'],
            'A group cannot have a password.',
        ];
    }
}
