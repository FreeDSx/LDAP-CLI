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

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Support\FreeDSx\LdapCli\CliProcess;
use Tests\Support\FreeDSx\LdapCli\TestServer;

use const PHP_OS_FAMILY;

final class UserStateTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private const HELP_DESK = [
        EnvironmentSource::BIND_DN => TestServer::HELP_DESK_DN,
        EnvironmentSource::PASSWORD => 'help-secret',
    ];

    private const NO_RIGHTS = [
        EnvironmentSource::BIND_DN => 'bob',
        EnvironmentSource::PASSWORD => 'bob-secret',
    ];

    private TestServer $server;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->server = TestServer::start(TestServer::UNIX);
        $this->server->changeDefaultPolicy(
            Change::replace(
                'pwdLockout',
                'TRUE',
            ),
            Change::replace(
                'pwdMaxFailure',
                '2',
            ),
        );
        $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            input: <<<'LDIF'
                dn: dc=example,dc=com
                objectClass: domain

                dn: uid=help,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Help Desk
                sn: Desk
                userPassword: help-secret

                dn: ou=staff,dc=example,dc=com
                objectClass: organizationalUnit

                dn: uid=amy,ou=staff,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Amy Lee
                sn: Lee
                userPassword: amy-secret

                dn: uid=bob,ou=staff,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Bob Ray
                sn: Ray
                userPassword: bob-secret
                LDIF,
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }
    }

    /**
     * @param array<string, string> $identity
     */
    #[DataProvider('allowedProvider')]
    public function test_it_should_unlock_a_user_after_too_many_failed_logins(array $identity): void
    {
        $this->lockOut();
        $couldLogIn = $this->canLogIn();

        $process = $this->change(
            'user:unlock',
            $identity,
        );

        self::assertFalse($couldLogIn);
        self::assertSame(
            'Unlocked ' . self::AMY . "\n",
            $process->getOutput(),
        );
        self::assertTrue($this->canLogIn());
    }

    /**
     * @param array<string, string> $identity
     */
    #[DataProvider('allowedProvider')]
    public function test_it_should_disable_a_user_until_enabled(array $identity): void
    {
        $disabled = $this->change(
            'user:disable',
            $identity,
        );
        $couldLogIn = $this->canLogIn();
        $enabled = $this->change(
            'user:enable',
            $identity,
        );

        self::assertSame(
            'Disabled ' . self::AMY . "\n",
            $disabled->getOutput(),
        );
        self::assertFalse($couldLogIn);
        self::assertSame(
            'Enabled ' . self::AMY . "\n",
            $enabled->getOutput(),
        );
        self::assertTrue($this->canLogIn());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function allowedProvider(): iterable
    {
        yield 'by the manager' => [[]];
        yield 'by the help desk' => [self::HELP_DESK];
    }

    public function test_it_should_keep_a_user_disabled_when_only_asked_to_unlock(): void
    {
        $this->change('user:disable');

        $process = $this->change('user:unlock');

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            self::AMY . " is disabled, not locked by failed logins. Use user:enable.\n",
            $process->getErrorOutput(),
        );
        self::assertFalse($this->canLogIn());
    }

    public function test_it_should_keep_a_user_locked_out_when_only_asked_to_enable(): void
    {
        $this->lockOut();

        $process = $this->change('user:enable');

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            self::AMY . " is not disabled, but locked by failed logins. Use user:unlock.\n",
            $process->getErrorOutput(),
        );
        self::assertFalse($this->canLogIn());
    }

    public function test_it_should_let_a_user_who_was_locked_out_and_then_disabled_log_in_once_enabled(): void
    {
        $this->lockOut();
        $this->change('user:disable');

        $this->change('user:enable');

        self::assertTrue($this->canLogIn());
    }

    #[DataProvider('nothingToDoProvider')]
    public function test_it_should_succeed_when_there_is_nothing_to_do(
        string $command,
        string $message,
    ): void {
        $process = $this->change($command);

        self::assertSame(
            0,
            $process->getExitCode(),
        );
        self::assertSame(
            self::AMY . " $message\n",
            $process->getOutput(),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nothingToDoProvider(): iterable
    {
        yield 'unlocking' => [
            'user:unlock',
            'is not locked.',
        ];
        yield 'enabling' => [
            'user:enable',
            'is not disabled.',
        ];
    }

    #[DataProvider('managerProvider')]
    public function test_it_should_not_disable_the_account_that_is_logged_in(string $dn): void
    {
        $process = $this->execute([
            'user:disable',
            $dn,
        ]);

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            'You are logged in as ' . TestServer::MANAGER_DN . ". Use another account to disable it.\n",
            $process->getErrorOutput(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function managerProvider(): iterable
    {
        yield 'by the same DN' => [TestServer::MANAGER_DN];
        yield 'by a DN written in another way' => ['commonName=Manager, cn=config'];
    }

    #[DataProvider('noRightsProvider')]
    public function test_it_should_fail_without_the_rights_to_change_a_disabled_user(
        string $command,
        string $outcome,
    ): void {
        $this->change('user:disable');

        $process = $this->change(
            $command,
            self::NO_RIGHTS,
        );

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            self::AMY . " was not $outcome: insufficientAccessRights (50): Access denied.\n",
            $process->getErrorOutput(),
        );
        self::assertFalse($this->canLogIn());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function noRightsProvider(): iterable
    {
        yield 'unlocking' => [
            'user:unlock',
            'unlocked',
        ];
        yield 'disabling' => [
            'user:disable',
            'disabled',
        ];
        yield 'enabling' => [
            'user:enable',
            'enabled',
        ];
    }

    private function lockOut(): void
    {
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $this->server->acceptsLogin(
                self::AMY,
                'wrong',
            );
        }
    }

    private function canLogIn(): bool
    {
        return $this->server->acceptsLogin(
            self::AMY,
            'amy-secret',
        );
    }

    /**
     * @param array<string, string> $identity
     */
    private function change(
        string $command,
        array $identity = [],
    ): Process {
        return $this->execute(
            [
                $command,
                'amy',
                '--base-dn=dc=example,dc=com',
            ],
            $identity,
        );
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
            ],
            $input,
        );
    }
}
