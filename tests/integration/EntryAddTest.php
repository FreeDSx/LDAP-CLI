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
use Tests\Support\FreeDSx\LdapCli\TestServer;

use const PHP_OS_FAMILY;

final class EntryAddTest extends TestCase
{
    private const BASE = [
        'dc=example,dc=com',
        'objectClass=domain',
    ];

    private const AMY = 'cn=amy,dc=example,dc=com';

    private const LDIF = <<<'LDIF'
        dn: dc=example,dc=com
        objectClass: domain
        dc: example

        dn: cn=amy,ou=missing,dc=example,dc=com
        objectClass: person
        cn: amy
        sn: amy

        dn: ou=people,dc=example,dc=com
        objectClass: organizationalUnit
        LDIF;

    private TestServer $server;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->server = TestServer::start(TestServer::UNIX);
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }
    }

    public function test_it_should_add_an_entry_from_arguments(): void
    {
        $process = $this->add([
            ...self::BASE,
            'description=One',
            'description=Two = 2',
        ]);

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            "Added dc=example,dc=com\n",
            $process->getOutput(),
        );
        self::assertSame(
            0,
            $process->getExitCode(),
        );
        self::assertSame(
            [
                'One',
                'Two = 2',
            ],
            $this->server
                ->find(TestServer::BASE_DN)
                ?->get('description')
                ?->getValues(),
        );
    }

    public function test_it_should_stop_at_the_first_refusal_in_ldif_from_standard_input(): void
    {
        $process = $this->add(
            ['--ldif=-'],
            input: self::LDIF,
        );

        self::assertSame(
            3,
            $process->getExitCode(),
        );
        self::assertSame(
            "Added dc=example,dc=com\n",
            $process->getOutput(),
        );
        self::assertStringContainsString(
            'cn=amy,ou=missing,dc=example,dc=com was not added (LDIF line 5): noSuchObject (32)',
            $process->getErrorOutput(),
        );
        self::assertNull($this->server->find('ou=people,dc=example,dc=com'));
    }

    public function test_it_should_exit_one_for_an_entry_that_exists(): void
    {
        $this->add(self::BASE);
        $process = $this->add(self::BASE);

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'entryAlreadyExists (68)',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_never_print_a_wrong_password(): void
    {
        $process = $this->add(
            [
                ...self::BASE,
                '-vvv',
            ],
            password: 'wrong-secret',
        );

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'refused the bind: invalidCredentials (49)',
            $process->getErrorOutput(),
        );
        self::assertStringNotContainsString(
            'wrong-secret',
            $process->getOutput() . $process->getErrorOutput(),
        );
    }

    public function test_it_should_ask_for_the_bind_and_new_passwords_on_a_terminal(): void
    {
        if (!Process::isPtySupported()) {
            self::markTestSkipped('No terminal can be opened.');
        }

        $this->add(self::BASE);
        $process = CliProcess::runOnTerminal(
            [
                'entry:add',
                self::AMY,
                'objectClass=person',
                'sn=Lee',
                'userPassword',
                '--uri',
                $this->server->uri,
                '--bind-dn',
                TestServer::MANAGER_DN,
            ],
            TestServer::MANAGER_PASSWORD . "\namy-secret\namy-secret\n",
        );

        self::assertStringContainsString(
            'Added ' . self::AMY,
            $process->getOutput(),
        );
        self::assertStringContainsString(
            'insufficientAccessRights (50)',
            $this->add(
                [
                    'ou=people,dc=example,dc=com',
                    'objectClass=organizationalUnit',
                ],
                password: 'amy-secret',
                bindDn: self::AMY,
            )->getErrorOutput(),
        );
    }

    /**
     * @param list<string> $arguments
     */
    private function add(
        array $arguments,
        string $input = '',
        string $password = TestServer::MANAGER_PASSWORD,
        string $bindDn = TestServer::MANAGER_DN,
    ): Process {
        return CliProcess::run(
            [
                'entry:add',
                ...$arguments,
            ],
            [
                EnvironmentSource::URI => $this->server->uri,
                EnvironmentSource::BIND_DN => $bindDn,
                EnvironmentSource::PASSWORD => $password,
            ],
            $input,
        );
    }
}
