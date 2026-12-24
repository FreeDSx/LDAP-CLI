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

final class ProfileTest extends TestCase
{
    private const URI = 'ldaps://ldap.example.com';

    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function test_it_should_save_list_and_remove_a_profile(): void
    {
        $saved = $this->profile([
            'set',
            'staging',
            '--uri=' . self::URI,
        ]);
        $listed = $this->profile(['list']);
        $removed = $this->profile([
            'remove',
            'staging',
        ]);
        $empty = $this->profile(['list']);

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
        $process = $this->profile(
            [
                'set',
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

    public function test_it_should_exit_two_for_a_profile_that_does_not_exist(): void
    {
        $process = $this->profile([
            'remove',
            'staging',
        ]);

        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'There is no profile named "staging".',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_exit_one_when_the_profile_cannot_be_saved(): void
    {
        $this->directory->write(
            'freedsx-ldap',
            'a file in place of the directory',
        );

        $process = $this->profile([
            'set',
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

    /**
     * @param non-empty-list<string> $arguments
     * @param array<string, string> $environment
     */
    private function profile(
        array $arguments,
        array $environment = [],
    ): Process {
        $arguments[0] = "profile:$arguments[0]";

        return CliProcess::run(
            $arguments,
            $environment + [
                'XDG_CONFIG_HOME' => $this->directory->path,
                'APPDATA' => $this->directory->path,
            ],
        );
    }
}
