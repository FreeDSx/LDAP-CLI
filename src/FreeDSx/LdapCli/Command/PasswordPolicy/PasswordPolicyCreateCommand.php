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

namespace FreeDSx\LdapCli\Command\PasswordPolicy;

use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyCreator;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingOptions;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingsText;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\ConfirmationPromptInterface;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function array_column;
use function array_map;
use function implode;

/**
 * Creates one shared password policy, once its settings are confirmed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Create a password policy',
)]
class PasswordPolicyCreateCommand extends ServerCommand
{
    public const NAME = 'password-policy:create';

    private const POLICY = 'name';

    private const SETTINGS = 'settings';

    private const YES = 'yes';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly SettingOptions $options,
        private readonly SettingRules $rules,
        private readonly ConfirmationPromptInterface $prompt,
        private readonly PolicyCreator $policies,
    ) {
        parent::__construct(
            $settings,
            $connector,
        );
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                self::POLICY,
                InputArgument::REQUIRED,
                'Name of the password policy',
            )
            ->addArgument(
                self::SETTINGS,
                InputArgument::IS_ARRAY,
                'More settings as name=value, by the name of the attribute',
            )
            ->addOption(
                self::YES,
                'y',
                InputOption::VALUE_NONE,
                'Create it without asking',
            )
            ->addUsage('staff --min-length 14 --max-failures 5 --lockout-duration 15m')
            ->addUsage('staff --max-age 90d --expire-warning 7d pwdCheckQuality=strict');
        $this->options->define($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $name */
        $name = $input->getArgument(self::POLICY);
        $policy = PolicyReference::named($name);
        $settings = $this->settings($input);
        $this->assertCanConfirm($input);
        $connection = $this->resolveConnection(
            $input,
            $output,
        );

        $this->writeSettings(
            $policy,
            $settings,
            ErrorOutput::of($output),
        );
        $this->confirm(
            $input,
            ErrorOutput::of($output),
        );

        $this->policies->create(
            $this->connect($this->readBindPassword(
                $connection,
                $input,
                $output,
            )),
            $policy,
            $settings,
        );
        $output->writeln(
            PrintableText::escape("Created $policy->dn"),
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }

    private function settings(InputInterface $input): PolicySettings
    {
        /** @var list<string> $arguments */
        $arguments = $input->getArgument(self::SETTINGS);
        $settings = PolicySettings::startingWith($this->options->read(
            $input,
            $arguments,
        ));
        $problems = $this->rules->problems($settings);

        if ($problems !== []) {
            throw new InvalidInputException(implode(
                ' ',
                array_column(
                    $problems,
                    'message',
                ),
            ));
        }

        return $settings;
    }

    private function assertCanConfirm(InputInterface $input): void
    {
        if ($input->getOption(self::YES) === true || $this->prompt->isAvailable($input)) {
            return;
        }

        throw new InvalidInputException(
            'The settings can only be confirmed on a terminal, without -q or -n. Use --yes to create it without asking.',
        );
    }

    private function writeSettings(
        PolicyReference $policy,
        PolicySettings $settings,
        OutputInterface $output,
    ): void {
        $output->writeln(
            array_map(
                PrintableText::escape(...),
                [
                    "Password policy: $policy->dn",
                    '',
                    ...SettingsText::lines($settings),
                    '',
                    'Anything not listed is not enforced.',
                ],
            ),
            OutputInterface::OUTPUT_RAW,
        );
    }

    private function confirm(
        InputInterface $input,
        OutputInterface $output,
    ): void {
        if ($input->getOption(self::YES) === true) {
            return;
        }

        $isConfirmed = $this->prompt->confirm(
            'Create this password policy?',
            $input,
            $output,
        );
        if (!$isConfirmed) {
            throw new RuntimeException('The password policy was not created.');
        }
    }
}
