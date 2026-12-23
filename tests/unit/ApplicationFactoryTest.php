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

namespace Tests\Unit\FreeDSx\LdapCli;

use Composer\InstalledVersions;
use FreeDSx\LdapCli\ApplicationFactory;
use PHPUnit\Framework\TestCase;

final class ApplicationFactoryTest extends TestCase
{
    private ApplicationFactory $subject;

    protected function setUp(): void
    {
        $this->subject = new ApplicationFactory();
    }

    public function test_it_should_report_the_installed_version(): void
    {
        self::assertSame(
            InstalledVersions::getPrettyVersion('freedsx/ldap-cli'),
            $this->subject
                ->create()
                ->getVersion(),
        );
    }
}
