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

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\Confirmation;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Chooses the password policy of every user who has no other, once it is confirmed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Choose the password policy of users who have no other',
)]
class PasswordPolicyDefaultCommand extends ServerCommand
{
    public const NAME = 'password-policy:default';

    private const POLICY = 'policy';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly PolicyReader $policies,
        private readonly PolicyAssigner $assigner,
        private readonly Confirmation $confirmation,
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
                'Name of a shared password policy',
            )
            ->addUsage('staff');
        $this->confirmation->defineOption($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $text */
        $text = $input->getArgument(self::POLICY);
        $policy = PolicyReference::parse($text);
        $this->confirmation->assertPossible($input);
        $client = $this->connect($this->readBindPassword(
            $this->resolveConnection(
                $input,
                $output,
            ),
            $input,
            $output,
        ));

        $output->writeln(
            PrintableText::escape($this->change(
                $client,
                $policy,
                $input,
                $output,
            )),
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }

    /**
     * Returns what to tell the user about it.
     */
    private function change(
        LdapClient $client,
        PolicyReference $policy,
        InputInterface $input,
        OutputInterface $output,
    ): string {
        $before = $this->policies->defaultDn($client);

        if ($before?->equals(new Dn($policy->dn)) === true) {
            return "$policy->dn is already the default.";
        }

        $this->policies->read(
            $client,
            $policy,
        );
        $this->confirm(
            $policy,
            $before,
            $input,
            $output,
        );
        $this->assigner->makeDefault(
            $client,
            $policy,
        );

        return $before === null
            ? "Made $policy->dn the default"
            : "Made $policy->dn the default instead of {$before->toString()}";
    }

    private function confirm(
        PolicyReference $policy,
        ?Dn $before,
        InputInterface $input,
        OutputInterface $output,
    ): void {
        $current = $before?->toString() ?? 'none';
        $isConfirmed = $this->confirmation->isConfirmed(
            [
                "Password policy: $policy->dn",
                "Current default: $current",
                '',
                'The default applies at once to everyone who has no other policy. ' . PolicyAssigner::WARNING,
            ],
            'Make this password policy the default?',
            $input,
            $output,
        );
        if (!$isConfirmed) {
            throw new RuntimeException('Nothing was changed.');
        }
    }
}
