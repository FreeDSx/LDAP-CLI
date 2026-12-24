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

namespace FreeDSx\LdapCli;

use FreeDSx\LdapCli\Exception\ChangeFailedException;
use FreeDSx\LdapCli\Exception\CliExceptionInterface;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\FailureReporter;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Reports every failure and chooses its exit code.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class CliApplication extends Application
{
    /**
     * Failed after a change was made, or without knowing whether it was.
     */
    public const INCOMPLETE = 3;

    public function __construct(
        private readonly FailureReporter $failures,
        string $name = 'UNKNOWN',
        string $version = 'UNKNOWN',
    ) {
        parent::__construct(
            $name,
            $version,
        );
    }

    public function doRun(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        try {
            // The console would offer a close match, and take the answer from piped data.
            $this->assertCommandExists($input);

            return parent::doRun(
                $input,
                $output,
            );
        } catch (Throwable $e) {
            $this->report(
                $e,
                ErrorOutput::of($output),
            );

            return $this->exitCode($e);
        }
    }

    private function assertCommandExists(InputInterface $input): void
    {
        $name = $this->getCommandName($input);
        if ($name === null) {
            return;
        }

        $this->find($name);
    }

    private function report(
        Throwable $failure,
        OutputInterface $output,
    ): void {
        if (!$failure instanceof CliExceptionInterface) {
            $this->renderThrowable(
                $failure,
                $output,
            );

            return;
        }

        $this->failures->report(
            $failure,
            $output,
        );
    }

    private function exitCode(Throwable $failure): int
    {
        return match (true) {
            $failure instanceof ExceptionInterface,
            $failure instanceof InvalidInputException => Command::INVALID,
            $failure instanceof UnfinishedChangeException,
            $failure instanceof ChangeFailedException && !$failure->isUnchanged() => self::INCOMPLETE,
            default => Command::FAILURE,
        };
    }
}
