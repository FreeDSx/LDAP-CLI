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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reads the password to give an entry.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class NewPasswordReader
{
    public function __construct(private PasswordPromptInterface $prompt) {}

    /**
     * @throws InvalidInputException
     */
    public function fromFile(string $path): string
    {
        $password = PasswordFile::read(
            $path,
            'new password file',
        );
        if ($password === '') {
            throw new InvalidInputException('The new password file is empty.');
        }

        return $password;
    }

    /**
     * Says what to use instead when no one can answer.
     *
     * @throws InvalidInputException
     */
    public function assertCanAsk(
        string $instead,
        InputInterface $input,
    ): void {
        if ($this->prompt->isAvailable($input)) {
            return;
        }

        throw new InvalidInputException(
            "The new password can only be asked for on a terminal, without -q or -n. Use $instead.",
        );
    }

    /**
     * Asks twice, on a terminal.
     *
     * @throws InvalidInputException
     */
    public function ask(
        string $dn,
        InputInterface $input,
        OutputInterface $output,
    ): string {
        $password = $this->prompt->ask(
            "New password for $dn",
            $input,
            $output,
        );
        if ($password === '') {
            throw new InvalidInputException('The password is empty.');
        }

        $repeated = $this->prompt->ask(
            'Repeat the new password',
            $input,
            $output,
        );
        if ($password !== $repeated) {
            throw new InvalidInputException('The passwords do not match.');
        }

        return $password;
    }
}
