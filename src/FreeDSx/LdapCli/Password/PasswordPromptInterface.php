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
 * Asks the user for a password.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
interface PasswordPromptInterface
{
    /**
     * Whether there is a user who can answer.
     */
    public function isAvailable(InputInterface $input): bool;

    /**
     * The password as typed, without its line ending.
     *
     * @throws InvalidInputException
     */
    public function ask(
        string $question,
        InputInterface $input,
        OutputInterface $output,
    ): string;
}
