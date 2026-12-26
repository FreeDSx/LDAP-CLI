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

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyChanger;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingOptions;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingsText;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;
use function implode;

/**
 * Changes the settings of one password policy that were given, and leaves the others as they are.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Change the settings of a password policy',
)]
class PasswordPolicyEditCommand extends ServerCommand
{
    public const NAME = 'password-policy:edit';

    private const POLICY = 'policy';

    private const SETTINGS = 'settings';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly SettingOptions $options,
        private readonly SettingRules $rules,
        private readonly PolicyReader $policies,
        private readonly PolicyChanger $changer,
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
            ->addArgument(
                self::SETTINGS,
                InputArgument::IS_ARRAY,
                'More settings as name=value, by the name of the attribute',
            )
            ->addUsage('staff --max-age 90d --expire-warning 7d')
            ->addUsage('staff --min-length none pwdCheckQuality=off');
        $this->options->define($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $text */
        $text = $input->getArgument(self::POLICY);
        $policy = PolicyReference::parse($text);
        $typed = $this->typed($input);
        $client = $this->connect($this->readBindPassword(
            $this->resolveConnection(
                $input,
                $output,
            ),
            $input,
            $output,
        ));

        $before = PolicySettings::fromEntry($this->policies->read(
            $client,
            $policy,
        ));
        $after = $before->with($typed);
        $notes = $this->check($after);

        $this->write(
            $this->change(
                $client,
                $policy,
                $before,
                $after,
            ),
            $output,
        );
        $this->write(
            $notes,
            ErrorOutput::of($output),
        );

        return Command::SUCCESS;
    }

    /**
     * Returns what to tell the user about it.
     *
     * @return list<string>
     */
    private function change(
        LdapClient $client,
        PolicyReference $policy,
        PolicySettings $before,
        PolicySettings $after,
    ): array {
        $changed = $after->changedSince($before);

        if ($changed === []) {
            return ["$policy->dn already has these settings."];
        }

        $this->changer->change(
            $client,
            $policy,
            $changed,
        );

        return [
            "Changed $policy->dn",
            ...SettingsText::changes(
                $before,
                $after,
            ),
        ];
    }

    /**
     * @return non-empty-array<string, string|null>
     */
    private function typed(InputInterface $input): array
    {
        /** @var list<string> $arguments */
        $arguments = $input->getArgument(self::SETTINGS);
        $typed = $this->options->read(
            $input,
            $arguments,
        );
        if ($typed === []) {
            throw new InvalidInputException(
                'No settings were given. Use an option such as --min-length, or give them as name=value.',
            );
        }

        return $typed;
    }

    /**
     * Refuses what was typed if it does not work, and returns notes about what did not work before.
     *
     * @return list<string>
     */
    private function check(PolicySettings $settings): array
    {
        $refused = [];
        $notes = [];
        foreach ($this->rules->problems($settings) as $problem) {
            if ($problem->isTyped($settings)) {
                $refused[] = $problem->message;

                continue;
            }

            $notes[] = "Note: $problem->message";
        }
        if ($refused !== []) {
            // Invalid input means that nothing was sent, and the policy was already read.
            throw new RuntimeException(implode(
                ' ',
                [
                    ...$refused,
                    'Nothing was changed.',
                ],
            ));
        }

        return $notes;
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
