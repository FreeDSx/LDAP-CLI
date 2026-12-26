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

use FreeDSx\LdapCli\Exception\InvalidInputException;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

use function array_key_exists;
use function explode;
use function is_bool;

/**
 * Defines the options for the settings of a password policy and reads what was typed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class SettingOptions
{
    public function define(InputDefinition $definition): void
    {
        foreach (PolicySetting::cases() as $setting) {
            $option = $setting->option();

            if ($option === null) {
                continue;
            }

            $definition->addOption(new InputOption(
                $option,
                mode: $setting->kind() === SettingKind::Flag
                    ? InputOption::VALUE_NEGATABLE
                    : InputOption::VALUE_REQUIRED,
                description: $setting->kind() === SettingKind::Duration
                    ? "{$setting->label()}, in seconds or as 90d, 12h or 15m"
                    : $setting->label(),
            ));
        }
    }

    /**
     * The values to store by attribute, where null is for none.
     *
     * @param list<string> $arguments more settings as "name=value"
     *
     * @return array<string, string|null>
     *
     * @throws InvalidInputException
     */
    public function read(
        InputInterface $input,
        array $arguments,
    ): array {
        $typed = $this->fromOptions($input);
        foreach ($arguments as $argument) {
            $parts = explode(
                '=',
                $argument,
                2,
            );
            $setting = PolicySetting::named($parts[0]);

            if ($setting === null) {
                throw new InvalidInputException("$parts[0] is not a setting of a password policy.");
            }
            if (array_key_exists($setting->value, $typed)) {
                throw new InvalidInputException("{$setting->typedAs()} is given more than once.");
            }

            $typed[$setting->value] = $setting->parse($parts[1] ?? '');
        }

        return $typed;
    }

    /**
     * @return array<string, string|null>
     */
    private function fromOptions(InputInterface $input): array
    {
        $typed = [];
        foreach (PolicySetting::cases() as $setting) {
            $option = $setting->option();

            if ($option === null) {
                continue;
            }

            /** @var string|bool|null $value */
            $value = $input->getOption($option);

            if ($value === null) {
                continue;
            }

            $typed[$setting->value] = $setting->parse(match (true) {
                !is_bool($value) => $value,
                $value => 'yes',
                default => 'no',
            });
        }

        return $typed;
    }
}
