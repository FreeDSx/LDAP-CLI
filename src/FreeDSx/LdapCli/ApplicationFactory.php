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

namespace FreeDSx\LdapCli;

use Composer\InstalledVersions;
use FreeDSx\LdapCli\Output\FailureReporter;
use Symfony\Component\Console\Application;

/**
 * Builds the console application.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class ApplicationFactory
{
    private const NAME = 'FreeDSx LDAP CLI';

    private const PACKAGE = 'freedsx/ldap-cli';

    public function create(): Application
    {
        return new CliApplication(
            new FailureReporter(),
            self::NAME,
            InstalledVersions::getPrettyVersion(self::PACKAGE) ?? 'UNKNOWN',
        );
    }
}
