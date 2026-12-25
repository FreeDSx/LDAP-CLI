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
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;
use Tests\Support\FreeDSx\LdapCli\TestServer;

use const PHP_OS_FAMILY;

final class ProfileTest extends TestCase
{
    private const URI = 'ldaps://ldap.example.com';

    private const UNREACHABLE = 'ldaps://127.0.0.1:1';

    private const ENTRY = [
        'entry:create',
        TestServer::BASE_DN,
        'objectClass=domain',
    ];

    private TemporaryDirectory $directory;

    private TestServer $server;

    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }
        $this->directory->remove();
    }

    public function test_it_should_save_list_and_remove_a_profile(): void
    {
        $saved = $this->execute([
            'profile:set',
            'staging',
            '--uri=' . self::URI,
        ]);
        $listed = $this->execute(['profile:list']);
        $removed = $this->execute([
            'profile:remove',
            'staging',
        ]);
        $empty = $this->execute(['profile:list']);

        self::assertStringContainsString(
            'Saved staging',
            $saved->getOutput(),
        );
        self::assertStringContainsString(
            'uri: ' . self::URI,
            $listed->getOutput(),
        );
        self::assertStringContainsString(
            'Removed staging',
            $removed->getOutput(),
        );
        self::assertSame(
            '',
            $empty->getOutput(),
        );
        self::assertStringContainsString(
            'There are no saved profiles.',
            $empty->getErrorOutput(),
        );
    }

    public function test_it_should_not_save_what_is_only_in_the_environment(): void
    {
        $process = $this->execute(
            [
                'profile:set',
                'default',
            ],
            [EnvironmentSource::URI => self::URI],
        );

        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'A profile needs a server.',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_exit_one_when_the_profile_cannot_be_saved(): void
    {
        $this->directory->write(
            'freedsx-ldap',
            'a file in place of the directory',
        );

        $process = $this->execute([
            'profile:set',
            'default',
            '--uri=' . self::URI,
        ]);

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'cannot be written.',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_create_an_entry_with_only_the_default_profile(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }

        $this->server = TestServer::start(TestServer::LDAPS);
        $this->execute([
            'profile:set',
            'default',
            '--uri',
            $this->server->uri,
            '--ca-file',
            TestServer::CERTIFICATE,
            '--bind-dn',
            TestServer::MANAGER_DN,
            '--password-file',
            $this->directory->write(
                'password',
                TestServer::MANAGER_PASSWORD,
            ),
        ]);

        $process = $this->execute(self::ENTRY);

        self::assertSame(
            '',
            $process->getErrorOutput(),
        );
        self::assertSame(
            0,
            $process->getExitCode(),
        );
        self::assertNotNull($this->server->find(TestServer::BASE_DN));
    }

    /**
     * @param list<string> $options
     * @param array<string, string> $environment
     */
    #[DataProvider('namedProfileProvider')]
    public function test_it_should_use_the_named_profile_over_the_default(
        array $options,
        array $environment,
    ): void {
        $this->execute([
            'profile:set',
            'default',
            '--uri=' . self::URI,
        ]);
        $this->execute([
            'profile:set',
            'staging',
            '--uri=' . self::UNREACHABLE,
        ]);

        $process = $this->execute(
            [
                ...self::ENTRY,
                ...$options,
                '-v',
            ],
            $environment,
        );

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'Using ' . self::UNREACHABLE . ' from the profile "staging"',
            $process->getErrorOutput(),
        );
        self::assertStringContainsString(
            'Connecting to ' . self::UNREACHABLE . ' failed',
            $process->getErrorOutput(),
        );
    }

    /**
     * @return iterable<string, array{list<string>, array<string, string>}>
     */
    public static function namedProfileProvider(): iterable
    {
        yield 'typed' => [
            ['--profile=staging'],
            [],
        ];
        yield 'from the environment' => [
            [],
            [EnvironmentSource::PROFILE => 'staging'],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('missingProfileProvider')]
    public function test_it_should_exit_two_for_a_profile_that_does_not_exist(array $arguments): void
    {
        $process = $this->execute($arguments);

        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'There is no profile named "staging".',
            $process->getErrorOutput(),
        );
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function missingProfileProvider(): iterable
    {
        yield 'to remove' => [
            [
                'profile:remove',
                'staging',
            ],
        ];
        yield 'to use' => [
            [
                ...self::ENTRY,
                '--profile=staging',
            ],
        ];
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
                'XDG_CONFIG_HOME' => $this->directory->path,
                'APPDATA' => $this->directory->path,
            ],
        );
    }
}
