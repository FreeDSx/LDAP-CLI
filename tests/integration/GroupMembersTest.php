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
use Tests\Support\FreeDSx\LdapCli\TestServer;

use const PHP_OS_FAMILY;

final class GroupMembersTest extends TestCase
{
    private const DEVELOPERS = 'cn=developers,dc=example,dc=com';

    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = 'uid=bob,dc=example,dc=com';

    private const CONTRACTORS = 'cn=contractors,dc=example,dc=com';

    private const MORE_THAN_ONE_ANSWER = 1501;

    private TestServer $server;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->server = TestServer::start(TestServer::UNIX);
        $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            <<<'LDIF'
                dn: dc=example,dc=com
                objectClass: domain

                dn: uid=amy,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Amy
                sn: Lee
                mail: amy@example.com

                dn: uid=bob,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: developers
                sn: Lee

                dn: cn=contractors,dc=example,dc=com
                objectClass: groupOfNames

                dn: cn=developers,dc=example,dc=com
                objectClass: groupOfNames
                member: uid=amy,dc=example,dc=com
                LDIF,
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }
    }

    public function test_it_should_add_members_who_are_not_in_the_group_yet(): void
    {
        $process = $this->change(
            'add',
            [
                'mail=amy@example.com',
                'bob',
                'cn=contractors',
            ],
        );

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            self::AMY . ' is already a member of ' . self::DEVELOPERS . ".\n"
            . 'Added ' . self::BOB . ' to ' . self::DEVELOPERS . "\n"
            . 'Added ' . self::CONTRACTORS . ' to ' . self::DEVELOPERS . "\n",
            $process->getOutput(),
        );
        self::assertSame(
            0,
            $process->getExitCode(),
        );
        self::assertSame(
            [
                self::AMY,
                self::BOB,
                self::CONTRACTORS,
            ],
            $this->members(),
        );
    }

    public function test_it_should_read_the_members_from_standard_input(): void
    {
        $process = $this->change(
            'add',
            ['--members-file=-'],
            "bob\n" . self::CONTRACTORS . "\n",
        );

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            [
                self::AMY,
                self::BOB,
                self::CONTRACTORS,
            ],
            $this->members(),
        );
    }

    public function test_it_should_remove_the_last_member(): void
    {
        $process = $this->change(
            'remove',
            [
                'bob',
                'UserID=Amy, domainComponent=example, dc=com',
            ],
        );

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            self::BOB . ' is not a member of ' . self::DEVELOPERS . ".\n"
            . 'Removed ' . self::AMY . ' from ' . self::DEVELOPERS . "\n",
            $process->getOutput(),
        );
        self::assertSame(
            [],
            $this->members(),
        );
    }

    public function test_it_should_add_to_a_group_without_members(): void
    {
        $process = $this->execute([
            'group:members:add',
            self::CONTRACTORS,
            self::AMY,
        ]);

        self::assertSame(
            'Added ' . self::AMY . ' to ' . self::CONTRACTORS . "\n",
            $process->getOutput(),
        );
    }

    public function test_it_should_know_every_member_of_a_group_too_large_for_one_answer(): void
    {
        $entries = '';
        $members = '';
        for ($i = 1; $i <= self::MORE_THAN_ONE_ANSWER; $i++) {
            $entries .= "dn: cn=$i,dc=example,dc=com\nobjectClass: device\n\n";
            $members .= "member: cn=$i,dc=example,dc=com\n";
        }
        $process = $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            "{$entries}dn: cn=everyone,dc=example,dc=com\nobjectClass: groupOfNames\n$members",
        );
        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        $last = 'cn=' . self::MORE_THAN_ONE_ANSWER . ',dc=example,dc=com';

        $process = $this->execute([
            'group:members:remove',
            'cn=everyone,dc=example,dc=com',
            $last,
        ]);

        self::assertSame(
            "Removed $last from cn=everyone,dc=example,dc=com\n",
            $process->getOutput(),
        );
    }

    /**
     * @param list<string> $members
     */
    #[DataProvider('refusedProvider')]
    public function test_it_should_change_nothing_when_a_single_member_cannot_be_added(
        array $members,
        string $error,
    ): void {
        $process = $this->change(
            'add',
            [
                'bob',
                ...$members,
            ],
        );

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            $error,
            $process->getErrorOutput(),
        );
        self::assertSame(
            [self::AMY],
            $this->members(),
        );
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'members who do not exist or are ambiguous' => [
            [
                'cat',
                'sn=Lee',
                'uid=dan,dc=example,dc=com',
            ],
            "No entry below dc=example,dc=com has uid=cat, or you cannot read it.\n"
            . "More than one entry has sn=Lee:\n"
            . '  ' . self::AMY . "\n"
            . '  ' . self::BOB . "\n"
            . "Give the full DN of the one you want.\n"
            . "uid=dan,dc=example,dc=com does not exist, or you cannot read it.\n"
            . "Nothing was changed.\n",
        ];
        yield 'the group itself' => [
            [self::DEVELOPERS],
            self::DEVELOPERS . " cannot be a member of itself. Nothing was changed.\n",
        ];
    }

    public function test_it_should_not_add_a_group_to_itself_by_another_spelling_of_its_dn(): void
    {
        $process = $this->execute([
            'group:members:add',
            'commonName=developers,dc=example,dc=com',
            self::DEVELOPERS,
        ]);

        self::assertSame(
            self::DEVELOPERS . " cannot be a member of itself. Nothing was changed.\n",
            $process->getErrorOutput(),
        );
        self::assertSame(
            [self::AMY],
            $this->members(),
        );
    }

    public function test_it_should_refuse_the_full_dn_of_something_other_than_a_group(): void
    {
        $process = $this->execute([
            'group:members:remove',
            self::BOB,
            self::AMY,
        ]);

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            self::BOB . " is not a groupOfNames.\n",
            $process->getErrorOutput(),
        );
    }

    /**
     * @param list<string> $arguments
     */
    private function change(
        string $action,
        array $arguments,
        string $input = '',
    ): Process {
        return $this->execute(
            [
                "group:members:$action",
                'developers',
                ...$arguments,
                '--base-dn=dc=example,dc=com',
            ],
            $input,
        );
    }

    /**
     * @return array<string>
     */
    private function members(): array
    {
        return $this->server
            ->find(self::DEVELOPERS)
            ?->get('member')
            ?->getValues() ?? [];
    }

    /**
     * @param list<string> $arguments
     */
    private function execute(
        array $arguments,
        string $input = '',
    ): Process {
        return CliProcess::run(
            $arguments,
            [
                EnvironmentSource::URI => $this->server->uri,
                EnvironmentSource::BIND_DN => TestServer::MANAGER_DN,
                EnvironmentSource::PASSWORD => TestServer::MANAGER_PASSWORD,
            ],
            $input,
        );
    }
}
