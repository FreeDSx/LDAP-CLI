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
use Tests\Support\FreeDSx\LdapCli\CliProcess;
use Tests\Support\FreeDSx\LdapCli\ServerTestTrait;
use Tests\Support\FreeDSx\LdapCli\TestServer;

final class PasswordPolicyAssignmentTest extends TestCase
{
    use ServerTestTrait;

    private const STAFF = 'cn=staff,cn=password policies,cn=shared';

    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = 'uid=bob,dc=example,dc=com';

    private const DEVELOPERS = 'cn=developers,dc=example,dc=com';

    private const BASE_DN = '--base-dn=dc=example,dc=com';

    private const TOO_SHORT = 'thirteen-char';

    private const ADMINISTRATOR = [
        EnvironmentSource::BIND_DN => TestServer::ADMINISTRATOR_DN,
        EnvironmentSource::PASSWORD => 'admin-secret',
    ];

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

                dn: uid=admin,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Admin
                sn: Admin
                userPassword: admin-secret

                dn: uid=amy,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Amy
                sn: Lee

                dn: uid=bob,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Bob
                sn: Ray

                dn: cn=developers,dc=example,dc=com
                objectClass: groupOfNames
                cn: developers
                member: uid=amy,dc=example,dc=com

                dn: ou=staff,dc=example,dc=com
                objectClass: organizationalUnit

