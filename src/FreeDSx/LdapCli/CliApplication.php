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

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Exits 2 for a usage error and 1 for any other error.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class CliApplication extends Application
{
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
            $this->renderThrowable(
                $e,
                $output instanceof ConsoleOutputInterface
                    ? $output->getErrorOutput()
                    : $output,
            );

            return $e instanceof ExceptionInterface
                ? Command::INVALID
                : Command::FAILURE;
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
}
