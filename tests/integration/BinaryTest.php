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
use Tests\Support\FreeDSx\LdapCli\CliProcess;

final class BinaryTest extends TestCase
{
    public function test_it_should_run_the_application(): void
    {
        $process = CliProcess::run(['--version']);

        self::assertSame(
            0,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'FreeDSx LDAP CLI',
            $process->getOutput(),
        );
    }

    public function test_it_should_exit_with_the_code_of_a_usage_error(): void
    {
        $process = CliProcess::run(['unknown']);

        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertSame(
            '',
            $process->getOutput(),
        );
        self::assertStringContainsString(
            'Command "unknown" is not defined.',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_exit_one_when_the_server_cannot_be_reached(): void
    {
        $process = CliProcess::run(
            [
                'entry:create',
                'dc=example,dc=com',
                'objectClass=domain',
                '--uri=ldap://127.0.0.1:1',
            ],
            [
                EnvironmentSource::URI => 'ldaps://ldap.example.com',
                EnvironmentSource::PASSWORD => 'secret',
            ],
        );

        self::assertSame(
            1,
            $process->getExitCode(),
        );
        self::assertSame(
            '',
            $process->getOutput(),
        );
        self::assertStringContainsString(
            'Ignoring the credentials in the environment.',
            $process->getErrorOutput(),
        );
        self::assertStringContainsString(
            'Connecting to ldap://127.0.0.1:1 failed',
            $process->getErrorOutput(),
        );
    }

    public function test_it_should_not_print_a_password_from_ldif_that_cannot_be_read(): void
    {
        $process = CliProcess::run(
            [
                'entry:create',
                '--ldif=-',
                '-vvv',
            ],
            input: "dn: cn=amy,dc=example,dc=com\nuserPassword:: amy-secret!!\n",
        );

        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'LDIF line 2',
            $process->getErrorOutput(),
        );
        self::assertStringNotContainsString(
            'amy-secret',
            $process->getOutput() . $process->getErrorOutput(),
        );
    }

    public function test_it_should_not_wait_for_a_password_without_a_terminal(): void
    {
        $process = CliProcess::run(
            [
                'entry:create',
                'dc=example,dc=com',
                'objectClass=domain',
                '--bind-dn=cn=manager,cn=config',
            ],
            [EnvironmentSource::URI => 'ldaps://127.0.0.1:1'],
            "piped\n",
        );

        self::assertSame(
            2,
            $process->getExitCode(),
        );
        self::assertStringContainsString(
            'No password was given.',
            $process->getErrorOutput(),
        );
    }
}
