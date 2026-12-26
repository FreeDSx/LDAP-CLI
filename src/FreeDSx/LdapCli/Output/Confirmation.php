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

namespace FreeDSx\LdapCli\Output;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;

/**
 * Asks before a command goes on, unless --yes is given.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class Confirmation
{
    private const YES = 'yes';

    public function __construct(private ConfirmationPromptInterface $prompt) {}

    public function defineOption(InputDefinition $definition): void
    {
        $definition->addOption(new InputOption(
            self::YES,
            'y',
            InputOption::VALUE_NONE,
            'Go on without asking',
        ));
    }

    /**
     * @throws InvalidInputException
     */
    public function assertPossible(InputInterface $input): void
    {
        if ($this->isGiven($input) || $this->prompt->isAvailable($input)) {
            return;
        }

        throw new InvalidInputException(
            'This can only be confirmed on a terminal, without -q or -n. Use --yes to go on without asking.',
        );
    }

    /**
     * @param list<string> $details lines to show before the question
     */
    public function isConfirmed(
        array $details,
        string $question,
        InputInterface $input,
        OutputInterface $output,
    ): bool {
        if ($this->isGiven($input)) {
            return true;
        }

        $errorOutput = ErrorOutput::of($output);
        $errorOutput->writeln(
            array_map(
                PrintableText::escape(...),
                [
                    ...$details,
                    '',
                ],
            ),
            OutputInterface::OUTPUT_RAW,
        );

        return $this->prompt->confirm(
            $question,
            $input,
            $errorOutput,
        );
    }

    private function isGiven(InputInterface $input): bool
    {
        return $input->getOption(self::YES) === true;
    }
}
