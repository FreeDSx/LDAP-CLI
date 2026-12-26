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

use function preg_match;

/**
 * A number of seconds, typed and shown in the largest unit that fits.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class Duration
{
    private const UNITS = [
        'day' => 86400,
        'hour' => 3600,
        'minute' => 60,
    ];

    /**
     * Reads "90d", "12h", "15m", "30s" or a number of seconds, and returns null for anything else.
     */
    public static function parse(string $text): ?int
    {
        $isDuration = preg_match(
            '/\A(\d{1,10})([dhms]?)\z/',
            $text,
            $parts,
        );
        if ($isDuration !== 1) {
            return null;
        }

        return (int) $parts[1] * match ($parts[2]) {
            'd' => self::UNITS['day'],
            'h' => self::UNITS['hour'],
            'm' => self::UNITS['minute'],
            default => 1,
        };
    }

    public static function format(int $seconds): string
    {
        foreach (self::UNITS as $unit => $length) {
            if ($seconds > 0 && $seconds % $length === 0) {
                return self::count(
                    $seconds / $length,
                    $unit,
                );
            }
        }

        return self::count(
            $seconds,
            'second',
        );
    }

    private static function count(
        int $number,
        string $unit,
    ): string {
        return $number === 1
            ? "$number $unit"
            : "$number {$unit}s";
    }
}
