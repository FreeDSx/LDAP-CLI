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

final class PasswordPolicyBranchTest extends TestCase
{
    use ServerTestTrait;

    private const STAFF = 'ou=staff,dc=example,dc=com';

    private const INTERNS = 'ou=interns,ou=staff,dc=example,dc=com';

    private const DEVELOPERS = 'cn=developers,dc=example,dc=com';

    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private const BOB = 'uid=bob,ou=interns,ou=staff,dc=example,dc=com';

    private const CAT = 'uid=cat,dc=example,dc=com';

    private const POLICY = 'cn=strict,ou=staff,dc=example,dc=com';

    private const TOO_SHORT = 'thirteen-char';

    private const ADMINISTRATOR = [
        EnvironmentSource::BIND_DN => TestServer::ADMINISTRATOR_DN,
        EnvironmentSource::PASSWORD => 'admin-secret',
    ];

    private const HELP_DESK = [
        EnvironmentSource::BIND_DN => TestServer::HELP_DESK_DN,
        EnvironmentSource::PASSWORD => 'help-secret',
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

                dn: uid=help,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Help Desk
                sn: Desk
                userPassword: help-secret

                dn: ou=staff,dc=example,dc=com
                objectClass: organizationalUnit

                dn: ou=interns,ou=staff,dc=example,dc=com
                objectClass: organizationalUnit

                dn: uid=amy,ou=staff,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Amy
                sn: Lee

                dn: uid=bob,ou=interns,ou=staff,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Bob
                sn: Ray

                dn: uid=cat,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Cat
                sn: Fox

                dn: cn=developers,dc=example,dc=com
                objectClass: groupOfNames
                cn: developers
                member: uid=amy,ou=staff,dc=example,dc=com
                LDIF,
        );
    }

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('identityProvider')]
    public function test_it_should_enforce_the_policy_of_a_branch_for_the_users_under_it(array $environment): void
    {
        $created = $this->createPolicy(
            self::STAFF,
            $environment,
        );

        self::assertSame(
            'Created ' . self::POLICY . "\n",
            $created->getOutput(),
        );
        self::assertFalse($this->server->acceptsPassword(
            self::AMY,
            self::TOO_SHORT,
        ));
        self::assertFalse($this->server->acceptsPassword(
            self::BOB,
            self::TOO_SHORT,
        ));
        self::assertTrue($this->server->acceptsPassword(
            self::CAT,
            self::TOO_SHORT,
        ));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function identityProvider(): iterable
    {
        yield 'by the manager' => [[]];
        yield 'by an administrator' => [self::ADMINISTRATOR];
    }

    public function test_it_should_let_a_branch_below_have_its_own_policy(): void
    {
        $this->createPolicy(self::STAFF);
        $this->execute([
            'password-policy:create',
            'short',
            '--branch',
            self::INTERNS,
            '--min-length=8',
            '--yes',
        ]);

        self::assertFalse($this->server->acceptsPassword(
            self::AMY,
            self::TOO_SHORT,
        ));
        self::assertTrue($this->server->acceptsPassword(
            self::BOB,
            self::TOO_SHORT,
        ));
    }

    public function test_it_should_show_and_edit_the_policy_of_a_branch(): void
    {
        $this->createPolicy(self::STAFF);

        $edited = $this->execute([
            'password-policy:edit',
            self::POLICY,
            '--min-length=10',
        ]);
        $shown = $this->execute([
            'password-policy:show',
            self::POLICY,
        ]);

        self::assertSame(
            'Changed ' . self::POLICY . "\n  Minimum length  14 -> 10\n",
            $edited->getOutput(),
        );
        self::assertStringStartsWith(
            self::POLICY . "\n  Minimum length                10\n",
            $shown->getOutput(),
        );
        self::assertTrue($this->server->acceptsPassword(
            self::AMY,
            self::TOO_SHORT,
        ));
    }

    public function test_it_should_list_the_policies_of_branches_after_the_shared_ones(): void
    {
        $this->createPolicy(self::STAFF);

        $process = $this->execute(['password-policy:list']);

        self::assertSame(
            "default (the server default)\n" . self::POLICY . "\n",
            $process->getOutput(),
        );
    }

    public function test_it_should_list_the_policies_of_branches_for_an_administrator(): void
    {
        $this->createPolicy(self::STAFF);

        $process = $this->execute(
            ['password-policy:list'],
            self::ADMINISTRATOR,
        );

        self::assertSame(
            self::POLICY . "\n",
            $process->getOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
    }

    public function test_it_should_refuse_a_second_policy_for_a_branch(): void
    {
        $this->createPolicy(self::STAFF);

        $process = $this->execute([
            'password-policy:create',
            'other',
            '--branch',
            self::STAFF,
            '--yes',
        ]);

        self::assertStringEndsWith(
            self::STAFF . ' already has the password policy ' . self::POLICY . ". Use password-policy:edit to change it.\n",
            $process->getErrorOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertNull($this->server->find('cn=other,' . self::STAFF));
    }

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('refusedProvider')]
    public function test_it_should_change_nothing_when_the_branch_cannot_be_used(
        array $environment,
        string $branch,
        string $message,
    ): void {
        $process = $this->createPolicy(
            $branch,
            $environment,
        );

        self::assertStringContainsString(
            $message,
            $process->getErrorOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertNull($this->server->find("cn=strict,$branch"));
        self::assertNull($this->roleOf($branch));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'a branch that does not exist' => [
            [],
            'ou=nobody,dc=example,dc=com',
            'ou=nobody,dc=example,dc=com does not exist, or you cannot read it.',
        ];
        yield 'a group' => [
            [],
            self::DEVELOPERS,
            self::DEVELOPERS . ' is a group, and its members would not get the policy.',
        ];
        yield 'someone without the rights to' => [
            self::HELP_DESK,
            self::STAFF,
            self::STAFF . ' was not given an administrativeRole: insufficientAccessRights (50)',
        ];
    }

    public function test_it_should_not_take_a_policy_for_a_branch(): void
    {
        $this->createPolicy(self::STAFF);

        $process = $this->createPolicy(self::POLICY);

        self::assertStringContainsString(
            self::POLICY . ' is not a branch, as no users can be under it.',
            $process->getErrorOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertNull($this->roleOf(self::POLICY));
    }

    public function test_it_should_not_change_the_settings_of_the_server(): void
    {
        $process = $this->createPolicy(TestServer::MANAGER_DN);

        self::assertStringStartsWith(
            TestServer::MANAGER_DN . ' holds settings of the server',
            $process->getErrorOutput(),
        );
        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertNull($this->roleOf(TestServer::MANAGER_DN));
    }

    public function test_it_should_say_that_the_branch_was_changed_when_the_policy_is_then_refused(): void
    {
        $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            input: 'dn: ' . self::POLICY . "\nobjectClass: device\ncn: strict\n",
        );

        $process = $this->createPolicy(self::STAFF);

        self::assertStringContainsString(
            self::POLICY . ' was not created: entryAlreadyExists (68)',
            $process->getErrorOutput(),
        );
        self::assertStringEndsWith(
            self::STAFF . " was given an administrativeRole before that.\n",
            $process->getErrorOutput(),
        );
        self::assertSame(
            3,
            $process->getExitCode(),
        );
        self::assertSame(
            ['2.5.23.4'],
            $this->roleOf(self::STAFF),
        );
    }

    public function test_it_should_ask_before_creating_the_policy_of_a_branch(): void
    {
        $process = CliProcess::runOnTerminal(
            [
                'password-policy:create',
                'strict',
                '--branch',
                self::STAFF,
                '--uri',
                $this->server->uri,
                '--bind-dn',
                TestServer::MANAGER_DN,
            ],
            "n\n",
        );

        self::assertStringContainsString(
            'The policy applies at once to the users under ' . self::STAFF,
            $process->getErrorOutput(),
        );
        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertNull($this->roleOf(self::STAFF));
    }

    /**
     * @param array<string, string> $environment
     */
    private function createPolicy(
        string $branch,
        array $environment = [],
    ): Process {
        return $this->execute(
            [
                'password-policy:create',
                'strict',
                '--branch',
                $branch,
                '--min-length=14',
                '--yes',
            ],
            $environment,
        );
    }

    /**
     * @return array<string>|null
     */
    private function roleOf(string $branch): ?array
    {
        return $this->server
            ->find(
                $branch,
                ['administrativeRole'],
            )
            ?->get('administrativeRole')
            ?->getValues();
    }
}
