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
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        new DirectoryLayout(
            self::BASE_DN,
            $path,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPathProvider(): iterable
    {
        yield 'nothing' => [
            '',
            'The users path is not valid.',
        ];
        yield 'not a DN' => [
            'staff',
            'The users path is not valid.',
        ];
        yield 'the whole DN' => [
            'ou=staff,DC=example, dc=com',
            'The users path ends with the base DN. Leave that part off.',
        ];
        yield 'the base DN itself' => [
            self::BASE_DN,
            'The users path ends with the base DN. Leave that part off.',
        ];
    }
}
