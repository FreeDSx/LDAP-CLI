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

namespace FreeDSx\LdapCli\Exception;

use FreeDSx\LdapCli\Connection\Server\ServerUri;
use Throwable;

/**
 * The server could not be reached, encrypted to or bound to.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class ConnectFailedException extends RuntimeException
{
    public function __construct(
        public readonly ServerUri $server,
        public readonly Throwable $reason,
        public readonly bool $isAnonymous = false,
    ) {
        parent::__construct(
            'The connection failed.',
            previous: $reason,
        );
    }
}
