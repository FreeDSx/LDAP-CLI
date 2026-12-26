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

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

use function stream_isatty;

use const STDIN;

/**
 * Asks on the terminal.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ConsoleConfirmationPrompt implements ConfirmationPromptInterface
{
    public function __construct(private QuestionHelper $questions) {}

    public function isAvailable(InputInterface $input): bool
    {
        return $input->isInteractive()
            && stream_isatty(STDIN);
    }

    public function confirm(
        string $question,
        InputInterface $input,
        OutputInterface $output,
    ): bool {
        $text = OutputFormatter::escape(PrintableText::escape($question));

        return $this->questions->ask(
            $input,
            $output,
            new ConfirmationQuestion(
                "$text [y/N] ",
                false,
                '/\Ay(es)?\z/i',
            ),
        ) === true;
    }
}
