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

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileFormat;
use FreeDSx\LdapCli\Profile\ProfileStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;
use function sprintf;

/**
 * Shows every profile with its settings, and says which ones cannot be used.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Show the saved profiles',
)]
class ProfileListCommand extends Command
{
    public const NAME = 'profile:list';

    public function __construct(
        private readonly ProfileStore $profiles,
        private readonly ProfileFormat $format,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $names = $this->profiles->names();
        if ($names === []) {
            ErrorOutput::of($output)->writeln('There are no saved profiles.');
        }

        $exitCode = Command::SUCCESS;
        foreach ($names as $name) {
            try {
                $this->show(
                    $this->profiles->get($name),
                    $output,
                );
            } catch (InvalidInputException $e) {
                $exitCode = Command::INVALID;
                ErrorOutput::of($output)->writeln(
                    PrintableText::escape($e->getMessage()),
                    OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET,
                );
            }
        }

        return $exitCode;
    }

    private function show(
        Profile $profile,
        OutputInterface $output,
    ): void {
        $lines = [$profile->name];
        foreach ($this->format->toSettings($profile) as $setting => $value) {
            $lines[] = sprintf(
                '  %s: %s',
                $setting,
                $value === true
                    ? 'true'
                    : $value,
            );
        }

        $output->writeln(
            array_map(
                PrintableText::escape(...),
                $lines,
            ),
            OutputInterface::OUTPUT_RAW,
        );
    }
}
