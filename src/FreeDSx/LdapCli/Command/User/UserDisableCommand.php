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
 * Keeps a user from logging in until enabled again.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Disable a user, who then cannot log in',
)]
class UserDisableCommand extends UserStateCommand
{
    public const NAME = 'user:disable';

    protected function change(
        LdapClient $client,
        string $dn,
    ): string {
        $isChanged = $this->accounts->disable(
            $client,
            $dn,
        );

        return $isChanged
            ? "Disabled $dn"
            : "$dn is already disabled.";
    }
}
