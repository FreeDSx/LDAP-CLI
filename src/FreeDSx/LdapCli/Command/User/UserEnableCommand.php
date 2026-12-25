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

namespace FreeDSx\LdapCli\Command\User;

use FreeDSx\Ldap\LdapClient;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Lets a disabled user log in again.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Enable a user who was disabled',
)]
class UserEnableCommand extends UserStateCommand
{
    public const NAME = 'user:enable';

    protected function change(
        LdapClient $client,
        string $dn,
    ): string {
        $isChanged = $this->accounts->enable(
            $client,
            $dn,
        );

        return $isChanged
            ? "Enabled $dn"
            : "$dn is not disabled.";
    }
}
