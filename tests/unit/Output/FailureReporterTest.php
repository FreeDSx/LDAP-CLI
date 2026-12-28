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

use FreeDSx\Ldap\Control\ControlBag;
use FreeDSx\Ldap\Control\PwdPolicyError;
use FreeDSx\Ldap\Control\PwdPolicyResponseControl;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\BindException;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\Exception\ReferralException;
use FreeDSx\Ldap\LdapUrl;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\AmbiguousEntryException;
use FreeDSx\LdapCli\Exception\CliExceptionInterface;
use FreeDSx\LdapCli\Exception\ConnectFailedException;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\IdentityFailedException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\PasswordChangeFailedException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;
use FreeDSx\LdapCli\Exception\UnresolvedEntriesException;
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
        $entry = new Entry('cn=amy,dc=example,dc=com');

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
        yield 'a refusal that holds a line break' => [
            new AddFailedException(
                new NewEntry($entry),
                0,
                OperationException::relayed(
                    "No.\nCreated cn=amy",
                    50,
                ),
            ),
            ['cn=amy,dc=example,dc=com was not created: insufficientAccessRights (50): No.\0ACreated cn=amy'],
        ];
        yield 'a referral' => [
            new AddFailedException(
                new NewEntry($entry),
                0,
                new ReferralException(
                    '',
                    new LdapUrl('main.example.com'),
                ),
            ),
            ['cn=amy,dc=example,dc=com was not created: the server refers the request to ldap://main.example.com/'],
        ];
        yield 'a password the policy refuses for a known reason' => [
            new AddFailedException(
                new NewEntry($entry),
                0,
                self::policyRefusal(PwdPolicyError::PASSWORD_TOO_SHORT),
            ),
            ['cn=amy,dc=example,dc=com was not created: constraintViolation (19): The password is too short.'],
        ];
        yield 'a password the policy refuses for another reason' => [
            new AddFailedException(
                new NewEntry($entry),
                0,
                self::policyRefusal(PwdPolicyError::INSUFFICIENT_PASSWORD_QUALITY),
            ),
            ['cn=amy,dc=example,dc=com was not created: constraintViolation (19): Refused.'],
        ];
        yield 'a refused account change' => [
            new EntryChangeFailedException(
                'cn=amy,dc=example,dc=com',
                'disabled',
                new OperationException(
                    'Access denied.',
                    50,
                ),
            ),
            ['cn=amy,dc=example,dc=com was not disabled: insufficientAccessRights (50): Access denied.'],
        ];
        yield 'a connection lost during an account change' => [
            new EntryChangeFailedException(
                'cn=amy,dc=example,dc=com',
                'unlocked',
                new ConnectionException('The connection was lost.'),
            ),
            ['cn=amy,dc=example,dc=com may or may not have been unlocked: The connection was lost.'],
        ];
        yield 'a refused change after others were made' => [
            new EntryChangeFailedException(
                'cn=amy,dc=example,dc=com',
                'given the policy',
                new OperationException(
                    'Access denied.',
                    50,
                ),
                2,
            ),
            [
                'cn=amy,dc=example,dc=com was not given the policy: insufficientAccessRights (50): Access denied.',
                'Entries changed before it: 2. The rest were not changed.',
            ],
        ];
        yield 'a refused password change' => [
            new PasswordChangeFailedException(
                'cn=amy,dc=example,dc=com',
                self::policyRefusal(PwdPolicyError::PASSWORD_IN_HISTORY),
            ),
            [
                'The password of cn=amy,dc=example,dc=com was not changed: '
                . 'constraintViolation (19): The password was used before.',
            ],
        ];
        yield 'a connection lost during a password change' => [
            new PasswordChangeFailedException(
                'cn=amy,dc=example,dc=com',
                new ConnectionException('The connection was lost.'),
            ),
            ['The password of cn=amy,dc=example,dc=com may or may not have been changed: The connection was lost.'],
        ];
        yield 'two users' => [
            new AmbiguousEntryException(
                'cn=Amy',
                [
                    'uid=a,dc=example,dc=com',
                    "uid=b\n,dc=example,dc=com",
                ],
            ),
            [
                'More than one entry has cn=Amy:',
                '  uid=a,dc=example,dc=com',
                '  uid=b\0A,dc=example,dc=com',
                'Give the full DN of the one you want.',
            ],
        ];
        yield 'more users than are listed' => [
            new AmbiguousEntryException(
                'cn=Amy',
                [
                    'uid=a',
                    'uid=b',
                    'uid=c',
                    'uid=d',
                    'uid=e',
                    'uid=f',
                ],
            ),
            [
                'More than one entry has cn=Amy:',
                '  uid=a',
                '  uid=b',
                '  uid=c',
                '  uid=d',
                '  uid=e',
                '  and more',
                'Give the full DN of the one you want.',
            ],
        ];
        yield 'several entries that cannot be used' => [
            new UnresolvedEntriesException([
                new EntryNotFoundException('No entry has uid=cat.'),
                new AmbiguousEntryException(
                    'cn=Amy',
                    [
                        'uid=a',
                        'uid=b',
                    ],
                ),
            ]),
            [
                'No entry has uid=cat.',
                'More than one entry has cn=Amy:',
                '  uid=a',
                '  uid=b',
                'Give the full DN of the one you want.',
                'Nothing was changed.',
            ],
        ];
        yield 'a connection lost while asking who is logged in' => [
            new IdentityFailedException(new ConnectionException('The connection was lost.')),
            ['The server did not say which account you are logged in as: The connection was lost.'],
        ];
        yield 'a refused search' => [
            new SearchFailedException(
                'dc=example,dc=com',
                OperationException::relayed(
                    'No.',
                    50,
                ),
            ),
            ['Searching dc=example,dc=com failed: insufficientAccessRights (50): No.'],
        ];
        yield 'a connection lost partway through LDIF' => [
            new AddFailedException(
                new NewEntry(
                    $entry,
                    line: 12,
                ),
                3,
                new ConnectionException('The connection was lost.'),
            ),
            [
                'cn=amy,dc=example,dc=com may or may not have been created (LDIF line 12): The connection was lost.',
                'Entries created before it: 3. The rest of the LDIF was not sent.',
            ],
        ];
        yield 'a change that leaves something to do' => [
            new UnfinishedChangeException('The password was changed.'),
            ['The password was changed.'],
        ];
        yield 'a refusal after another change' => [
            new UnfinishedChangeException(
                'dc=example,dc=com was changed before that.',
                previous: new AddFailedException(
                    new NewEntry($entry),
                    0,
                    OperationException::relayed(
                        'No.',
                        50,
                    ),
                ),
            ),
            [
                'cn=amy,dc=example,dc=com was not created: insufficientAccessRights (50): No.',
                'dc=example,dc=com was changed before that.',
            ],
        ];
    }

    private static function policyRefusal(int $error): OperationException
    {
        return OperationException::relayed(
            'Refused.',
            19,
            controls: new ControlBag(new PwdPolicyResponseControl(error: $error)),
        );
    }
}
