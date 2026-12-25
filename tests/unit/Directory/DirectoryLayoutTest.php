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

namespace Tests\Unit\FreeDSx\LdapCli\Directory;

use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DirectoryLayoutTest extends TestCase
{
    private const BASE_DN = 'dc=example,dc=com';

    #[DataProvider('invalidPathProvider')]
    public function test_it_should_refuse_a_users_path_that_cannot_be_below_the_base_dn(
        string $path,
        string $problem,
    ): void {
        $this->expectExceptionObject(new InvalidInputException("The users path $problem"));

        new DirectoryLayout(
            self::BASE_DN,
            usersPath: $path,
        );
    }

    #[DataProvider('invalidPathProvider')]
    public function test_it_should_refuse_a_groups_path_that_cannot_be_below_the_base_dn(
        string $path,
        string $problem,
    ): void {
        $this->expectExceptionObject(new InvalidInputException("The groups path $problem"));

        new DirectoryLayout(
            self::BASE_DN,
            groupsPath: $path,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPathProvider(): iterable
    {
        yield 'nothing' => [
            '',
            'is not valid.',
        ];
        yield 'not a DN' => [
            'staff',
            'is not valid.',
        ];
        yield 'the whole DN' => [
            'ou=staff,DC=example, dc=com',
            'ends with the base DN. Leave that part off.',
        ];
        yield 'the base DN itself' => [
            self::BASE_DN,
            'ends with the base DN. Leave that part off.',
        ];
    }

    public function test_it_should_keep_users_and_groups_apart(): void
    {
        $layout = new DirectoryLayout(
            self::BASE_DN,
            'ou=staff',
            'ou=teams',
        );

        self::assertSame(
            'ou=staff,dc=example,dc=com',
            $layout->usersDn(),
        );
        self::assertSame(
            'ou=teams,dc=example,dc=com',
            $layout->groupsDn(),
        );
    }

    public function test_it_should_not_choose_a_location_for_users(): void
    {
        $this->expectExceptionObject(new InvalidInputException(
            'There is no location for users. Use --base-dn and --users-path, or save them with profile:set.',
        ));

        (new DirectoryLayout(self::BASE_DN))->usersDn();
    }

    public function test_it_should_not_choose_a_location_for_groups(): void
    {
        $this->expectExceptionObject(new InvalidInputException(
            'There is no location for groups. Use --base-dn and --groups-path, or save them with profile:set.',
        ));

        (new DirectoryLayout(self::BASE_DN))->groupsDn();
    }
}
