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

namespace Tests\Unit\FreeDSx\LdapCli\Command\PasswordPolicy;

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyEditCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyChanger;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingOptions;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PasswordPolicyEditCommandTest extends TestCase
{
    private const STAFF = 'cn=staff,cn=password policies,cn=shared';

    private ClientFactory&MockObject $clients;

    private PolicyReader&MockObject $policies;

    private PolicyChanger&MockObject $changer;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->policies = $this->createMock(PolicyReader::class);
        $this->changer = $this->createMock(PolicyChanger::class);
        $this->tester = new CommandTester(new PasswordPolicyEditCommand(
            new SettingsReader(
                new OptionSource(),
                new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
                new ProfileSource($this->createMock(ProfileStore::class)),
                new ConnectionResolver(),
                new BindPasswordReader($this->createMock(PasswordPromptInterface::class)),
            ),
            new ServerConnector($this->clients),
            new SettingOptions(),
            new SettingRules(),
            $this->policies,
            $this->changer,
        ));
    }

    public function test_it_should_change_only_what_was_given_and_show_the_old_and_new_values(): void
    {
        $this->allowReading([
            'pwdMinLength' => '12',
            'pwdMaxAge' => '86400',
            'pwdMaxIdle' => '86400',
        ]);
        $this->changer
            ->expects(self::once())
            ->method('change')
            ->with(
                self::anything(),
                self::anything(),
                self::identicalTo([
                    'pwdMinLength' => '14',
                    'pwdMaxAge' => null,
                ]),
            );

        $this->execute([
            '--max-age' => 'none',
            'settings' => ['pwdminlength=14'],
        ]);

        self::assertSame(
            'Changed ' . self::STAFF . "\n"
            . "  Minimum length  12 -> 14\n"
            . "  Maximum age     1 day -> not set\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_change_nothing_when_the_policy_already_has_the_settings(): void
    {
        $this->allowReading(['pwdMinLength' => '14']);
        $this->changer
            ->expects(self::never())
            ->method('change');

        $this->execute(['--min-length' => '14']);

        self::assertSame(
            self::STAFF . " already has these settings.\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_only_point_out_what_did_not_work_before(): void
    {
        $this->allowReading(['pwdMaxFailure' => '5']);
        $this->changer
            ->expects(self::once())
            ->method('change');

        $this->execute(['--min-length' => '14']);

        self::assertSame(
            "Note: --max-failures (currently 5) has no effect without pwdLockout.\n",
            $this->tester->getErrorOutput(normalize: true),
        );
    }

    /**
     * @param array<string, string> $stored
     * @param array<string, string|list<string>> $options
     */
    #[DataProvider('refusedProvider')]
    public function test_it_should_refuse_what_does_not_work_with_the_stored_settings(
        array $stored,
        array $options,
        string $message,
    ): void {
        $this->allowReading($stored);
        $this->changer
            ->expects(self::never())
            ->method('change');
        $this->expectExceptionObject(new RuntimeException($message));

        $this->execute($options);
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string|list<string>>, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'a value that contradicts a stored one' => [
            ['pwdMinLength' => '12'],
            ['--max-length' => '8'],
            '--min-length (currently 12) cannot be more than --max-length. Nothing was changed.',
        ];
        yield 'removing what a stored one needs' => [
            [
                'pwdMaxAge' => '86400',
                'pwdExpireWarning' => '3600',
            ],
            ['--max-age' => 'none'],
            '--expire-warning (currently 1 hour) has no effect without --max-age. Nothing was changed.',
        ];
        yield 'a stored value that never worked' => [
            ['pwdExpireWarning' => '3600'],
            ['--expire-warning' => '1h'],
            '--expire-warning has no effect without --max-age. Nothing was changed.',
        ];
        yield 'turning on the check of lengths that contradict each other' => [
            [
                'pwdMinLength' => '20',
                'pwdMaxLength' => '10',
                'pwdCheckQuality' => '0',
            ],
            ['settings' => ['pwdCheckQuality=on']],
            '--min-length (currently 20) cannot be more than --max-length (currently 10). Nothing was changed.',
        ];
        yield 'turning on the ages that contradict each other' => [
            [
                'pwdMinAge' => '7200',
                'pwdMaxAge' => '3600',
                'pwdAllowUserChange' => 'FALSE',
            ],
            ['settings' => ['pwdAllowUserChange=yes']],
            '--min-age (currently 2 hours) cannot be more than --max-age (currently 1 hour). Nothing was changed.',
        ];
        yield 'turning on a lockout that nothing can lead to' => [
            [
                'pwdMaxFailure' => '5',
                'pwdMaxRecordedFailure' => '3',
                'pwdLockout' => 'FALSE',
            ],
            ['settings' => ['pwdLockout=yes']],
            '--max-failures (currently 5) cannot be more than pwdMaxRecordedFailure (currently 3). '
            . 'Nothing was changed.',
        ];
    }

    public function test_it_should_not_connect_when_no_settings_are_given(): void
    {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectExceptionObject(new InvalidInputException(
            'No settings were given. Use an option such as --min-length, or give them as name=value.',
        ));

        $this->execute([]);
    }

    /**
     * @param array<string, string> $stored
     */
    private function allowReading(array $stored): void
    {
        $this->clients
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));
        $this->policies
            ->method('read')
            ->willReturn(Entry::fromArray(
                self::STAFF,
                $stored,
            ));
    }

    /**
     * @param array<string, string|list<string>> $options
     */
    private function execute(array $options): void
    {
        $this->tester->execute(
            $options + ['policy' => 'staff'],
            ['capture_stderr_separately' => true],
        );
    }
}
