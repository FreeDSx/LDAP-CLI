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
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;
use Tests\Support\FreeDSx\LdapCli\TestServer;

use function preg_match;

use const PHP_OS_FAMILY;

final class UserPasswordTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private const CHANGED = 'Changed the password of ' . self::AMY . "\n";

    private const MUST_CHANGE = "The user has to change it at the next login.\n";

    private TemporaryDirectory $directory;

    private TestServer $server;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->directory = TemporaryDirectory::create();
        $this->server = TestServer::start(TestServer::UNIX);
        $this->server->changeDefaultPolicy(
            Change::replace(
                'pwdMinLength',
                '8',
            ),
            Change::replace(
                'pwdMustChange',
                'TRUE',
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

                dn: ou=staff,dc=example,dc=com
                objectClass: organizationalUnit

                dn: uid=amy,ou=staff,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Lee, Amy (Staff)
                sn: Lee
                mail: amy@example.com

                dn: uid=bob,ou=staff,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Bob Lee
                sn: Lee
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

    #[DataProvider('userProvider')]
    public function test_it_should_set_the_password_of_the_user_that_is_meant(string $user): void
    {
        $process = $this->setPassword(
            $user,
            'amy-secret',
        );

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            self::CHANGED . self::MUST_CHANGE,
            $process->getOutput(),
        );
        $this->assertCanLogIn('amy-secret');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function userProvider(): iterable
    {
        yield 'by username' => ['amy'];
        yield 'by email address' => ['mail=amy@example.com'];
        yield 'by a full name that needs escaping' => ['cn=Lee, Amy (Staff)'];
        yield 'by DN' => [self::AMY];
    }

    public function test_it_should_print_the_password_the_server_chose(): void
    {
        $process = $this->execute([
            'user:password',
            'amy',
            '--base-dn=dc=example,dc=com',
            '--generate',
            '-q',
        ]);

        self::assertSame(
            1,
            preg_match(
                '/\ANew password: (\S+)\n\z/',
                $process->getOutput(),
                $matches,
            ),
        );
        $this->assertCanLogIn($matches[1]);
    }

    public function test_it_should_say_when_the_user_is_disabled(): void
    {
        $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            input: <<<'LDIF'
                dn: uid=carl,ou=staff,dc=example,dc=com
                objectClass: inetOrgPerson
                cn: Carl
                sn: Ray
                pwdAccountLockedTime: 000001010000Z
                LDIF,
        );

        self::assertStringContainsString(
            'The account is disabled, and the user still cannot log in.',
            $this
                ->setPassword(
                    'carl',
                    'carl-secret',
                )
                ->getOutput(),
        );
    }

    public function test_it_should_say_that_there_are_more_users_than_it_lists(): void
    {
        $ldif = '';
        for ($number = 1; $number <= 7; $number++) {
            $ldif .= "dn: uid=user$number,ou=staff,dc=example,dc=com\n"
                . "objectClass: inetOrgPerson\ncn: User\nsn: Many\n\n";
        }
        $this->execute(
            [
                'entry:create',
                '--ldif=-',
            ],
            input: $ldif,
        );

        self::assertSame(
            "More than one entry has sn=Many:\n"
            . "  uid=user1,ou=staff,dc=example,dc=com\n"
            . "  uid=user2,ou=staff,dc=example,dc=com\n"
            . "  uid=user3,ou=staff,dc=example,dc=com\n"
            . "  uid=user4,ou=staff,dc=example,dc=com\n"
            . "  uid=user5,ou=staff,dc=example,dc=com\n"
            . "  and more\n"
            . "Give the full DN of the one you want.\n",
            $this
                ->setPassword(
                    'sn=Many',
                    'many-secret',
                )
                ->getErrorOutput(),
        );
    }

    #[DataProvider('refusedProvider')]
    public function test_it_should_change_nothing_when_it_cannot_set_the_password(
        string $user,
        string $password,
        string $message,
    ): void {
        $process = $this->setPassword(
            $user,
            $password,
        );

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            $message,
            $process->getErrorOutput(),
        );
        self::assertNull($this->server->find(self::AMY)?->get('userPassword'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'two users' => [
            'sn=Lee',
            'amy-secret',
            "More than one entry has sn=Lee:\n"
            . '  ' . self::AMY . "\n"
            . "  uid=bob,ou=staff,dc=example,dc=com\n"
            . "Give the full DN of the one you want.\n",
        ];
        yield 'no user' => [
            'nobody',
            'amy-secret',
            "No entry below dc=example,dc=com has uid=nobody, or you cannot read it.\n",
        ];
        yield 'a password the policy refuses' => [
            'amy',
            'short',
            'The password of ' . self::AMY . " was not changed: constraintViolation (19): The password is too short.\n",
        ];
        yield 'a DN that does not exist' => [
            'uid=nobody,dc=example,dc=com',
            'amy-secret',
            'The password of uid=nobody,dc=example,dc=com was not changed: '
            . "noSuchObject (32): The target entry does not exist.\n",
        ];
    }

    public function test_it_should_ask_for_the_new_password_on_a_terminal(): void
    {
        if (!Process::isPtySupported()) {
            self::markTestSkipped('No terminal can be opened.');
        }

        $process = CliProcess::runOnTerminal(
            [
                'user:password',
                'amy',
                '--base-dn=dc=example,dc=com',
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
            'New password for ' . self::AMY . ':',
            $process->getErrorOutput(),
        );
        $this->assertCanLogIn('amy-secret');
    }

    private function assertCanLogIn(string $password): void
    {
        self::assertStringContainsString(
            'The password must be changed',
            $this->execute(
                [
                    'entry:create',
                    'ou=sales,dc=example,dc=com',
                    'objectClass=organizationalUnit',
                ],
                [
                    EnvironmentSource::BIND_DN => 'amy',
                    EnvironmentSource::PASSWORD => $password,
                ],
            )->getErrorOutput(),
        );
    }

    private function setPassword(
        string $user,
        string $password,
    ): Process {
        return $this->execute([
            'user:password',
            $user,
            '--base-dn=dc=example,dc=com',
            '--new-password-file',
            $this->directory->write(
                'new-password',
                $password,
            ),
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
            ],
            $input,
        );
    }
}
