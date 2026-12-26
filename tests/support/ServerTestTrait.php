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

namespace Tests\Support\FreeDSx\LdapCli;

use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use PHPUnit\Framework\Attributes\After;
use Symfony\Component\Process\Process;

use const PHP_OS_FAMILY;

/**
 * Runs the CLI against a server that lasts for one test.
 */
trait ServerTestTrait
{
    private TestServer $server;

    #[After]
    protected function stopServer(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }
    }

    private function startServer(string $transport = TestServer::UNIX): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->server = TestServer::start($transport);
    }

    /**
     * Logs in as the manager unless the environment names another account.
     *
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function execute(
        array $arguments,
        array $environment = [],
        string $input = '',
    ): Process {
        return CliProcess::run(
            $arguments,
            $environment + [
                EnvironmentSource::URI => $this->server->uri,
                EnvironmentSource::BIND_DN => TestServer::MANAGER_DN,
                EnvironmentSource::PASSWORD => TestServer::MANAGER_PASSWORD,
            ],
            $input,
        );
    }
}
