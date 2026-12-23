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

use Throwable;

/**
 * An expected failure, reported in plain words.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
interface CliExceptionInterface extends Throwable {}
