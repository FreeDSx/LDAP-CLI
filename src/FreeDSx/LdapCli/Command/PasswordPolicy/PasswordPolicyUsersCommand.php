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
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\EntryKind;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\Confirmation;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;

/**
 * Changes the password policy of one or more users, once it is confirmed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
abstract class PasswordPolicyUsersCommand extends ServerCommand
{
    private const USERS = 'users';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly LayoutOptions $layout,
        private readonly EntryResolver $entries,
        protected readonly PolicyAssigner $assigner,
        private readonly Confirmation $confirmation,
    ) {
        parent::__construct(
            $settings,
            $connector,
        );
    }

    protected function configure(): void
    {
        $this->addArgument(
            self::USERS,
            InputArgument::IS_ARRAY | InputArgument::REQUIRED,
            'Usernames, attributes as name=value, or full DNs',
        );
        $this->confirmation->defineOption($this->getDefinition());
        $this->layout->defineBaseDn($this->getDefinition());

        parent::configure();
    }

    /**
     * Connects to the server and finds every user that was typed.
     *
     * @return array{LdapClient, list<string>}
     *
     * @throws RuntimeException
     */
    protected function findUsers(
        InputInterface $input,
        OutputInterface $output,
    ): array {
        $users = $this->users($input);
        $this->confirmation->assertPossible($input);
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
            ...$users,
        );
        $client = $this->connect($this->readBindPassword(
            $connection,
            $input,
            $output,
        ));

        return [
            $client,
            $this->entries->findAll(
                $client,
                $users,
                $layout,
            ),
        ];
    }

    /**
     * @param list<string> $details lines to show before the question
     *
     * @throws RuntimeException
     */
    protected function confirm(
        array $details,
        string $question,
        InputInterface $input,
        OutputInterface $output,
    ): void {
        $isConfirmed = $this->confirmation->isConfirmed(
            $details,
            $question,
            $input,
            $output,
        );
        if (!$isConfirmed) {
            throw new RuntimeException('Nothing was changed.');
        }
    }

    /**
     * @param list<string> $users
     *
     * @return list<string>
     */
    protected function userLines(array $users): array
    {
        return [
            'Users:',
            ...array_map(
                static fn(string $user): string => "  $user",
                $users,
            ),
        ];
    }

    protected function write(
        string $message,
        OutputInterface $output,
    ): void {
        $output->writeln(
            PrintableText::escape($message),
            OutputInterface::OUTPUT_RAW,
        );
    }

    /**
     * @return list<EntryReference>
     */
    private function users(InputInterface $input): array
    {
        /** @var list<string> $typed */
        $typed = $input->getArgument(self::USERS);

        return array_map(
            static fn(string $user): EntryReference => EntryReference::parse(
                EntryKind::User,
                $user,
            ),
            $typed,
        );
    }
}
