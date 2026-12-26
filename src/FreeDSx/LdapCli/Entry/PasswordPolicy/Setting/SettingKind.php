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
use function strtolower;

/**
 * How the value of a setting is typed, stored and shown.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
enum SettingKind
{
    case Number;

    case Duration;

    case Flag;

    case Quality;

    case Name;

    /**
     * The largest number the protocol itself can carry.
     */
    private const MAX_NUMBER = 2147483647;

    public function expected(): string
    {
        return match ($this) {
            self::Number => 'a whole number',
            self::Duration => 'a time such as 90d, 12h or 15m, a number of seconds',
            self::Flag => 'yes, no',
            self::Quality => 'off, on or strict',
            self::Name => 'a name',
        };
    }

    /**
     * Returns null when the text is not a value of this kind.
     */
    public function toStored(string $typed): ?string
    {
        return match ($this) {
            self::Number => $this->storedNumber($this->wholeNumber($typed)),
            self::Duration => $this->storedNumber(Duration::parse($typed)),
            self::Flag => match (strtolower($typed)) {
                'yes', 'true' => 'TRUE',
                'no', 'false' => 'FALSE',
                default => null,
            },
            self::Quality => match (strtolower($typed)) {
                'off', '0' => '0',
                'on', '1' => '1',
                'strict', '2' => '2',
                default => null,
            },
            self::Name => $typed === ''
                ? null
                : $typed,
        };
    }

    /**
     * Shows a value that is not of this kind as it is.
     */
    public function toText(string $stored): string
    {
        return match ($this) {
            self::Duration => (string) (int) $stored === $stored
                ? Duration::format((int) $stored)
                : $stored,
            self::Flag => match ($stored) {
                'TRUE' => 'yes',
                'FALSE' => 'no',
                default => $stored,
            },
            self::Quality => match ($stored) {
                '0' => 'off',
                '1' => 'on',
                '2' => 'strict',
                default => $stored,
            },
            default => $stored,
        };
    }

    private function wholeNumber(string $typed): ?int
    {
        $isNumber = preg_match(
            '/\A\d{1,10}\z/',
            $typed,
        ) === 1;

        return $isNumber
            ? (int) $typed
            : null;
    }

    private function storedNumber(?int $number): ?string
    {
        return $number === null || $number > self::MAX_NUMBER
            ? null
            : (string) $number;
    }
}
