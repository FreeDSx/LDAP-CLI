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

use FreeDSx\LdapCli\Output\PrintableText;
use FreeDSx\LdapCli\Profile\ProfileStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Deletes one profile.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Remove a saved profile',
)]
class ProfileRemoveCommand extends Command
{
    public const NAME = 'profile:remove';

    private const PROFILE = 'name';

    public function __construct(private readonly ProfileStore $profiles)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            self::PROFILE,
            InputArgument::REQUIRED,
            'Name of the profile',
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $name */
        $name = $input->getArgument(self::PROFILE);
        $this->profiles->remove($name);
        $output->writeln(
            sprintf(
                'Removed %s',
                PrintableText::escape($name),
            ),
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }
}
