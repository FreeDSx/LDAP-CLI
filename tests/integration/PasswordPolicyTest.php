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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Support\FreeDSx\LdapCli\CliProcess;
use Tests\Support\FreeDSx\LdapCli\ServerTestTrait;
use Tests\Support\FreeDSx\LdapCli\TestServer;

use function implode;
use function str_contains;

final class PasswordPolicyTest extends TestCase
{
    use ServerTestTrait;

    private const STAFF = 'cn=staff,cn=password policies,cn=shared';

    protected function setUp(): void
    {
        $this->startServer();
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
                LDIF,
        );
    }

    public function test_it_should_create_a_policy_that_is_enforced_for_its_users(): void
    {
        $created = $this->execute([
            'password-policy:create',
            'staff',
            '--min-length=14',
            '--yes',
        ]);
        $user = [
            'dn: uid=amy,dc=example,dc=com',
            'objectClass: inetOrgPerson',
            'cn: Amy',
            'sn: Lee',
            'freeDSxPasswordPolicy: ' . self::STAFF,
        ];

        $refused = $this->createEntry([
            ...$user,
            'userPassword: thirteen-char',
        ]);
        $accepted = $this->createEntry([
            ...$user,
            'userPassword: fourteen-chars',
        ]);

        self::assertSame(
            'Created ' . self::STAFF . "\n",
            $created->getOutput(),
        );
        self::assertStringContainsString(
            'uid=amy,dc=example,dc=com was not created (LDIF line 1): constraintViolation (19)',
            $refused->getErrorOutput(),
        );
        self::assertSame(
            0,
            $accepted->getExitCode(),
        );
    }

    public function test_it_should_store_every_setting_that_can_be_typed(): void
    {
        $created = $this->execute([
            'password-policy:create',
            'staff',
            '--min-length=14',
            '--max-length=64',
            '--history=5',
            '--min-age=1h',
            '--max-age=90d',
            '--expire-warning=7d',
            '--grace-logins=3',
            '--max-idle=30d',
            '--must-change',
            '--safe-modify',
            '--max-failures=5',
            '--lockout-duration=15m',
            '--failure-interval=10m',
            '--min-delay=1',
            '--max-delay=30',
            '--storage-scheme=bcrypt',
            'pwdCheckQuality=strict',
            'pwdGraceExpiry=2d',
            'pwdAllowUserChange=yes',
            'pwdMaxRecordedFailure=10',
            '--yes',
        ]);

        $shown = $this->execute([
            'password-policy:show',
            'staff',
        ]);

        self::assertSame(
            0,
            $created->getExitCode(),
        );
        self::assertSame(
            <<<'TEXT'
                cn=staff,cn=password policies,cn=shared
                  Minimum length                    14
                  Maximum length                    64
                  Quality check                     strict
                  Old passwords refused             5
                  Minimum age                       1 hour
                  Maximum age                       90 days
                  Warning before expiry             7 days
                  Logins after expiry               3
                  Time for logins after expiry      2 days
                  Maximum time unused               30 days
                  Must change after a reset         yes
                  Users can change it               yes
                  Old password needed to change it  yes
                  Lockout after failures            yes
                  Failures to lock out              5
                  Lockout duration                  15 minutes
                  Failures forgotten after          10 minutes
                  Failures kept on record           10
                  Delay after a failure             1 second
                  Longest delay after failures      30 seconds
                  Storage scheme                    bcrypt

                TEXT,
            $shown->getOutput(),
        );
        self::assertSame(
            '',
            $shown->getErrorOutput(),
        );
    }

    public function test_it_should_change_a_policy_for_its_users(): void
    {
        $this->execute([
            'password-policy:create',
            'staff',
            '--max-age=90d',
            '--yes',
        ]);

        $changed = $this->execute([
            'password-policy:edit',
            'staff',
            '--min-length=14',
            '--max-age=none',
        ]);
        $refused = $this->createEntry([
            'dn: uid=amy,dc=example,dc=com',
            'objectClass: inetOrgPerson',
            'cn: Amy',
            'sn: Lee',
            'freeDSxPasswordPolicy: ' . self::STAFF,
            'userPassword: thirteen-char',
        ]);

        self::assertSame(
            'Changed ' . self::STAFF . "\n"
            . "  Minimum length  12 -> 14\n"
            . "  Maximum age     90 days -> not set\n",
            $changed->getOutput(),
        );
        self::assertStringContainsString(
            'constraintViolation (19)',
            $refused->getErrorOutput(),
        );
        self::assertNull($this->server->find(self::STAFF)?->get('pwdMaxAge'));
    }

    public function test_it_should_change_a_policy_that_is_not_shared(): void
    {
        $dn = 'cn=contractors,dc=example,dc=com';
        $this->createEntry([
            "dn: $dn",
            'objectClass: device',
            'objectClass: pwdPolicy',
            'cn: contractors',
            'pwdAttribute: userPassword',
            'pwdMinLength: 8',
        ]);

        $process = $this->execute([
            'password-policy:edit',
            $dn,
            '--min-length=14',
        ]);

        self::assertSame(
            "Changed $dn\n  Minimum length  8 -> 14\n",
            $process->getOutput(),
        );
        self::assertSame(
            ['14'],
            $this->server
                ->find($dn)
                ?->get('pwdMinLength')
                ?->getValues(),
        );
    }

    public function test_it_should_not_change_a_policy_when_the_stored_settings_contradict_it(): void
    {
        $this->execute([
            'password-policy:create',
            'staff',
            '--yes',
        ]);

        $process = $this->execute([
            'password-policy:edit',
            'staff',
            '--max-length=8',
        ]);

        self::assertSame(
            "--min-length (currently 12) cannot be more than --max-length. Nothing was changed.\n",
            $process->getErrorOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertNull($this->server->find(self::STAFF)?->get('pwdMaxLength'));
    }

    public function test_it_should_list_the_shared_policies(): void
    {
        $this->execute([
            'password-policy:create',
            'staff, old',
            '--yes',
        ]);

        $process = $this->execute(['password-policy:list']);

        self::assertSame(
            "default (the server default)\nstaff, old\n",
            $process->getOutput(),
        );
    }

    #[DataProvider('answerProvider')]
    public function test_it_should_ask_before_creating_a_policy(
        string $answer,
        int $exitCode,
    ): void {
        $process = CliProcess::runOnTerminal(
            [
                'password-policy:create',
                'staff',
                '--uri',
                $this->server->uri,
                '--bind-dn',
                TestServer::MANAGER_DN,
            ],
            $answer . "\n" . TestServer::MANAGER_PASSWORD . "\n",
        );

        self::assertStringContainsString(
            'Create this password policy? [y/N]',
            $process->getErrorOutput(),
        );
        self::assertSame(
            $exitCode,
            $process->getExitCode(),
        );
        self::assertSame(
            $exitCode !== 0,
            str_contains(
                $process->getErrorOutput(),
                'The password policy was not created.',
            ),
        );
        self::assertSame(
            $exitCode === 0,
            $this->server->find(self::STAFF) !== null,
        );
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function answerProvider(): iterable
    {
        yield 'yes' => [
            'y',
            0,
        ];
        yield 'nothing' => [
            '',
            1,
        ];
        yield 'something else' => [
            'yikes',
            1,
        ];
        yield 'the end of the input' => [
            "\x04",
            1,
        ];
    }

    /**
     * @param list<string> $options
     */
    #[DataProvider('unavailableProvider')]
    public function test_it_should_not_create_a_policy_when_no_one_can_be_asked(
        array $options,
        bool $onTerminal,
    ): void {
        $arguments = [
            'password-policy:create',
            'staff',
            '--uri',
            $this->server->uri,
            '--bind-dn',
            TestServer::MANAGER_DN,
            ...$options,
        ];
        $process = $onTerminal
            ? CliProcess::runOnTerminal(
                $arguments,
                "y\n" . TestServer::MANAGER_PASSWORD . "\n",
            )
            : $this->execute(
                $arguments,
                input: "y\n",
            );

        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertNull($this->server->find(self::STAFF));
    }

    /**
     * @return iterable<string, array{list<string>, bool}>
     */
    public static function unavailableProvider(): iterable
    {
        yield 'no terminal' => [
            [],
            false,
        ];
        yield 'no interaction' => [
            ['-n'],
            true,
        ];
        yield 'quiet' => [
            ['-q'],
            true,
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('managerOnlyProvider')]
    public function test_it_should_say_that_only_the_manager_can_use_shared_policies(array $arguments): void
    {
        $process = $this->execute(
            $arguments,
            [
                EnvironmentSource::BIND_DN => TestServer::HELP_DESK_DN,
                EnvironmentSource::PASSWORD => 'help-secret',
            ],
        );

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringEndsWith(
            'Only the manager of the server can see or change its shared password policies. '
            . "Give the DN of the manager with --bind-dn.\n",
            $process->getErrorOutput(),
        );
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function managerOnlyProvider(): iterable
    {
        yield 'create' => [
            [
                'password-policy:create',
                'staff',
                '--yes',
            ],
        ];
        yield 'edit' => [
            [
                'password-policy:edit',
                'default',
                '--min-length=14',
            ],
        ];
        yield 'list' => [['password-policy:list']];
        yield 'show' => [
            [
                'password-policy:show',
                'default',
            ],
        ];
    }

    /**
     * @param list<string> $lines
     */
    private function createEntry(array $lines): Process
    {
        return $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            input: implode(
                "\n",
                $lines,
            ),
        );
    }
}
