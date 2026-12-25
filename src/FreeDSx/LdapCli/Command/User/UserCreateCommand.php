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

use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Entry\ExtraAttributes;
use FreeDSx\LdapCli\Entry\User\NewUser;
use FreeDSx\LdapCli\Entry\User\UserCreator;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Creates one user, asking for the password unless told otherwise.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Create a user',
)]
class UserCreateCommand extends ServerCommand
{
    public const NAME = 'user:create';

    private const USERNAME = 'username';

    private const ATTRIBUTES = 'attributes';

    private const FIRST_NAME = 'first-name';

    private const LAST_NAME = 'last-name';

    private const MAIL = 'mail';

    private const NEW_PASSWORD_FILE = 'new-password-file';

    private const NO_PASSWORD = 'no-password';

    private const TEXT_OPTIONS = [
        self::FIRST_NAME => 'First name',
        self::LAST_NAME => 'Last name, which is required',
        self::MAIL => 'Email address',
        self::NEW_PASSWORD_FILE => 'File holding the password of the user, asked for otherwise',
    ];

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly LayoutOptions $layout,
        private readonly AttributeArguments $arguments,
        private readonly NewPasswordReader $passwords,
        private readonly UserCreator $users,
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
                self::USERNAME,
                InputArgument::REQUIRED,
                'Username, which becomes the uid',
            )
            ->addArgument(
                self::ATTRIBUTES,
                InputArgument::IS_ARRAY,
                'More attributes as name=value, repeating the name for each value',
            )
            ->addUsage('amy --first-name Amy --last-name Lee --mail amy@example.com');
        foreach (self::TEXT_OPTIONS as $name => $description) {
            $this->addOption(
                $name,
                mode: InputOption::VALUE_REQUIRED,
                description: $description,
            );
        }
        $this->addOption(
            self::NO_PASSWORD,
            mode: InputOption::VALUE_NONE,
            description: 'Create the user without a password',
        );
        $this->layout->defineBaseDn($this->getDefinition());
        $this->layout->defineUsersPath($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $hasPassword = $input->getOption(self::NO_PASSWORD) !== true;
        $password = $this->passwordFromFile($input);
        if ($hasPassword && $password === null) {
            $this->passwords->assertCanAsk(
                '--new-password-file or --no-password',
                $input,
            );
        }
        $user = $this->user($input);
        $entry = $this->arguments->toEntry(
            $user->rdn(),
            $user->toArguments(),
        );

        $connection = $this->resolveConnection(
            $input,
            $output,
        );
        $layout = $this->layout->read(
            $input,
            $connection->layout,
        );
        $entry = $entry->under($layout->usersDn());
        if ($hasPassword) {
            $this->assertMayCarryPasswords($connection);
        }

        $settings = $this->readBindPassword(
            $connection,
            $input,
            $output,
        );
        if ($hasPassword) {
            $entry->entry->add(
                'userPassword',
                $password ?? $this->passwords->ask(
                    $entry->dn(),
                    $input,
                    ErrorOutput::of($output),
                ),
            );
        }

        $this->users->create(
            $this->connect($settings),
            $user->uid,
            $entry,
            $layout,
        );
        $output->writeln(
            sprintf(
                'Created %s',
                PrintableText::escape($entry->dn()),
            ),
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }

    private function passwordFromFile(InputInterface $input): ?string
    {
        $file = $this->text(
            $input,
            self::NEW_PASSWORD_FILE,
        );
        if ($file === null) {
            return null;
        }
        if ($input->getOption(self::NO_PASSWORD) === true) {
            throw new InvalidInputException('Give either --new-password-file or --no-password.');
        }

        return $this->passwords->fromFile($file);
    }

    private function user(InputInterface $input): NewUser
    {
        /** @var string $username */
        $username = $input->getArgument(self::USERNAME);
        /** @var list<string> $attributes */
        $attributes = $input->getArgument(self::ATTRIBUTES);

        return new NewUser(
            $username,
            $this->text(
                $input,
                self::LAST_NAME,
            ) ?? '',
            $this->text(
                $input,
                self::FIRST_NAME,
            ),
            $this->text(
                $input,
                self::MAIL,
            ),
            new ExtraAttributes($attributes),
        );
    }

    private function text(
        InputInterface $input,
        string $option,
    ): ?string {
        /** @var string|null $value */
        $value = $input->getOption($option);

        return $value;
    }
}
