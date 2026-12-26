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
use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows the names of the shared password policies, and which one is the default.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Show the names of the password policies',
)]
class PasswordPolicyListCommand extends ServerCommand
{
    public const NAME = 'password-policy:list';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly PolicyReader $policies,
    ) {
        parent::__construct(
            $settings,
            $connector,
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $client = $this->connect($this->readBindPassword(
            $this->resolveConnection(
                $input,
                $output,
            ),
            $input,
            $output,
        ));

        $dns = $this->policies->shared($client);
        $default = $this->policies->defaultDn($client);
        foreach ($dns as $dn) {
            $name = PolicyReference::nameOf($dn);
            $output->writeln(
                PrintableText::escape($default?->equals(new Dn($dn)) === true
                    ? "$name (the server default)"
                    : $name),
                OutputInterface::OUTPUT_RAW,
            );
        }
        if ($default === null) {
            ErrorOutput::of($output)->writeln('There is no server default.');
        }

        return Command::SUCCESS;
    }
}
