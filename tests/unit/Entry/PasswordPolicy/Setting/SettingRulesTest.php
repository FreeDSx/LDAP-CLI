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
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_column;

final class SettingRulesTest extends TestCase
{
    private SettingRules $subject;

    protected function setUp(): void
    {
        $this->subject = new SettingRules();
    }

    /**
     * @param array<string, string> $values
     * @param list<string> $problems
     */
    #[DataProvider('problemsProvider')]
    public function test_it_should_find_settings_that_contradict_each_other_or_do_nothing(
        array $values,
        array $problems,
    ): void {
        self::assertSame(
            $problems,
            $this->problems($values),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function problemsProvider(): iterable
    {
        yield 'a warning about passwords that never expire' => [
            [
                'pwdExpireWarning' => '60',
                'pwdMaxAge' => '0',
            ],
            ['--expire-warning has no effect without --max-age.'],
        ];
        yield 'logins after passwords that never expire' => [
            [
                'pwdGraceAuthNLimit' => '3',
                'pwdGraceExpiry' => '60',
            ],
            ['--grace-logins has no effect without --max-age.'],
        ];
        yield 'a time for logins after expiry that are not allowed' => [
            [
                'pwdGraceExpiry' => '60',
                'pwdMaxAge' => '600',
            ],
            ['pwdGraceExpiry has no effect without --grace-logins.'],
        ];
        yield 'failures without lockout' => [
            [
                'pwdMaxFailure' => '5',
                'pwdLockout' => 'FALSE',
            ],
            ['--max-failures has no effect without pwdLockout.'],
        ];
        yield 'lockout without failures' => [
            [
                'pwdLockout' => 'TRUE',
                'pwdMaxFailure' => '0',
            ],
            ['pwdLockout has no effect without --max-failures.'],
        ];
        yield 'a duration without lockout' => [
            ['pwdLockoutDuration' => '60'],
            ['--lockout-duration has no effect without --max-failures.'],
        ];
        yield 'one delay without the other' => [
            ['pwdMinDelay' => '2'],
            ['--min-delay has no effect without --max-delay.'],
        ];
        yield 'the other delay without the first' => [
            ['pwdMaxDelay' => '2'],
            ['--max-delay has no effect without --min-delay.'],
        ];
        yield 'lengths that are not checked' => [
            [
                'pwdCheckQuality' => '0',
                'pwdMinLength' => '8',
                'pwdMaxLength' => '64',
            ],
            [
                '--min-length has no effect with pwdCheckQuality=off.',
                '--max-length has no effect with pwdCheckQuality=off.',
            ],
        ];
        yield 'rules for a change that users cannot make' => [
            [
                'pwdAllowUserChange' => 'FALSE',
                'pwdInHistory' => '3',
                'pwdMinAge' => '60',
                'pwdSafeModify' => 'TRUE',
            ],
            [
                '--history has no effect with pwdAllowUserChange=no.',
                '--min-age has no effect with pwdAllowUserChange=no.',
                '--safe-modify has no effect with pwdAllowUserChange=no.',
            ],
        ];
        yield 'a change that users have to make and cannot' => [
            [
                'pwdMustChange' => 'TRUE',
                'pwdAllowUserChange' => 'FALSE',
            ],
            [
                'With --must-change and pwdAllowUserChange=no, users have to change a password '
                . 'that they are not allowed to change.',
            ],
        ];
        yield 'fewer failures on record than it takes to lock the account' => [
            [
                'pwdLockout' => 'TRUE',
                'pwdMaxFailure' => '5',
                'pwdMaxRecordedFailure' => '2',
            ],
            ['--max-failures cannot be more than pwdMaxRecordedFailure.'],
        ];
        yield 'a minimum length above the maximum' => [
            [
                'pwdMinLength' => '65',
                'pwdMaxLength' => '64',
            ],
            ['--min-length cannot be more than --max-length.'],
        ];
        yield 'a minimum age above the maximum' => [
            [
                'pwdMinAge' => '61',
                'pwdMaxAge' => '60',
            ],
            ['--min-age cannot be more than --max-age.'],
        ];
        yield 'a first delay above the longest' => [
            [
                'pwdMinDelay' => '3',
                'pwdMaxDelay' => '2',
            ],
            ['--min-delay cannot be more than --max-delay.'],
        ];
        yield 'a warning as long as the maximum age' => [
            [
                'pwdExpireWarning' => '60',
                'pwdMaxAge' => '60',
            ],
            ['--expire-warning has to be less than --max-age.'],
        ];
        yield 'a maximum length of zero' => [
            ['pwdMaxLength' => '0'],
            ['With --max-length 0, every new password is refused. Use none for no limit.'],
        ];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('acceptedProvider')]
    public function test_it_should_accept_settings_that_work_together(array $values): void
    {
        self::assertSame(
            [],
            $this->problems($values),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function acceptedProvider(): iterable
    {
        yield 'nothing' => [[]];
        yield 'zero for no limit' => [
            [
                'pwdMinLength' => '0',
                'pwdMinAge' => '60',
                'pwdMaxAge' => '0',
                'pwdExpireWarning' => '0',
                'pwdMinDelay' => '0',
                'pwdMaxDelay' => '0',
            ],
        ];
        yield 'equal limits' => [
            [
                'pwdMinLength' => '8',
                'pwdMaxLength' => '8',
                'pwdMinAge' => '60',
                'pwdMaxAge' => '60',
                'pwdMinDelay' => '2',
                'pwdMaxDelay' => '2',
            ],
        ];
        yield 'a warning before the end' => [
            [
                'pwdExpireWarning' => '59',
                'pwdMaxAge' => '60',
            ],
        ];
        yield 'a maximum length of zero that is not checked' => [
            [
                'pwdMaxLength' => '0',
                'pwdCheckQuality' => '0',
            ],
        ];
        yield 'as many failures on record as it takes to lock the account' => [
            [
                'pwdLockout' => 'TRUE',
                'pwdMaxFailure' => '5',
                'pwdMaxRecordedFailure' => '5',
            ],
        ];
        yield 'a change that users have to make and can' => [
            [
                'pwdMustChange' => 'TRUE',
                'pwdAllowUserChange' => 'TRUE',
            ],
        ];
        yield 'an interval for failures that only delay' => [
            ['pwdFailureCountInterval' => '60'],
        ];
    }

    /**
     * @param array<string, string> $values
     *
     * @return list<string>
     */
    private function problems(array $values): array
    {
        return array_column(
            $this->subject->problems(PolicySettings::fromEntry(Entry::fromArray(
                'cn=staff',
                $values,
            ))),
            'message',
        );
    }
}
