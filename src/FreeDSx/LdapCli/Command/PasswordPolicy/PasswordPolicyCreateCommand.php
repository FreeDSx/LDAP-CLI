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
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyCreator;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingOptions;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingsText;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\Confirmation;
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
 * Creates one password policy, once its settings are confirmed.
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

    private const BRANCH = 'branch';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly SettingOptions $options,
        private readonly SettingRules $rules,
        private readonly Confirmation $confirmation,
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
                self::BRANCH,
                mode: InputOption::VALUE_REQUIRED,
                description: 'DN of a branch, to create the policy for the users under it and not as a shared one',
            )
            ->addUsage('staff --min-length 14 --max-failures 5 --lockout-duration 15m')
            ->addUsage('staff --max-age 90d --expire-warning 7d pwdCheckQuality=strict')
            ->addUsage('staff --branch ou=staff,dc=example,dc=com --min-length 14');
        $this->confirmation->defineOption($this->getDefinition());
        $this->options->define($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $policy = $this->policy($input);
        $settings = $this->settings($input);
        $this->confirmation->assertPossible($input);
        $connection = $this->resolveConnection(
            $input,
            $output,
        );

        $this->writeSettings(
            $policy,
            $settings,
            ErrorOutput::of($output),
        );
        $isConfirmed = $this->confirmation->isConfirmed(
            [],
            'Create this password policy?',
            $input,
            $output,
        );
        if (!$isConfirmed) {
            throw new RuntimeException('The password policy was not created.');
        }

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

    private function policy(InputInterface $input): PolicyReference
    {
        /** @var string $name */
        $name = $input->getArgument(self::POLICY);
        /** @var string|null $branch */
        $branch = $input->getOption(self::BRANCH);

        return $branch === null
            ? PolicyReference::named($name)
            : PolicyReference::ofBranch(
                $name,
                $branch,
            );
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
                    ...$this->branchLines($policy),
                ],
            ),
            OutputInterface::OUTPUT_RAW,
        );
    }

    /**
     * @return list<string>
     */
    private function branchLines(PolicyReference $policy): array
    {
        if ($policy->branch === null) {
            return [];
        }

        return [
            '',
            "The policy applies at once to the users under $policy->branch, "
            . 'unless they were assigned another or are in a branch below it that has its own. '
            . PolicyAssigner::WARNING,
            '',
            "$policy->branch is given an administrativeRole if it has none, as the server needs one there.",
        ];
    }
}
