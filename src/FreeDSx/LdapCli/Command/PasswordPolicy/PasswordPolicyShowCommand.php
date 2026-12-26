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
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingProblem;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingsText;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;

/**
 * Shows what one password policy enforces, and which of its settings do nothing.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Show the settings of a password policy',
)]
class PasswordPolicyShowCommand extends ServerCommand
{
    public const NAME = 'password-policy:show';

    private const POLICY = 'policy';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly PolicyReader $policies,
        private readonly SettingRules $rules,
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
                'Name of a shared password policy, or a full DN',
            )
            ->addUsage('staff')
            ->addUsage('cn=contractors,ou=policies,dc=example,dc=com');

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $text */
        $text = $input->getArgument(self::POLICY);
        $policy = PolicyReference::parse($text);
        $client = $this->connect($this->readBindPassword(
            $this->resolveConnection(
                $input,
                $output,
            ),
            $input,
            $output,
        ));

        $entry = $this->policies->read(
            $client,
            $policy,
        );
        $settings = PolicySettings::fromEntry($entry);
        $this->write(
            [
                $entry
                    ->getDn()
                    ->toString(),
                ...SettingsText::lines($settings),
            ],
            $output,
        );
        $this->write(
            array_map(
                static fn(SettingProblem $problem): string => "Note: $problem->message",
                $this->rules->problems($settings),
            ),
            ErrorOutput::of($output),
        );

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $lines
     */
    private function write(
        array $lines,
        OutputInterface $output,
    ): void {
        $output->writeln(
            array_map(
                PrintableText::escape(...),
                $lines,
            ),
            OutputInterface::OUTPUT_RAW,
        );
    }
}
