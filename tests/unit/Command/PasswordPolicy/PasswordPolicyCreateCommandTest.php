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

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyCreateCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\PasswordPolicy\BranchPreparer;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyCreator;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingOptions;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\Confirmation;
use FreeDSx\LdapCli\Output\ConfirmationPromptInterface;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PasswordPolicyCreateCommandTest extends TestCase
{
    private const CREATED = "Created cn=staff,cn=password policies,cn=shared\n";

    private ClientFactory&MockObject $clients;

    private ConfirmationPromptInterface&MockObject $prompt;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->prompt = $this->createMock(ConfirmationPromptInterface::class);
        $this->tester = new CommandTester(new PasswordPolicyCreateCommand(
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
            new Confirmation($this->prompt),
            new PolicyCreator(
                new EntryAdder(),
                $this->createMock(BranchPreparer::class),
            ),
        ));
    }

    public function test_it_should_list_the_settings_and_create_the_policy_once_confirmed(): void
    {
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->expects(self::once())
            ->method('confirm')
            ->willReturn(true);
        $this->allowConnection();

        $this->execute([
            '--max-failures' => '5',
            '--no-must-change' => true,
            'settings' => ['pwdcheckquality=strict'],
        ]);

        self::assertSame(
            <<<'TEXT'
                Password policy: cn=staff,cn=password policies,cn=shared

                  Minimum length                12 (default)
                  Quality check                 strict
                  Must change after a reset     no
                  Lockout after failures        yes
                  Failures to lock out          5
                  Lockout duration              until unlocked with user:unlock
                  Delay after a failure         2 seconds (default)
                  Longest delay after failures  2 seconds (default)

                Anything not listed is not enforced.


                TEXT,
            $this->tester->getErrorOutput(normalize: true),
        );
        self::assertSame(
            self::CREATED,
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_say_what_the_policy_of_a_branch_changes(): void
    {
        $this->allowConnection();

        $this->execute([
            '--branch' => 'ou=staff,dc=example,dc=com',
            '--yes' => true,
        ]);

        self::assertStringEndsWith(
            <<<'TEXT'
                Anything not listed is not enforced.

                The policy applies at once to the users under ou=staff,dc=example,dc=com, unless they were assigned another or are in a branch below it that has its own. Users whose password is too old for it, or who have not logged in for too long, can no longer log in.

                ou=staff,dc=example,dc=com is given an administrativeRole if it has none, as the server needs one there.

                TEXT,
            $this->tester->getErrorOutput(normalize: true),
        );
        self::assertSame(
            "Created cn=staff,ou=staff,dc=example,dc=com\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_not_connect_when_the_answer_is_no(): void
    {
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->method('confirm')
            ->willReturn(false);
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectExceptionObject(new RuntimeException('The password policy was not created.'));

        $this->execute([]);
    }

    public function test_it_should_create_the_policy_without_asking_when_told_to(): void
    {
        $this->prompt
            ->expects(self::never())
            ->method('confirm');
        $this->allowConnection();

        $this->execute(['--yes' => true]);

        self::assertSame(
            self::CREATED,
            $this->tester->getDisplay(normalize: true),
        );
    }

    /**
     * @param array<string, string|bool|list<string>> $options
     */
    #[DataProvider('refusedProvider')]
    public function test_it_should_refuse_invalid_input_before_connecting(
        array $options,
        string $message,
    ): void {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectExceptionObject(new InvalidInputException($message));

        $this->execute($options);
    }

    /**
     * @return iterable<string, array{array<string, string|bool|list<string>>, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'no one to ask' => [
            [],
            'This can only be confirmed on a terminal, without -q or -n. Use --yes to go on without asking.',
        ];
        yield 'an unknown setting' => [
            [
                '--yes' => true,
                'settings' => ['description=Staff'],
            ],
            'description is not a setting of a password policy.',
        ];
        yield 'a setting without a value' => [
            [
                '--yes' => true,
                'settings' => ['pwdLockout'],
            ],
            'pwdLockout takes yes, no, or none.',
        ];
        yield 'a setting given twice' => [
            [
                '--yes' => true,
                '--min-length' => '8',
                'settings' => ['pwdMinLength=9'],
            ],
            '--min-length is given more than once.',
        ];
        yield 'settings that contradict each other' => [
            [
                '--yes' => true,
                '--max-length' => '8',
                '--lockout-duration' => '15m',
            ],
            '--lockout-duration has no effect without --max-failures. '
            . '--min-length (12 by default) cannot be more than --max-length.',
        ];
    }

    private function allowConnection(): void
    {
        $this->clients
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));
    }

    /**
     * @param array<string, string|bool|list<string>> $options
     */
    private function execute(array $options): void
    {
        $this->tester->execute(
            $options + ['name' => 'staff'],
            ['capture_stderr_separately' => true],
        );
    }
}