                dn: cn=contractors,dc=example,dc=com
                objectClass: device
                objectClass: pwdPolicy
                cn: contractors
                pwdAttribute: userPassword
                LDIF,
        );
        $this->execute([
            'password-policy:create',
            'staff',
            '--min-length=14',
            '--yes',
        ]);
    }

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('identityProvider')]
    public function test_it_should_enforce_a_policy_until_it_is_unassigned(array $environment): void
    {
        $assigned = $this->execute(
            [
                'password-policy:assign',
                'staff',
                'amy',
                self::BOB,
                self::BASE_DN,
                '--yes',
            ],
            $environment,
        );
        $isShortAccepted = $this->server->acceptsPassword(
            self::AMY,
            self::TOO_SHORT,
        );
        $unassigned = $this->execute(
            [
                'password-policy:unassign',
                self::AMY,
                TestServer::ADMINISTRATOR_DN,
                '--yes',
            ],
            $environment,
        );

        self::assertSame(
            'Assigned ' . self::STAFF . ' to ' . self::AMY . "\n"
            . 'Assigned ' . self::STAFF . ' to ' . self::BOB . "\n",
            $assigned->getOutput(),
        );
        self::assertFalse($isShortAccepted);
        self::assertSame(
            'Unassigned the policy of ' . self::AMY . "\n"
            . TestServer::ADMINISTRATOR_DN . " has no policy of its own.\n",
            $unassigned->getOutput(),
        );
        self::assertTrue($this->server->acceptsPassword(
            self::AMY,
            self::TOO_SHORT,
        ));
        self::assertFalse($this->server->acceptsPassword(
            self::BOB,
            self::TOO_SHORT,
        ));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function identityProvider(): iterable
    {
        yield 'as the manager' => [[]];
        yield 'as an administrator' => [self::ADMINISTRATOR];
    }

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('refusedProvider')]
    public function test_it_should_change_nobody_when_something_is_refused(
        array $environment,
        string $policy,
        string $lastUser,
        string $reason,
    ): void {
        $process = $this->execute(
            [
                'password-policy:assign',
                $policy,
                self::AMY,
                $lastUser,
                '--yes',
            ],
            $environment,
        );

        self::assertStringContainsString(
            $reason,
            $process->getErrorOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertNull($this->policyOf(self::AMY));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'a missing policy' => [
            [],
            'unknown',
            self::BOB,
            'cn=unknown,cn=password policies,cn=shared does not exist',
        ];
        yield 'a missing policy that cannot be read' => [
            self::ADMINISTRATOR,
            'unknown',
            self::BOB,
            self::AMY . ' was not given the policy: constraintViolation (19)',
        ];
        yield 'an entry that is not a policy' => [
            self::ADMINISTRATOR,
            self::DEVELOPERS,
            self::BOB,
            self::DEVELOPERS . ' is not a password policy.',
        ];
        yield 'a group' => [
            [],
            'staff',
            self::DEVELOPERS,
            self::DEVELOPERS . ' is a group',
        ];
        yield 'a branch' => [
            [],
            'staff',
            'ou=staff,dc=example,dc=com',
            'ou=staff,dc=example,dc=com is a group or a branch',
        ];
        yield 'a missing user' => [
            [],
            'staff',
            'uid=cat,dc=example,dc=com',
            'uid=cat,dc=example,dc=com does not exist',
        ];
    }

    #[DataProvider('answerProvider')]
    public function test_it_should_ask_before_assigning_a_policy(
        string $answer,
        int $exitCode,
        ?string $policy,
    ): void {
        $process = CliProcess::runOnTerminal(
            [
                'password-policy:assign',
                'staff',
                self::AMY,
                '--uri',
                $this->server->uri,
                '--bind-dn',
                TestServer::MANAGER_DN,
            ],
            TestServer::MANAGER_PASSWORD . "\n$answer\n",
        );

        self::assertStringContainsString(
            'Assign this password policy? [y/N]',
            $process->getErrorOutput(),
        );
        self::assertSame(
            $exitCode,
            $process->getExitCode(),
        );
        self::assertSame(
            $policy,
            $this->policyOf(self::AMY),
        );
    }

    /**
     * @return iterable<string, array{string, int, string|null}>
     */
    public static function answerProvider(): iterable
    {
        yield 'yes' => [
            'y',
            0,
            self::STAFF,
        ];
        yield 'nothing' => [
            '',
            1,
            null,
        ];
    }

    public function test_it_should_say_who_was_changed_when_a_later_user_is_refused(): void
    {
        $process = $this->execute([
            'password-policy:assign',
            'staff',
            self::AMY,
            TestServer::MANAGER_DN,
            self::BOB,
            '--yes',
        ]);

        self::assertSame(
            'Assigned ' . self::STAFF . ' to ' . self::AMY . "\n",
            $process->getOutput(),
        );
        self::assertStringStartsWith(
            TestServer::MANAGER_DN . ' was not given the policy: constraintViolation (19)',
            $process->getErrorOutput(),
        );
        self::assertStringEndsWith(
            "Entries changed before it: 1. The rest were not changed.\n",
            $process->getErrorOutput(),
        );
        self::assertSame(
            3,
            $process->getExitCode(),
        );
        self::assertNull($this->policyOf(self::BOB));
    }

    public function test_it_should_enforce_the_default_for_users_without_a_policy(): void
    {
        $wasAccepted = $this->server->acceptsPassword(
            self::AMY,
            self::TOO_SHORT,
        );

        $process = $this->execute([
            'password-policy:default',
            'staff',
            '--yes',
        ]);

        self::assertTrue($wasAccepted);
        self::assertSame(
            'Made ' . self::STAFF . " the default instead of cn=default,cn=password policies,cn=shared\n",
            $process->getOutput(),
        );
        self::assertFalse($this->server->acceptsPassword(
            self::AMY,
            self::TOO_SHORT,
        ));
    }

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('refusedDefaultProvider')]
    public function test_it_should_not_change_the_default_when_it_is_refused(
        array $environment,
        string $policy,
        string $reason,
    ): void {
        $process = $this->execute(
            [
                'password-policy:default',
                $policy,
                '--yes',
            ],
            $environment,
        );

        self::assertStringContainsString(
            $reason,
            $process->getErrorOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            'cn=default,cn=password policies,cn=shared',
            $this->server
                ->find('cn=password,cn=shared')
                ?->get('freeDSxPasswordDefaultPolicy')
                ?->firstValue(),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function refusedDefaultProvider(): iterable
    {
        yield 'a missing policy' => [
            [],
            'unknown',
            'cn=unknown,cn=password policies,cn=shared does not exist',
        ];
        yield 'an entry that is not a policy' => [
            [],
            self::DEVELOPERS,
            self::DEVELOPERS . ' is not a password policy.',
        ];
        yield 'a policy that is not shared' => [
            [],
            'cn=contractors,dc=example,dc=com',
            'was not made the default: constraintViolation (19)',
        ];
        yield 'an administrator' => [
            self::ADMINISTRATOR,
            'staff',
            'Only the manager of the server can see or change its shared password policies.',
        ];
    }

    private function policyOf(string $dn): ?string
    {
        return $this->server
            ->find(
                $dn,
                ['freeDSxPasswordPolicy'],
            )
            ?->get('freeDSxPasswordPolicy')
            ?->firstValue();
    }
}
