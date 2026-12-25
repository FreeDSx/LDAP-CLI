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
use FreeDSx\LdapCli\Entry\User\UserStatus;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use FreeDSx\LdapCli\Password\PasswordChanger;
use SensitiveParameter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Sets the password of one user, asking for it unless told otherwise.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Set the password of a user',
)]
class UserPasswordCommand extends ServerCommand
{
    public const NAME = 'user:password';

    private const USER = 'user';

    private const NEW_PASSWORD_FILE = 'new-password-file';

    private const GENERATE = 'generate';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly LayoutOptions $layout,
        private readonly EntryResolver $entries,
        private readonly NewPasswordReader $passwords,
        private readonly PasswordChanger $changer,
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
                self::USER,
                InputArgument::REQUIRED,
                'Username, an attribute as name=value, or a full DN',
            )
            ->addOption(
                self::NEW_PASSWORD_FILE,
                mode: InputOption::VALUE_REQUIRED,
                description: 'File holding the new password, asked for otherwise',
            )
            ->addOption(
                self::GENERATE,
                mode: InputOption::VALUE_NONE,
                description: 'Have the server choose the new password, and print it',
            )
            ->addUsage('amy')
            ->addUsage('mail=amy@example.com --generate')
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
        $password = $this->passwordFromFile($input);
        $isAsked = $password === null
            && $input->getOption(self::GENERATE) !== true;
        $this->assertCanFinish(
            $isAsked,
            $input,
            $output,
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
        $this->assertMayCarryPasswords($connection);

        $client = $this->connect($this->readBindPassword(
            $connection,
            $input,
            $output,
        ));
        $dn = $this->entries->find(
            $client,
            $user,
            $layout,
        );
        if ($isAsked) {
            $password = $this->ask(
                $dn,
                $input,
                $output,
            );
        }
        $this->writeChanged(
            $dn,
            $this->changer->change(
                $client,
                $dn,
                $password,
            ),
            $output,
        );
        $this->writeStatus(
            $client,
            $dn,
            $output,
        );

        return Command::SUCCESS;
    }

    private function passwordFromFile(InputInterface $input): ?string
    {
        /** @var string|null $file */
        $file = $input->getOption(self::NEW_PASSWORD_FILE);
        if ($file === null) {
            return null;
        }
        if ($input->getOption(self::GENERATE) === true) {
            throw new InvalidInputException('Give either --new-password-file or --generate.');
        }

        return $this->passwords->fromFile($file);
    }

    private function assertCanFinish(
        bool $isAsked,
        InputInterface $input,
        OutputInterface $output,
    ): void {
        if ($isAsked) {
            $this->passwords->assertCanAsk(
                '--new-password-file or --generate',
                $input,
            );
        }
        if ($input->getOption(self::GENERATE) === true && $output->isSilent()) {
            throw new InvalidInputException('The password would not be shown. Use --generate without --silent.');
        }
    }

    private function ask(
        string $dn,
        InputInterface $input,
        OutputInterface $output,
    ): string {
        try {
            return $this->passwords->ask(
                $dn,
                $input,
                ErrorOutput::of($output),
            );
        } catch (InvalidInputException $e) {
            // Invalid input means that nothing was sent, and the user was already searched for.
            throw new RuntimeException(
                $e->getMessage(),
                previous: $e,
            );
        }
    }

    private function writeChanged(
        string $dn,
        #[SensitiveParameter]
        ?string $generated,
        OutputInterface $output,
    ): void {
        $this->write(
            $output,
            "Changed the password of $dn",
        );
        if ($generated === null) {
            return;
        }

        $this->write(
            $output,
            "New password: $generated",
            OutputInterface::VERBOSITY_QUIET,
        );
    }

    private function writeStatus(
        LdapClient $client,
        string $dn,
        OutputInterface $output,
    ): void {
        $status = UserStatus::read(
            $client,
            $dn,
        );
        if ($status->mustChangePassword) {
            $this->write(
                $output,
                'The user has to change it at the next login.',
            );
        }
        if ($status->isDisabled) {
            $this->write(
                $output,
                'The account is disabled, and the user still cannot log in. Use user:enable.',
            );
        }
    }

    /**
     * @param OutputInterface::VERBOSITY_* $verbosity
     */
    private function write(
        OutputInterface $output,
        string $line,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
    ): void {
        $output->writeln(
            PrintableText::escape($line),
            OutputInterface::OUTPUT_RAW | $verbosity,
        );
    }
}
