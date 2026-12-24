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
 * Asks twice for the password to give an entry.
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
    public function read(
        string $dn,
        InputInterface $input,
        OutputInterface $output,
    ): string {
        if (!$this->prompt->isAvailable($input)) {
            throw new InvalidInputException(
                'The new password can only be asked for on a terminal, without -q or -n. Use --ldif.',
            );
        }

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
