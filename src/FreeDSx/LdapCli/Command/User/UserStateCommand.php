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

namespace FreeDSx\LdapCli\Command\User;

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\EntryKind;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\User\AccountChanger;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Changes whether one user can log in.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
abstract class UserStateCommand extends ServerCommand
{
    private const USER = 'user';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly LayoutOptions $layout,
        private readonly EntryResolver $entries,
        protected readonly AccountChanger $accounts,
    ) {
        parent::__construct(
            $settings,
            $connector,
        );
    }

    /**
     * Returns what to tell the user.
     *
     * @throws RuntimeException
     */
    abstract protected function change(
        LdapClient $client,
        string $dn,
    ): string;

    protected function configure(): void
    {
        $this
            ->addArgument(
                self::USER,
                InputArgument::REQUIRED,
                'Username, an attribute as name=value, or a full DN',
            )
            ->addUsage('amy')
            ->addUsage('mail=amy@example.com')
            ->addUsage('uid=amy,ou=staff,dc=example,dc=com');
        $this->layout->defineBaseDn($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $text */
        $text = $input->getArgument(self::USER);
        $user = EntryReference::parse(
            EntryKind::User,
            $text,
        );
        $connection = $this->resolveConnection(
            $input,
            $output,
        );
        $layout = $this->layout->read(
            $input,
            $connection->layout,
        );
        $this->entries->assertCanFind(
            $layout,
            $user,
        );

        $client = $this->connect($this->readBindPassword(
            $connection,
            $input,
            $output,
        ));
        $message = $this->change(
            $client,
            $this->entries->find(
                $client,
                $user,
                $layout,
            ),
        );
        $output->writeln(
            PrintableText::escape($message),
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }
}
