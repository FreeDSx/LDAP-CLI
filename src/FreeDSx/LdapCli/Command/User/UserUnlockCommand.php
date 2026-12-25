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
 * Lets a user log in again after too many failed logins.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Unlock a user after too many failed logins',
)]
class UserUnlockCommand extends UserStateCommand
{
    public const NAME = 'user:unlock';

    protected function change(
        LdapClient $client,
        string $dn,
    ): string {
        $isChanged = $this->accounts->unlock(
            $client,
            $dn,
        );

        return $isChanged
            ? "Unlocked $dn"
            : "$dn is not locked.";
    }
}
