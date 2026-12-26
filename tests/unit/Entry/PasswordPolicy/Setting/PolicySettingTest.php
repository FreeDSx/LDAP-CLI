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

use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySetting;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PolicySettingTest extends TestCase
{
    #[DataProvider('typedProvider')]
    public function test_it_should_read_what_was_typed(
        PolicySetting $setting,
        string $typed,
        ?string $stored,
    ): void {
        self::assertSame(
            $stored,
            $setting->parse($typed),
        );
    }

    /**
     * @return iterable<string, array{PolicySetting, string, string|null}>
     */
    public static function typedProvider(): iterable
    {
        yield 'none' => [
            PolicySetting::MinLength,
            'none',
            null,
        ];
        yield 'a number' => [
            PolicySetting::MinLength,
            '014',
            '14',
        ];
        yield 'days' => [
            PolicySetting::MaxAge,
            '90d',
            '7776000',
        ];
        yield 'hours' => [
            PolicySetting::MaxAge,
            '12h',
            '43200',
        ];
        yield 'minutes' => [
            PolicySetting::LockoutDuration,
            '15m',
            '900',
        ];
        yield 'seconds' => [
            PolicySetting::MinDelay,
            '2s',
            '2',
        ];
        yield 'a time without a unit' => [
            PolicySetting::MinDelay,
            '2',
            '2',
        ];
        yield 'the longest time' => [
            PolicySetting::MaxAge,
            '2147483647',
            '2147483647',
        ];
        yield 'yes' => [
            PolicySetting::MustChange,
            'yes',
            'TRUE',
        ];
        yield 'false' => [
            PolicySetting::AllowUserChange,
            'FALSE',
            'FALSE',
        ];
        yield 'a word for the quality check' => [
            PolicySetting::CheckQuality,
            'strict',
            '2',
        ];
        yield 'a number for the quality check' => [
            PolicySetting::CheckQuality,
            '1',
            '1',
        ];
        yield 'a storage scheme' => [
            PolicySetting::StorageScheme,
            'argon2id',
            'argon2id',
        ];
    }

    #[DataProvider('refusedProvider')]
    public function test_it_should_say_what_a_setting_takes(
        PolicySetting $setting,
        string $typed,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        $setting->parse($typed);
    }

    /**
     * @return iterable<string, array{PolicySetting, string, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'a negative number' => [
            PolicySetting::MinLength,
            '-1',
            '--min-length takes a whole number, or none.',
        ];
        yield 'a number with a unit' => [
            PolicySetting::MaxFailures,
            '5d',
            '--max-failures takes a whole number, or none.',
        ];
        yield 'a number that is too large' => [
            PolicySetting::MinLength,
            '2147483648',
            '--min-length takes a whole number, or none.',
        ];
        yield 'an unknown unit' => [
            PolicySetting::MaxAge,
            '3w',
            '--max-age takes a time such as 90d, 12h or 15m, a number of seconds, or none.',
        ];
        yield 'a time that is too long' => [
            PolicySetting::MaxAge,
            '9999999999d',
            '--max-age takes a time such as 90d, 12h or 15m, a number of seconds, or none.',
        ];
        yield 'something other than yes or no' => [
            PolicySetting::Lockout,
            'maybe',
            'pwdLockout takes yes, no, or none.',
        ];
        yield 'an unknown quality check' => [
            PolicySetting::CheckQuality,
            '3',
            'pwdCheckQuality takes off, on or strict.',
        ];
        yield 'no quality check' => [
            PolicySetting::CheckQuality,
            'none',
            'pwdCheckQuality takes off, on or strict.',
        ];
        yield 'an empty storage scheme' => [
            PolicySetting::StorageScheme,
            '',
            '--storage-scheme takes a name, or none.',
        ];
    }
}
