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

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Asks whether to go on with something.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
interface ConfirmationPromptInterface
{
    /**
     * Whether there is someone to ask.
     */
    public function isAvailable(InputInterface $input): bool;

    /**
     * Takes anything but a yes for a no.
     */
    public function confirm(
        string $question,
        InputInterface $input,
        OutputInterface $output,
    ): bool;
}
