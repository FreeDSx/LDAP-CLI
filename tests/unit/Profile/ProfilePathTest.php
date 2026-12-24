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

namespace Tests\Unit\FreeDSx\LdapCli\Profile;

use FreeDSx\LdapCli\Profile\ProfilePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProfilePathTest extends TestCase
{
    private const APP_DATA = 'C:\Users\amy\AppData\Roaming';

    private const ENVIRONMENT = [
        'HOME' => '/home/amy',
        'APPDATA' => self::APP_DATA,
    ];

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('environmentProvider')]
    public function test_it_should_find_the_config_file(
        array $environment,
        bool $isWindows,
        ?string $expected,
    ): void {
        $subject = new ProfilePath(
            $environment,
            $isWindows,
        );

        self::assertSame(
            $expected,
            $subject->find(),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, bool, string|null}>
     */
    public static function environmentProvider(): iterable
    {
        yield 'the home directory' => [
            self::ENVIRONMENT,
            false,
            '/home/amy/.config/freedsx-ldap/config.json',
        ];
        yield 'a chosen config directory' => [
            ['XDG_CONFIG_HOME' => '/etc/amy'] + self::ENVIRONMENT,
            false,
            '/etc/amy/freedsx-ldap/config.json',
        ];
        yield 'a relative config directory' => [
            ['XDG_CONFIG_HOME' => 'config'] + self::ENVIRONMENT,
            false,
            '/home/amy/.config/freedsx-ldap/config.json',
        ];
        yield 'no home directory' => [
            [],
            false,
            null,
        ];
        yield 'Windows' => [
            self::ENVIRONMENT,
            true,
            self::APP_DATA . '/freedsx-ldap/config.json',
        ];
        yield 'Windows without application data' => [
            [],
            true,
            null,
        ];
    }
}
