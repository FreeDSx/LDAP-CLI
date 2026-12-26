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

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Server\PasswordPolicy\PasswordPolicy;

use function array_diff_key;
use function array_filter;
use function array_key_exists;
use function in_array;
use function strtoupper;

/**
 * The settings of one password policy, by the attributes that hold them.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class PolicySettings
{
    /**
     * @param array<string, string> $values
     * @param array<string, string> $defaults the values that were not asked for
     */
    private function __construct(
        public array $values,
        private array $defaults = [],
    ) {}

    /**
     * The settings a server starts with, except for those that were typed, where null is for none.
     *
     * @param array<string, string|null> $typed
     */
    public static function startingWith(array $typed): self
    {
        $typed = self::withImplied($typed);
        $defaults = array_diff_key(
            self::standard(),
            $typed,
        );

        return new self(
            array_filter(
                [
                    ...$defaults,
                    ...$typed,
                ],
                static fn(?string $value): bool => $value !== null,
            ),
            $defaults,
        );
    }

    public static function fromEntry(Entry $entry): self
    {
        $values = [];
        foreach (PolicySetting::cases() as $setting) {
            $value = $entry
                ->get(
                    $setting->value,
                    true,
                )
                ?->firstValue();
            if ($value === null) {
                continue;
            }

            $values[$setting->value] = $setting->kind() === SettingKind::Flag
                ? strtoupper($value)
                : $value;
        }

        return new self($values);
    }

    public function value(PolicySetting $setting): ?string
    {
        return $this->values[$setting->value] ?? null;
    }

    public function isDefault(PolicySetting $setting): bool
    {
        return array_key_exists(
            $setting->value,
            $this->defaults,
        );
    }

    /**
     * Whether it is set to something other than what leaving it out means.
     */
    public function isInEffect(PolicySetting $setting): bool
    {
        return !in_array(
            $this->value($setting),
            [
                null,
                '0',
                'FALSE',
            ],
            true,
        );
    }

    public function number(PolicySetting $setting): int
    {
        return (int) $this->value($setting);
    }

    /**
     * Names a setting for a message, with its value when that is a default the user never typed.
     */
    public function describe(PolicySetting $setting): string
    {
        if (!$this->isDefault($setting)) {
            return $setting->typedAs();
        }

        $value = $setting->kind()->toText((string) $this->value($setting));

        return "{$setting->typedAs()} ($value by default)";
    }

    /**
     * Fills in the settings that others need to do what they say.
     *
     * @param array<string, string|null> $typed
     *
     * @return array<string, string|null>
     */
    private static function withImplied(array $typed): array
    {
        $minDelay = PolicySetting::MinDelay->value;
        $maxDelay = PolicySetting::MaxDelay->value;

        if (($typed[PolicySetting::MaxFailures->value] ?? '0') !== '0') {
            $typed += [PolicySetting::Lockout->value => 'TRUE'];
        }
        if (array_key_exists($minDelay, $typed)) {
            $typed += [$maxDelay => $typed[$minDelay]];
        }
        if (array_key_exists($maxDelay, $typed) && ($typed[$maxDelay] ?? '0') === '0') {
            $typed += [$minDelay => $typed[$maxDelay]];
        }

        return $typed;
    }

    /**
     * @return array<string, string>
     */
    private static function standard(): array
    {
        $policy = PasswordPolicy::standard();

        return [
            PolicySetting::MinLength->value => (string) $policy->quality->minLength,
            PolicySetting::CheckQuality->value => (string) $policy->quality->checkQuality,
            PolicySetting::Lockout->value => $policy->lockout->enabled === true
                ? 'TRUE'
                : 'FALSE',
            PolicySetting::MinDelay->value => (string) $policy->lockout->minDelay,
            PolicySetting::MaxDelay->value => (string) $policy->lockout->maxDelay,
        ];
    }
}
