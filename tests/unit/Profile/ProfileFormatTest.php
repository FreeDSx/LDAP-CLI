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

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Profile\ProfileFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProfileFormatTest extends TestCase
{
    private const URI = ['uri' => 'ldaps://ldap.example.com'];

    private ProfileFormat $subject;

    protected function setUp(): void
    {
        $this->subject = new ProfileFormat();
    }

    /**
     * @param array<string, string|true> $settings
     */
    #[DataProvider('settingsProvider')]
    public function test_it_should_keep_every_setting(array $settings): void
    {
        self::assertSame(
            $settings,
            $this->subject->toSettings($this->subject->toProfile(
                'default',
                $settings,
            )),
        );
    }

    /**
     * @return iterable<string, array{array<string, string|true>}>
     */
    public static function settingsProvider(): iterable
    {
        yield 'only the server' => [self::URI];
        yield 'everything' => [
            [
                'uri' => 'ldap://ldap.example.com',
                'startTls' => true,
                'caFile' => __FILE__,
                'bindDn' => 'cn=manager,cn=config',
                'passwordFile' => __FILE__,
                'baseDn' => 'dc=example,dc=com',
                'usersPath' => 'ou=staff',
                'groupsPath' => 'ou=groups',
            ],
        ];
    }

    #[DataProvider('invalidSettingsProvider')]
    public function test_it_should_refuse_settings_it_cannot_use(
        mixed $settings,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException("The profile \"staging\" cannot be used. $message"));

        $this->subject->toProfile(
            'staging',
            $settings,
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidSettingsProvider(): iterable
    {
        yield 'not an object' => [
            'ldaps://ldap.example.com',
            'Its settings are not a JSON object.',
        ];
        yield 'an unknown setting' => [
            self::URI + ['password' => 'secret'],
            'It has settings this version does not know: password.',
        ];
        yield 'no server' => [
            [],
            'It has no uri.',
        ];
        yield 'a number as text' => [
            ['uri' => 389],
            'Its uri must be text and not empty.',
        ];
        yield 'empty text' => [
            self::URI + ['bindDn' => ''],
            'Its bindDn must be text and not empty.',
        ];
        yield 'text as a flag' => [
            self::URI + ['startTls' => 'false'],
            'Its startTls must be true or false.',
        ];
        yield 'a relative path' => [
            self::URI + ['caFile' => 'ca.pem'],
            'Its caFile must be a full path.',
        ];
        yield 'StartTLS on LDAPS' => [
            self::URI + ['startTls' => true],
            'StartTLS (--starttls) is only for an ldap:// server.',
        ];
        yield 'a password file without a DN' => [
            self::URI + ['passwordFile' => __FILE__],
            'A password file (--password-file) needs a DN to bind as (--bind-dn).',
        ];
        yield 'an invalid base DN' => [
            self::URI + ['baseDn' => 'example.com'],
            'The base DN is not valid.',
        ];
        yield 'a users path without a base DN' => [
            self::URI + ['usersPath' => 'ou=staff'],
            'The users path (--users-path) needs a base DN (--base-dn).',
        ];
        yield 'a groups path without a base DN' => [
            self::URI + ['groupsPath' => 'ou=groups'],
            'The groups path (--groups-path) needs a base DN (--base-dn).',
        ];
    }
}
