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

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use const PHP_BINARY;

final class BinaryTest extends TestCase
{
    private const BINARY = __DIR__ . '/../../bin/freedsx-ldap';

    public function test_it_should_run_the_application(): void
    {
        $process = $this->runBinary('--version');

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
        $process = $this->runBinary('unknown');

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

    private function runBinary(string ...$arguments): Process
    {
        $process = new Process([
            PHP_BINARY,
            self::BINARY,
            ...$arguments,
        ]);
        $process->run();

        return $process;
    }
}
