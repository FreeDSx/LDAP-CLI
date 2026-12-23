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

namespace Tests\Unit\FreeDSx\LdapCli\Output;

use FreeDSx\Ldap\Exception\BindException;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Exception\CliExceptionInterface;
use FreeDSx\LdapCli\Exception\ConnectFailedException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Output\FailureReporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

use function explode;

use const PHP_EOL;

final class FailureReporterTest extends TestCase
{
    private BufferedOutput $output;

    private FailureReporter $subject;

    protected function setUp(): void
    {
        $this->output = new BufferedOutput(OutputInterface::VERBOSITY_QUIET);
        $this->subject = new FailureReporter();
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('failureProvider')]
    public function test_it_should_report_a_failure_even_when_quiet(
        CliExceptionInterface $failure,
        array $expected,
    ): void {
        $this->subject->report(
            $failure,
            $this->output,
        );

        self::assertSame(
            [
                ...$expected,
                '',
            ],
            explode(
                PHP_EOL,
                $this->output->fetch(),
            ),
        );
    }

    /**
     * @return iterable<string, array{CliExceptionInterface, list<string>}>
     */
    public static function failureProvider(): iterable
    {
        $ldaps = ServerUri::parse('ldaps://ldap.example.com');

        yield 'invalid input' => [
            new InvalidInputException('Not <info>valid</info>.'),
            ['Not <info>valid</info>.'],
        ];
        yield 'the innermost reason of a failed connection' => [
            new ConnectFailedException(
                $ldaps,
                new ConnectionException(
                    'Unable to connect to server(s)',
                    previous: new ConnectionException('Connection refused'),
                ),
            ),
            ['Connecting to ldaps://ldap.example.com failed: Connection refused'],
        ];
        yield 'an encrypted connection that failed without a reason' => [
            new ConnectFailedException(
                $ldaps,
                new ConnectionException('Unable to connect to ldap.example.com: '),
            ),
            [
                'Connecting to ldaps://ldap.example.com failed: Unable to connect to ldap.example.com',
                'Check the certificate of the server, its host name and --ca-file.',
            ],
        ];
        yield 'a refused bind' => [
            new ConnectFailedException(
                $ldaps,
                BindException::answered(
                    'Unable to bind.',
                    49,
                    'Wrong password.',
                ),
            ),
            ['ldaps://ldap.example.com refused the bind: invalidCredentials (49): Wrong password.'],
        ];
        yield 'a refused anonymous bind' => [
            new ConnectFailedException(
                $ldaps,
                BindException::answered(
                    'Unable to bind.',
                    48,
                    '',
                ),
                isAnonymous: true,
            ),
            [
                'ldaps://ldap.example.com refused the bind: inappropriateAuthentication (48)',
                'No DN to bind as was given. Use --bind-dn.',
            ],
        ];
    }
}
