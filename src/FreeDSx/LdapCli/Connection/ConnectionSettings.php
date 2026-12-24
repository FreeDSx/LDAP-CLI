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

namespace FreeDSx\LdapCli\Connection;

use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Directory\DirectoryLayout;

/**
 * Everything needed to connect, with the password already read, and what is known of the directory.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ConnectionSettings
{
    public function __construct(
        public ServerTarget $target,
        public ?BindCredentials $credentials = null,
        public bool $mayCarryPasswords = false,
        public DirectoryLayout $layout = new DirectoryLayout(),
    ) {}
}
