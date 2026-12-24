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

namespace FreeDSx\LdapCli\Connection\Settings\Source;

use FreeDSx\LdapCli\Directory\DirectoryLayout;

/**
 * The connection settings one source gives.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ConnectionValues
{
    public function __construct(
        public ServerValues $server = new ServerValues(),
        public CredentialValues $credentials = new CredentialValues(),
        public bool $allowCleartext = false,
        public ?string $profile = null,
        public DirectoryLayout $layout = new DirectoryLayout(),
    ) {}
}
