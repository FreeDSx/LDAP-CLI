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

namespace Tests\Unit\FreeDSx\LdapCli;

use FreeDSx\LdapCli\CliApplication;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Tester\ApplicationTester;

final class CliApplicationTest extends TestCase
{
    private ApplicationTester $tester;

    protected function setUp(): void
    {
        $subject = new CliApplication();
        $subject->setAutoExit(false);
        $subject->setCommandLoader(new FactoryCommandLoader([
            'entry:fail' => static fn(): Command => (new Command('entry:fail'))->setCode(
                static fn(): int => throw new RuntimeException(
                    'It failed.',
                    68,
                ),
            ),
        ]));

        $this->tester = new ApplicationTester($subject);
    }

    public function test_it_should_exit_zero_when_a_command_succeeds(): void
    {
        self::assertSame(
            Command::SUCCESS,
            $this->tester->run(['command' => 'list']),
        );
    }

    /**
     * @param array<string, string|true> $input
     */
    #[DataProvider('usageErrorProvider')]
    public function test_it_should_exit_two_on_a_usage_error(array $input): void
    {
        $this->tester->setInputs(['yes']);

        self::assertSame(
            Command::INVALID,
            $this->tester->run($input),
        );
    }

    /**
     * @return iterable<string, array{array<string, string|true>}>
     */
    public static function usageErrorProvider(): iterable
    {
        yield 'an unknown command' => [['command' => 'unknown']];
        yield 'a command close to a known one' => [['command' => 'listt']];
        yield 'a namespace alone' => [['command' => 'entry']];
        yield 'an unknown option' => [
            [
                'command' => 'list',
                '--unknown' => true,
            ],
        ];
    }

    public function test_it_should_exit_one_whatever_the_code_of_the_exception(): void
    {
        self::assertSame(
            Command::FAILURE,
            $this->tester->run(['command' => 'entry:fail']),
        );
    }

    public function test_it_should_report_an_exception_on_the_error_output(): void
    {
        $this->tester->run(
            ['command' => 'entry:fail'],
            ['capture_stderr_separately' => true],
        );

        self::assertStringContainsString(
            'It failed.',
            $this->tester->getErrorOutput(),
        );
        self::assertSame(
            '',
            $this->tester->getDisplay(),
        );
    }
}
