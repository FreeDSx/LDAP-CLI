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
 * Settings that contradict each other, or one that does nothing because of another.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class SettingProblem
{
    /**
     * @param list<PolicySetting> $settings every setting that has a part in it
     */
    public function __construct(
        private array $settings,
        public string $message,
    ) {}

    /**
     * Whether it is about something that was typed, and not only about what was there before.
     */
    public function isTyped(PolicySettings $settings): bool
    {
        foreach ($this->settings as $setting) {
            if ($settings->isTyped($setting)) {
                return true;
            }
        }

        return false;
    }
}
