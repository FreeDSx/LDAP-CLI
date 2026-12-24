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

namespace FreeDSx\LdapCli\Connection\Settings;

use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Directory\DirectoryLayout;

/**
 * The settings chosen from every source, before a password is asked for, and what to tell the user about any left out.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ResolvedConnection
{
    public function __construct(
        public ServerTarget $target,
        public CredentialValues $credentials,
        public bool $mayCarryPasswords,
        public DirectoryLayout $layout,
        public ?string $note = null,
    ) {}
}
