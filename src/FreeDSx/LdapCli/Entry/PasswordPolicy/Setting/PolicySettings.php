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

use function array_filter;
use function array_key_exists;
use function in_array;
use function sprintf;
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
    private const BY_DEFAULT = '%s by default';

    private const CURRENTLY = 'currently %s';

    /**
     * @param array<string, string> $values
     * @param array<string, string|null> $typed
     * @param string $untyped how to word a value that was not typed, if anything was
     */
    private function __construct(
        public array $values,
        private array $typed = [],
        private string $untyped = '',
    ) {}

    /**
     * The settings a server starts with, except for those that were typed, where null is for none.
     *
     * @param array<string, string|null> $typed
     */
    public static function startingWith(array $typed): self
    {
        $standard = new self(self::standard());

        return $standard->replacedBy(
            $typed,
            self::BY_DEFAULT,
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

    /**
     * These settings, except for those that were typed, where null is for none.
     *
     * @param array<string, string|null> $typed
     */
    public function with(array $typed): self
    {
        return $this->replacedBy(
            $typed,
            self::CURRENTLY,
        );
    }

    public function value(PolicySetting $setting): ?string
    {
        return $this->values[$setting->value] ?? null;
    }

    /**
     * Whether it was asked for, even if only to do without it.
     */
    public function isTyped(PolicySetting $setting): bool
    {
        return array_key_exists(
            $setting->value,
            $this->typed,
        );
    }

    public function isDefault(PolicySetting $setting): bool
    {
        return $this->untyped === self::BY_DEFAULT
            && !$this->isTyped($setting)
            && $this->value($setting) !== null;
    }

    /**
     * The settings that have another value than before, where null is for none.
     *
     * @return array<string, string|null>
     */
    public function changedSince(self $before): array
    {
        $changed = [];
        foreach (PolicySetting::cases() as $setting) {
            if ($this->value($setting) !== $before->value($setting)) {
                $changed[$setting->value] = $this->value($setting);
            }
        }

        return $changed;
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
     * Names a setting for a message, with its value when that is one the user never typed.
     */
    public function describe(PolicySetting $setting): string
    {
        if ($this->untyped === '' || $this->isTyped($setting)) {
            return $setting->typedAs();
        }

        $value = sprintf(
            $this->untyped,
            $setting->kind()->toText((string) $this->value($setting)),
        );

        return "{$setting->typedAs()} ($value)";
    }

    /**
     * @param array<string, string|null> $typed
     */
    private function replacedBy(
        array $typed,
        string $untyped,
    ): self {
        $typed = $this->withLockout($typed);
        $typed = $this->withDelays($typed);

        return new self(
            array_filter(
                [
                    ...$this->values,
                    ...$typed,
                ],
                static fn(?string $value): bool => $value !== null,
            ),
            $typed,
            $untyped,
        );
    }

    /**
     * Turns lockout on or off along with the number of failures that lead to it.
     *
     * @param array<string, string|null> $typed
     *
     * @return array<string, string|null>
     */
    private function withLockout(array $typed): array
    {
        $maxFailures = PolicySetting::MaxFailures->value;

        if (!array_key_exists($maxFailures, $typed)) {
            return $typed;
        }

        $isLockout = (int) $typed[$maxFailures] > 0;

        if ($isLockout === $this->isInEffect(PolicySetting::Lockout)) {
            return $typed;
        }

        return $typed + [PolicySetting::Lockout->value => $isLockout ? 'TRUE' : 'FALSE'];
    }

    /**
     * Keeps the longest delay from being less than the first, equal if they were, and turns both off together.
     *
     * @param array<string, string|null> $typed
     *
     * @return array<string, string|null>
     */
    private function withDelays(array $typed): array
    {
        $minDelay = PolicySetting::MinDelay->value;
        $maxDelay = PolicySetting::MaxDelay->value;

        if (array_key_exists($minDelay, $typed)) {
            $delay = (int) $typed[$minDelay];
            $longest = $this->number(PolicySetting::MaxDelay);

            // A delay that starts to grow tells an account that exists from one that does not.
            $isGrowing = $this->number(PolicySetting::MinDelay) < $longest;
            $typed += $isGrowing && $delay > 0 && $delay <= $longest
                ? []
                : [$maxDelay => $typed[$minDelay]];
        }
        if (array_key_exists($maxDelay, $typed) && (int) $typed[$maxDelay] === 0) {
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
