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

use function array_keys;
use function array_map;
use function in_array;
use function max;
use function str_pad;
use function strlen;

/**
 * Writes the settings of a password policy in plain words, one on each line.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class SettingsText
{
    private const ENFORCED_WHEN_ZERO = [
        PolicySetting::MaxLength,
        PolicySetting::CheckQuality,
    ];

    /**
     * Leaves out what is not enforced, and marks what was not asked for.
     *
     * @return list<string>
     */
    public static function lines(PolicySettings $settings): array
    {
        return self::aligned(self::texts($settings));
    }

    /**
     * The old and the new value of what is different.
     *
     * @return list<string>
     */
    public static function changes(
        PolicySettings $before,
        PolicySettings $after,
    ): array {
        $texts = [];
        foreach (PolicySetting::cases() as $setting) {
            $old = self::storedText(
                $before,
                $setting,
            );
            $new = self::storedText(
                $after,
                $setting,
            );
            if ($old !== $new) {
                $texts[$setting->label()] = "$old -> $new";
            }
        }

        return self::aligned($texts);
    }

    /**
     * @param array<string, string> $texts by label
     *
     * @return list<string>
     */
    private static function aligned(array $texts): array
    {
        $width = max([
            0,
            ...array_map(
                strlen(...),
                array_keys($texts),
            ),
        ]);

        $lines = [];
        foreach ($texts as $label => $text) {
            $label = str_pad(
                $label,
                $width,
            );
            $lines[] = "  $label  $text";
        }

        return $lines;
    }

    /**
     * @return array<string, string>
     */
    private static function texts(PolicySettings $settings): array
    {
        $texts = [];
        foreach (PolicySetting::cases() as $setting) {
            $text = self::text(
                $settings,
                $setting,
            );
            if ($text === null) {
                continue;
            }

            $texts[$setting->label()] = $settings->isDefault($setting)
                ? "$text (default)"
                : $text;
        }

        return $texts;
    }

    /**
     * Also says so when nothing is stored, or when what is stored is not enforced.
     */
    private static function storedText(
        PolicySettings $settings,
        PolicySetting $setting,
    ): string {
        $text = self::text(
            $settings,
            $setting,
        );
        if ($text !== null) {
            return $text;
        }

        $value = $settings->value($setting);

        return $value === null
            ? 'not set'
            : $setting->kind()->toText($value);
    }

    private static function text(
        PolicySettings $settings,
        PolicySetting $setting,
    ): ?string {
        if ($setting === PolicySetting::LockoutDuration && self::isLockedForGood($settings)) {
            return 'until unlocked with user:unlock';
        }

        $value = $settings->value($setting);

        if ($value === null || ($value === '0' && !in_array($setting, self::ENFORCED_WHEN_ZERO, true))) {
            return null;
        }

        return $setting->kind()->toText($value);
    }

    /**
     * Whether a lockout has no end, which is what leaving out the duration means.
     */
    private static function isLockedForGood(PolicySettings $settings): bool
    {
        return $settings->isInEffect(PolicySetting::Lockout)
            && $settings->isInEffect(PolicySetting::MaxFailures)
            && !$settings->isInEffect(PolicySetting::LockoutDuration);
    }
}
