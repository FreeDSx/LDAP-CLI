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

namespace FreeDSx\LdapCli\Command\Profile;

use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\AbsolutePath;
use FreeDSx\LdapCli\File\FileReader;
use FreeDSx\LdapCli\File\PathTrust;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_string;
use function sprintf;

/**
 * Saves the settings for one server.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Save the connection settings for a server',
)]
class ProfileSetCommand extends Command
{
    public const NAME = 'profile:set';

    private const PROFILE = 'name';

    private const BASE_DN = 'base-dn';

    private const FORCE = 'force';

    public function __construct(
        private readonly ProfileStore $profiles,
        private readonly OptionSource $options,
        private readonly PathTrust $trust,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->options->defineForProfile($this->getDefinition());
        $this
            ->addArgument(
                self::PROFILE,
                InputArgument::REQUIRED,
                'Name of the profile',
            )
            ->addOption(
                self::BASE_DN,
                mode: InputOption::VALUE_REQUIRED,
                description: 'DN that holds the users and groups',
            )
            ->addOption(
                self::FORCE,
                mode: InputOption::VALUE_NONE,
                description: 'Replace the profile if it exists',
            )
            ->addUsage('default --uri ldaps://ldap.example.com --bind-dn cn=manager,cn=config');
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $profile = $this->profile($input);
        if ($input->getOption(self::FORCE) !== true && $this->profiles->has($profile->name)) {
            throw new InvalidInputException(sprintf(
                'The profile "%s" exists. Use --force to replace all of its settings.',
                $profile->name,
            ));
        }

        $this->profiles->save($profile);
        $output->writeln(
            sprintf(
                'Saved %s',
                PrintableText::escape($profile->name),
            ),
            OutputInterface::OUTPUT_RAW,
        );
        if ($profile->passwordFile !== null && $this->trust->isReadableByOthers($profile->passwordFile)) {
            ErrorOutput::of($output)->writeln(
                'Other users can read the password file. Remove their access with chmod go-r.',
            );
        }

        return Command::SUCCESS;
    }

    private function profile(InputInterface $input): Profile
    {
        /** @var string $name */
        $name = $input->getArgument(self::PROFILE);
        $baseDn = $input->getOption(self::BASE_DN);
        $options = $this->options->read($input);
        if ($options->server->uri === null) {
            throw new InvalidInputException('A profile needs a server. Use --uri.');
        }

        return new Profile(
            $name,
            new ServerTarget(
                ServerUri::parse($options->server->uri),
                $options->server->useStartTls,
                $this->file(
                    $options->server->caFile,
                    'CA certificate file',
                ),
            ),
            $options->credentials->bindDn,
            $this->file(
                $options->credentials->passwordFile,
                'password file',
            ),
            is_string($baseDn)
                ? $baseDn
                : null,
        );
    }

    private function file(
        ?string $path,
        string $description,
    ): ?string {
        if ($path === null) {
            return null;
        }

        $absolute = AbsolutePath::of($path);
        FileReader::assertReadable(
            $absolute,
            $description,
        );

        return $absolute;
    }
}
