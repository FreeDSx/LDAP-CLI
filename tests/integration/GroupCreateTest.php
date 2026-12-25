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

namespace Tests\Integration\FreeDSx\LdapCli;

use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Support\FreeDSx\LdapCli\CliProcess;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;
use Tests\Support\FreeDSx\LdapCli\TestServer;

use const PHP_OS_FAMILY;

final class GroupCreateTest extends TestCase
{
    private const DEVELOPERS = 'cn=developers,ou=groups,dc=example,dc=com';

    private TemporaryDirectory $directory;

    private TestServer $server;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->directory = TemporaryDirectory::create();
        $this->server = TestServer::start(TestServer::UNIX);
        $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            input: <<<'LDIF'
                dn: dc=example,dc=com
                objectClass: domain

                dn: ou=groups,dc=example,dc=com
                objectClass: organizationalUnit
                LDIF,
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }
        if (isset($this->directory)) {
            $this->directory->remove();
        }
    }

    public function test_it_should_create_a_group_without_members_where_the_profile_says(): void
    {
        $this->execute([
            'profile:set',
            'default',
            '--uri',
            $this->server->uri,
            '--base-dn=dc=example,dc=com',
            '--groups-path=ou=groups',
        ]);

        $process = $this->execute(
            [
                'group:create',
                'developers',
                'ou=Engineering',
                '--description=Development team',
            ],
            [EnvironmentSource::URI => ''],
        );

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            'Created ' . self::DEVELOPERS . "\n",
            $process->getOutput(),
        );
        self::assertEquals(
            [
                'objectClass' => [
                    'groupOfNames',
                    'top',
                ],
                'cn' => ['developers'],
                'description' => ['Development team'],
                'ou' => ['Engineering'],
            ],
            $this->server
                ->find(self::DEVELOPERS)
                ?->toArray(),
        );
    }

    public function test_it_should_refuse_a_group_that_exists(): void
    {
        $this->create('ou=groups');

        $process = $this->create('ou=groups');

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringStartsWith(
            self::DEVELOPERS . ' was not created: entryAlreadyExists (68)',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_say_what_to_do_when_the_location_does_not_exist(): void
    {
        $process = $this->create('ou=missing');

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            'ou=missing,dc=example,dc=com does not exist. Create it with entry:create, '
            . "or choose another location with --groups-path or in the profile.\n",
            $process->getErrorOutput(),
        );
    }

    private function create(string $groupsPath): Process
    {
        return $this->execute([
            'group:create',
            'developers',
            '--base-dn=dc=example,dc=com',
            "--groups-path=$groupsPath",
        ]);
    }

    /**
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
                'XDG_CONFIG_HOME' => $this->directory->path,
            ],
            $input,
        );
    }
}
