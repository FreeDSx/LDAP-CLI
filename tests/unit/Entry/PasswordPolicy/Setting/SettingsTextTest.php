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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\PasswordPolicy\Setting;

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingsText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsTextTest extends TestCase
{
    /**
     * @param array<string, string> $values
     * @param list<string> $lines
     */
    #[DataProvider('storedProvider')]
    public function test_it_should_write_stored_settings_in_plain_words(
        array $values,
        array $lines,
    ): void {
        self::assertSame(
            $lines,
            SettingsText::lines(PolicySettings::fromEntry(Entry::fromArray(
                'cn=staff',
                $values,
            ))),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function storedProvider(): iterable
    {
        yield 'nothing' => [
            [],
            [],
        ];
        yield 'times in the largest unit that fits' => [
            [
                'pwdMaxAge' => '86400',
                'pwdExpireWarning' => '7200',
                'pwdMaxIdle' => '90',
            ],
            [
                '  Maximum age            1 day',
                '  Warning before expiry  2 hours',
                '  Maximum time unused    90 seconds',
            ],
        ];
        yield 'zero for no limit' => [
            [
                'pwdMinLength' => '0',
                'pwdMaxAge' => '0',
            ],
            [],
        ];
        yield 'zero that is enforced' => [
            [
                'pwdMaxLength' => '0',
                'pwdCheckQuality' => '0',
            ],
            [
                '  Maximum length  0',
                '  Quality check   off',
            ],
        ];
        yield 'a lockout without an end' => [
            [
                'pwdLockout' => 'TRUE',
                'pwdMaxFailure' => '5',
                'pwdLockoutDuration' => '0',
            ],
            [
                '  Lockout after failures  yes',
                '  Failures to lock out    5',
                '  Lockout duration        until unlocked with user:unlock',
            ],
        ];
        yield 'a lockout that nothing leads to' => [
            ['pwdLockout' => 'TRUE'],
            ['  Lockout after failures  yes'],
        ];
        yield 'values that are not known' => [
            [
                'pwdCheckQuality' => '3',
                'pwdMaxAge' => '99999999999999999999',
            ],
            [
                '  Quality check  3',
                '  Maximum age    99999999999999999999',
            ],
        ];
    }

    public function test_it_should_mark_what_was_not_asked_for(): void
    {
        self::assertSame(
            [
                '  Minimum length                14',
                '  Quality check                 on (default)',
                '  Lockout after failures        no (default)',
                '  Delay after a failure         2 seconds (default)',
                '  Longest delay after failures  2 seconds (default)',
            ],
            SettingsText::lines(PolicySettings::startingWith(['pwdMinLength' => '14'])),
        );
    }

    public function test_it_should_write_the_old_and_new_value_of_what_changed(): void
    {
        $before = PolicySettings::fromEntry(Entry::fromArray(
            'cn=staff',
            [
                'pwdMinLength' => '12',
                'pwdMaxAge' => '0',
                'pwdMaxIdle' => '86400',
            ],
        ));

        self::assertSame(
            [
                '  Minimum length          12 -> 0',
                '  Maximum age             0 seconds -> not set',
                '  Lockout after failures  not set -> yes',
                '  Failures to lock out    not set -> 5',
                '  Lockout duration        not set -> until unlocked with user:unlock',
            ],
            SettingsText::changes(
                $before,
                $before->with([
                    'pwdMinLength' => '0',
                    'pwdMaxAge' => null,
                    'pwdMaxFailure' => '5',
                ]),
            ),
        );
    }
}
