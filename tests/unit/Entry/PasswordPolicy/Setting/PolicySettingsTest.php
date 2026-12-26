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
use FreeDSx\Ldap\Server\PasswordPolicy\PasswordPolicy;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PolicySettingsTest extends TestCase
{
    private const LOCKOUT = 'pwdLockout';

    private const STANDARD = [
        'pwdMinLength' => '12',
        'pwdCheckQuality' => '1',
        self::LOCKOUT => 'FALSE',
        'pwdMinDelay' => '2',
        'pwdMaxDelay' => '2',
    ];

    private PolicySettings $subject;

    protected function setUp(): void
    {
        $this->subject = PolicySettings::startingWith([]);
    }

    public function test_it_should_start_with_every_setting_of_a_new_server(): void
    {
        self::assertEquals(
            PasswordPolicy::standard(),
            PasswordPolicy::fromEntry(Entry::fromArray(
                'cn=staff',
                [
                    'pwdAttribute' => 'userPassword',
                    ...$this->subject->values,
                ],
            )),
        );
    }

    /**
     * @param array<string, string|null> $typed
     * @param array<string, string> $expected
     */
    #[DataProvider('typedProvider')]
    public function test_it_should_put_what_was_typed_in_place_of_the_defaults(
        array $typed,
        array $expected,
    ): void {
        self::assertEquals(
            $expected,
            PolicySettings::startingWith($typed)->values,
        );
    }

    /**
     * @return iterable<string, array{array<string, string|null>, array<string, string>}>
     */
    public static function typedProvider(): iterable
    {
        yield 'another value' => [
            ['pwdMinLength' => '14'],
            ['pwdMinLength' => '14'] + self::STANDARD,
        ];
        yield 'none' => [
            [
                'pwdMinLength' => null,
                'pwdMinDelay' => null,
            ],
            [
                'pwdCheckQuality' => '1',
                self::LOCKOUT => 'FALSE',
            ],
        ];
        yield 'failures that lock the account' => [
            ['pwdMaxFailure' => '5'],
            [
                'pwdMaxFailure' => '5',
                self::LOCKOUT => 'TRUE',
            ] + self::STANDARD,
        ];
        yield 'failures while lockout is turned off' => [
            [
                'pwdMaxFailure' => '5',
                self::LOCKOUT => 'FALSE',
            ],
            ['pwdMaxFailure' => '5'] + self::STANDARD,
        ];
        yield 'no failures' => [
            ['pwdMaxFailure' => null],
            self::STANDARD,
        ];
        yield 'a longer delay' => [
            ['pwdMinDelay' => '5'],
            [
                'pwdMinDelay' => '5',
                'pwdMaxDelay' => '5',
            ] + self::STANDARD,
        ];
        yield 'a shorter delay' => [
            ['pwdMinDelay' => '1'],
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '1',
            ] + self::STANDARD,
        ];
        yield 'no longest delay' => [
            ['pwdMaxDelay' => null],
            [
                'pwdMinLength' => '12',
                'pwdCheckQuality' => '1',
                self::LOCKOUT => 'FALSE',
            ],
        ];
        yield 'both delays' => [
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '30',
            ],
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '30',
            ] + self::STANDARD,
        ];
    }

    /**
     * @param array<string, string> $stored
     * @param array<string, string|null> $typed
     * @param array<string, string|null> $changed
     */
    #[DataProvider('changeProvider')]
    public function test_it_should_change_what_was_typed_and_what_has_to_follow(
        array $stored,
        array $typed,
        array $changed,
    ): void {
        $before = PolicySettings::fromEntry(Entry::fromArray(
            'cn=staff',
            $stored,
        ));

        self::assertEquals(
            $changed,
            $before
                ->with($typed)
                ->changedSince($before),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string|null>, array<string, string|null>}>
     */
    public static function changeProvider(): iterable
    {
        yield 'another value' => [
            self::STANDARD,
            ['pwdMinLength' => '14'],
            ['pwdMinLength' => '14'],
        ];
        yield 'the same value' => [
            self::STANDARD,
            ['pwdMinLength' => '12'],
            [],
        ];
        yield 'none' => [
            self::STANDARD,
            [
                'pwdMinLength' => null,
                'pwdMaxLength' => null,
            ],
            ['pwdMinLength' => null],
        ];
        yield 'failures while lockout is off' => [
            self::STANDARD,
            ['pwdMaxFailure' => '5'],
            [
                'pwdMaxFailure' => '5',
                self::LOCKOUT => 'TRUE',
            ],
        ];
        yield 'no failures while lockout is on' => [
            [
                'pwdMaxFailure' => '5',
                self::LOCKOUT => 'TRUE',
            ],
            ['pwdMaxFailure' => null],
            [
                'pwdMaxFailure' => null,
                self::LOCKOUT => 'FALSE',
            ],
        ];
        yield 'no failures while nothing is said about lockout' => [
            ['pwdMaxFailure' => '5'],
            ['pwdMaxFailure' => null],
            ['pwdMaxFailure' => null],
        ];
        yield 'a delay that does not grow' => [
            self::STANDARD,
            ['pwdMinDelay' => '1'],
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '1',
            ],
        ];
        yield 'a delay above the longest' => [
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '4',
            ],
            ['pwdMinDelay' => '5'],
            [
                'pwdMinDelay' => '5',
                'pwdMaxDelay' => '5',
            ],
        ];
        yield 'a delay below the longest' => [
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '30',
            ],
            ['pwdMinDelay' => '5'],
            ['pwdMinDelay' => '5'],
        ];
        yield 'no delay' => [
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '30',
            ],
            ['pwdMinDelay' => '0'],
            [
                'pwdMinDelay' => '0',
                'pwdMaxDelay' => '0',
            ],
        ];
        yield 'no longest delay' => [
            [
                'pwdMinDelay' => '1',
                'pwdMaxDelay' => '30',
            ],
            ['pwdMaxDelay' => null],
            [
                'pwdMinDelay' => null,
                'pwdMaxDelay' => null,
            ],
        ];
    }

    public function test_it_should_read_only_the_settings_of_an_entry(): void
    {
        self::assertSame(
            [
                'pwdMinLength' => '8',
                self::LOCKOUT => 'FALSE',
            ],
            PolicySettings::fromEntry(Entry::fromArray(
                'cn=staff',
                [
                    'cn' => 'staff',
                    self::LOCKOUT => 'false',
                    'pwdminlength' => '8',
                    'pwdMaxLength;x-old' => '64',
                ],
            ))->values,
        );
    }
}
