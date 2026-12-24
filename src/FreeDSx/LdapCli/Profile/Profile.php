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

namespace FreeDSx\LdapCli\Profile;

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Exception\InvalidInputException;

/**
 * The saved settings for one server, which never hold a password.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class Profile
{
    /**
     * @throws InvalidInputException
     */
    public function __construct(
        public string $name,
        public ServerTarget $target,
        public ?string $bindDn = null,
        public ?string $passwordFile = null,
        public ?string $baseDn = null,
    ) {
        if ($name === '') {
            throw new InvalidInputException('A profile needs a name.');
        }
        if ($passwordFile !== null && $bindDn === null) {
            throw new InvalidInputException('A password file (--password-file) needs a DN to bind as (--bind-dn).');
        }
        if ($baseDn !== null && ($baseDn === '' || !Dn::isValid($baseDn))) {
            throw new InvalidInputException('The base DN is not valid.');
        }
    }
}
