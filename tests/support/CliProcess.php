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

namespace Tests\Support\FreeDSx\LdapCli;

use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;

use const PHP_BINARY;

/**
 * Runs the binary without the connection settings of the user running the tests.
 */
final class CliProcess
{
    private const BINARY = __DIR__ . '/../../bin/freedsx-ldap';

    private const NO_CONFIG = __DIR__ . '/missing';

    private const TIMEOUT = 20;

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    public static function run(
        array $arguments,
        array $environment = [],
        string $input = '',
    ): Process {
        $process = self::create(
            $arguments,
            $environment,
        );
        $process->setInput($input);
        $process->run();

        return $process;
    }

    /**
     * @param list<string> $arguments
     */
    public static function runOnTerminal(
        array $arguments,
        string $typed,
    ): Process {
        if (!Process::isPtySupported()) {
            Assert::markTestSkipped('No terminal can be opened.');
        }

        $process = self::create($arguments);
        $process->setPty(true);
        $process->setInput($typed);
        $process->run();

        return $process;
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private static function create(
        array $arguments,
        array $environment = [],
    ): Process {
        return new Process(
            [
                PHP_BINARY,
                self::BINARY,
                ...$arguments,
            ],
            env: $environment + [
                EnvironmentSource::URI => false,
                EnvironmentSource::PROFILE => false,
                EnvironmentSource::BIND_DN => false,
                EnvironmentSource::PASSWORD => false,
                'XDG_CONFIG_HOME' => self::NO_CONFIG,
                'APPDATA' => self::NO_CONFIG,
            ],
            timeout: self::TIMEOUT,
        );
    }
}
