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

namespace FreeDSx\LdapCli\Entry\PasswordPolicy\Setting;

/**
 * Finds the settings that contradict each other or do nothing, which a server accepts without a word.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class SettingRules
{
    private const NEEDED_BY = [
        [PolicySetting::ExpireWarning, PolicySetting::MaxAge],
        [PolicySetting::GraceLogins, PolicySetting::MaxAge],
        [PolicySetting::GraceExpiry, PolicySetting::GraceLogins],
        [PolicySetting::Lockout, PolicySetting::MaxFailures],
        [PolicySetting::MaxFailures, PolicySetting::Lockout],
        [PolicySetting::LockoutDuration, PolicySetting::MaxFailures],
        [PolicySetting::MinDelay, PolicySetting::MaxDelay],
        [PolicySetting::MaxDelay, PolicySetting::MinDelay],
    ];

    private const TURNED_OFF_BY = [
        [PolicySetting::MinLength, PolicySetting::CheckQuality, '0'],
        [PolicySetting::MaxLength, PolicySetting::CheckQuality, '0'],
        [PolicySetting::History, PolicySetting::AllowUserChange, 'FALSE'],
        [PolicySetting::MinAge, PolicySetting::AllowUserChange, 'FALSE'],
        [PolicySetting::SafeModify, PolicySetting::AllowUserChange, 'FALSE'],
    ];

    private const NOT_ABOVE = [
        [PolicySetting::MinLength, PolicySetting::MaxLength],
        [PolicySetting::MinAge, PolicySetting::MaxAge],
        [PolicySetting::MaxFailures, PolicySetting::MaxRecordedFailures],
        [PolicySetting::MinDelay, PolicySetting::MaxDelay],
    ];

    /**
     * @return list<string>
     */
    public function problems(PolicySettings $settings): array
    {
        return [
            ...$this->withoutEffect($settings),
            ...$this->contradictions($settings),
            ...$this->traps($settings),
        ];
    }

    /**
     * @return list<string>
     */
    private function withoutEffect(PolicySettings $settings): array
    {
        $problems = [];
        foreach (self::NEEDED_BY as [$setting, $needed]) {
            if ($settings->isInEffect($setting) && !$settings->isInEffect($needed)) {
                $problems[] = "{$settings->describe($setting)} has no effect without {$needed->typedAs()}.";
            }
        }
        foreach (self::TURNED_OFF_BY as [$setting, $other, $value]) {
            if ($settings->isInEffect($setting) && $settings->value($other) === $value) {
                $problems[] = "{$settings->describe($setting)} has no effect with "
                    . "$other->value={$other->kind()->toText($value)}.";
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function contradictions(PolicySettings $settings): array
    {
        $problems = [];
        foreach (self::NOT_ABOVE as [$lower, $upper]) {
            if ($settings->isInEffect($upper) && $settings->number($lower) > $settings->number($upper)) {
                $problems[] = "{$settings->describe($lower)} cannot be more than {$settings->describe($upper)}.";
            }
        }

        $maxAge = PolicySetting::MaxAge;
        $warning = PolicySetting::ExpireWarning;

        if ($settings->isInEffect($maxAge) && $settings->number($warning) >= $settings->number($maxAge)) {
            $problems[] = "{$settings->describe($warning)} has to be less than {$settings->describe($maxAge)}.";
        }

        return $problems;
    }

    /**
     * The combinations that leave a user with no way to go on.
     *
     * @return list<string>
     */
    private function traps(PolicySettings $settings): array
    {
        $problems = [];
        $isChecked = $settings->value(PolicySetting::CheckQuality) !== '0';
        $canChange = $settings->value(PolicySetting::AllowUserChange) !== 'FALSE';

        if ($isChecked && $settings->value(PolicySetting::MaxLength) === '0') {
            $problems[] = 'With --max-length 0, every new password is refused. Use none for no limit.';
        }
        if (!$canChange && $settings->isInEffect(PolicySetting::MustChange)) {
            $problems[] = 'With --must-change and pwdAllowUserChange=no, users have to change a password '
                . 'that they are not allowed to change.';
        }

        return $problems;
    }
}
