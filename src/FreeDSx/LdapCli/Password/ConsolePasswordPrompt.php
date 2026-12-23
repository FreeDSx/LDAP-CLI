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

namespace FreeDSx\LdapCli\Password;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Exception\MissingInputException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

use function is_string;
use function preg_replace;
use function shell_exec;
use function stream_isatty;

use const PHP_OS_FAMILY;
use const STDIN;

/**
 * Asks on the terminal without showing what is typed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ConsolePasswordPrompt implements PasswordPromptInterface
{
    public function __construct(private QuestionHelper $questions) {}

    public function isAvailable(InputInterface $input): bool
    {
        return $input->isInteractive()
            && stream_isatty(STDIN);
    }

    public function ask(
        string $question,
        InputInterface $input,
        OutputInterface $output,
    ): string {
        $text = OutputFormatter::escape(PrintableText::escape($question));
        try {
            $password = $this->questions->ask(
                $input,
                $output,
                (new Question("$text: "))
                    ->setHidden(true)
                    ->setHiddenFallback(false)
                    ->setTrimmable(false),
            );
        } catch (MissingInputException $e) {
            $this->showTyping();
            $output->writeln('');

            throw new InvalidInputException(
                'No password was given.',
                previous: $e,
            );
        }
        if (!is_string($password)) {
            return '';
        }

        return (string) preg_replace(
            '/\r?\n\z/',
            '',
            $password,
        );
    }

    private function showTyping(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        // The console leaves typing hidden when the input ends early.
        shell_exec('stty echo 2>/dev/null');
    }
}
