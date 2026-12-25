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

final class UserCreateTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private const NAMES = [
        '--first-name=Amy',
        '--last-name=Lee',
    ];

    private const LOCATION = [
        '--base-dn=dc=example,dc=com',
        '--users-path=ou=staff',
    ];

    private TemporaryDirectory $directory;

    private TestServer $server;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->directory = TemporaryDirectory::create();
        $this->server = TestServer::start(TestServer::UNIX);
        $this->execute([
            'entry:create',
            'dc=example,dc=com',
            'objectClass=domain',
        ]);
        $this->execute([
            'entry:create',
            'ou=staff,dc=example,dc=com',
            'objectClass=organizationalUnit',
        ]);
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

    public function test_it_should_create_a_user_where_the_profile_says_who_can_log_in_by_username(): void
    {
        $this->execute([
            'profile:set',
            'default',
            '--uri',
            $this->server->uri,
            ...self::LOCATION,
        ]);

        $process = $this->execute(
            [
                'user:create',
                'amy',
                ...self::NAMES,
                '--mail=amy@example.com',
                'title=Engineer',
                '--new-password-file',
                $this->directory->write(
                    'new-password',
                    "amy-secret\n",
                ),
            ],
            [EnvironmentSource::URI => ''],
        );

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            'Created ' . self::AMY . "\n",
            $process->getOutput(),
        );
        $user = $this->server->find(self::AMY);
        self::assertSame(
            ['Amy Lee'],
            $user?->get('cn')?->getValues(),
        );
        self::assertSame(
            ['Engineer'],
            $user->get('title')?->getValues(),
        );
        $this->assertCanLogIn(
            'amy',
            'amy-secret',
        );
    }

    public function test_it_should_create_a_username_that_has_to_be_escaped(): void
    {
        $process = $this->execute([
            'user:create',
            'lee, (bob)*',
            '--last-name=Lee',
            ...self::LOCATION,
            '--new-password-file',
            $this->directory->write(
                'new-password',
                'bob-secret',
            ),
        ]);

        self::assertSame(
            "Created uid=lee\\2c (bob)*,ou=staff,dc=example,dc=com\n",
            $process->getOutput(),
        );
        $this->assertCanLogIn(
            'lee, (bob)*',
            'bob-secret',
        );
    }

    public function test_it_should_say_which_rule_of_the_policy_refused_the_password(): void
    {
        $this->execute([
            'entry:create',
            TestServer::POLICY_DN,
            'objectClass=device',
            'objectClass=pwdPolicy',
            'pwdAttribute=userPassword',
            'pwdMinLength=8',
        ]);

        $process = $this->execute([
            'user:create',
            'amy',
            ...self::NAMES,
            ...self::LOCATION,
            '--new-password-file',
            $this->directory->write(
                'new-password',
                'short',
            ),
        ]);

        self::assertSame(
            self::AMY . " was not created: constraintViolation (19): The password is too short.\n",
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_refuse_a_username_that_is_taken_elsewhere(): void
    {
        $this->execute([
            'entry:create',
            'uid=amy,dc=example,dc=com',
            'objectClass=inetOrgPerson',
            'cn=Amy',
            'sn=Lee',
        ]);

        $process = $this->createWithoutPassword(self::LOCATION);

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'The username amy is taken by uid=amy,dc=example,dc=com.',
            $process->getErrorOutput(),
        );
        self::assertNull($this->server->find(self::AMY));
    }

    public function test_it_should_say_what_to_do_when_the_location_does_not_exist(): void
    {
        $process = $this->createWithoutPassword([
            '--base-dn=dc=example,dc=com',
            '--users-path=ou=missing',
        ]);

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'ou=missing,dc=example,dc=com does not exist. Create it with entry:create, or choose another location',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_ask_for_the_new_password_twice_on_a_terminal(): void
    {
        if (!Process::isPtySupported()) {
            self::markTestSkipped('No terminal can be opened.');
        }

        $process = CliProcess::runOnTerminal(
            [
                'user:create',
                'amy',
                ...self::NAMES,
                ...self::LOCATION,
                '--uri',
                $this->server->uri,
                '--bind-dn',
                TestServer::MANAGER_DN,
            ],
            TestServer::MANAGER_PASSWORD . "\namy-secret\namy-secret\n",
        );

        self::assertSame(
            0,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'Repeat the new password',
            $process->getErrorOutput(),
        );
        self::assertStringContainsString(
            'Created ' . self::AMY,
            $process->getOutput(),
        );
        self::assertNotNull($this->server->find(self::AMY)?->get('userPassword'));
    }

    private function assertCanLogIn(
        string $username,
        string $password,
    ): void {
        self::assertStringContainsString(
            'insufficientAccessRights (50)',
            $this->execute(
                [
                    'entry:create',
                    'ou=sales,dc=example,dc=com',
                    'objectClass=organizationalUnit',
                ],
                [
                    EnvironmentSource::BIND_DN => $username,
                    EnvironmentSource::PASSWORD => $password,
                ],
            )->getErrorOutput(),
        );
    }

    /**
     * @param list<string> $location
     */
    private function createWithoutPassword(array $location): Process
    {
        return $this->execute([
            'user:create',
            'amy',
            ...self::NAMES,
            ...$location,
            '--no-password',
        ]);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function execute(
        array $arguments,
        array $environment = [],
    ): Process {
        return CliProcess::run(
            $arguments,
            $environment + [
                EnvironmentSource::URI => $this->server->uri,
                EnvironmentSource::BIND_DN => TestServer::MANAGER_DN,
                EnvironmentSource::PASSWORD => TestServer::MANAGER_PASSWORD,
                'XDG_CONFIG_HOME' => $this->directory->path,
            ],
        );
    }
}
