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

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\LdapCli\CliApplication;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\CliExceptionInterface;
use FreeDSx\LdapCli\Exception\ConnectFailedException;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\PasswordChangeFailedException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;
use FreeDSx\LdapCli\Output\FailureReporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Tester\ApplicationTester;
use Throwable;

final class CliApplicationTest extends TestCase
{
    private Throwable $failure;

    private ApplicationTester $tester;

    protected function setUp(): void
    {
        $this->failure = new RuntimeException(
            'It failed.',
            68,
        );
        $subject = new CliApplication(new FailureReporter());
        $subject->setAutoExit(false);
        $subject->setCommandLoader(new FactoryCommandLoader([
            'entry:fail' => fn(): Command => (new Command('entry:fail'))->setCode(
                fn(): int => throw $this->failure,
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

    #[DataProvider('expectedFailureProvider')]
    public function test_it_should_tell_apart_failures_that_may_have_made_a_change(
        CliExceptionInterface $failure,
        int $exitCode,
    ): void {
        $this->failure = $failure;

        self::assertSame(
            $exitCode,
            $this->tester->run(['command' => 'entry:fail']),
        );
    }

    /**
     * @return iterable<string, array{CliExceptionInterface, int}>
     */
    public static function expectedFailureProvider(): iterable
    {
        $entry = new NewEntry(new Entry('cn=amy,dc=example,dc=com'));

        yield 'invalid input' => [
            new InvalidInputException(),
            Command::INVALID,
        ];
        yield 'no connection' => [
            new ConnectFailedException(
                ServerUri::parse('ldap://ldap.example.com'),
                new ConnectionException(),
            ),
            Command::FAILURE,
        ];
        yield 'the first entry refused' => [
            new AddFailedException(
                $entry,
                0,
                new OperationException(),
            ),
            Command::FAILURE,
        ];
        yield 'a later entry refused' => [
            new AddFailedException(
                $entry,
                1,
                new OperationException(),
            ),
            CliApplication::INCOMPLETE,
        ];
        yield 'the first change refused' => [
            new EntryChangeFailedException(
                'cn=amy,dc=example,dc=com',
                'changed',
                new OperationException(),
            ),
            Command::FAILURE,
        ];
        yield 'a later change refused' => [
            new EntryChangeFailedException(
                'cn=amy,dc=example,dc=com',
                'changed',
                new OperationException(),
                1,
            ),
            CliApplication::INCOMPLETE,
        ];
        yield 'a password refused' => [
            new PasswordChangeFailedException(
                'cn=amy,dc=example,dc=com',
                new OperationException(),
            ),
            Command::FAILURE,
        ];
        yield 'no answer for a password' => [
            new PasswordChangeFailedException(
                'cn=amy,dc=example,dc=com',
                new ConnectionException(),
            ),
            CliApplication::INCOMPLETE,
        ];
        yield 'a change that leaves something to do' => [
            new UnfinishedChangeException(),
            CliApplication::INCOMPLETE,
        ];
        yield 'no answer for the first entry' => [
            new AddFailedException(
                $entry,
                0,
                new ConnectionException(),
            ),
            CliApplication::INCOMPLETE,
        ];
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
