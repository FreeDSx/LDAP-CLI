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

namespace Tests\Unit\FreeDSx\LdapCli\Command\User;

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\User\UserPasswordCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use FreeDSx\LdapCli\Password\PasswordChanger;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class UserPasswordCommandTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private ClientFactory&MockObject $clients;

    private ProfileStore&MockObject $profiles;

    private PasswordPromptInterface&MockObject $prompt;

    private EntryFinder&MockObject $finder;

    private PasswordChanger&MockObject $changer;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->profiles = $this->createMock(ProfileStore::class);
        $this->prompt = $this->createMock(PasswordPromptInterface::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->changer = $this->createMock(PasswordChanger::class);
        $this->tester = new CommandTester(new UserPasswordCommand(
            new SettingsReader(
                new OptionSource(),
                new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
                new ProfileSource($this->profiles),
                new ConnectionResolver(),
                new BindPasswordReader($this->prompt),
            ),
            new ServerConnector($this->clients),
            new LayoutOptions(),
            new EntryResolver($this->finder),
            new NewPasswordReader($this->prompt),
            $this->changer,
        ));
    }

    public function test_it_should_show_the_dn_it_found_when_asking_for_the_password(): void
    {
        $this->connectTo([]);
        $this->finder
            ->method('find')
            ->willReturn([self::AMY]);
        $asked = [];
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->method('ask')
            ->willReturnCallback(static function (string $question) use (&$asked): string {
                $asked[] = $question;

                return 'secret';
            });

        $this->setPassword([
            'user' => 'amy',
            '--base-dn' => 'dc=example,dc=com',
        ]);

        self::assertSame(
            [
                'New password for ' . self::AMY,
                'Repeat the new password',
            ],
            $asked,
        );
    }

    public function test_it_should_not_call_a_password_that_does_not_match_invalid_input_after_connecting(): void
    {
        $this->connectTo([]);
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->method('ask')
            ->willReturn(
                'secret',
                'other',
            );
        $this->changer
            ->expects(self::never())
            ->method('change');
        $this->expectExceptionObject(new RuntimeException('The passwords do not match.'));

        $this->setPassword(['user' => self::AMY]);
    }

    /**
     * @param array<string, string> $attributes
     */
    #[DataProvider('generatedProvider')]
    public function test_it_should_print_a_generated_password(
        array $attributes,
        int $verbosity,
        string $expected,
    ): void {
        $this->connectTo($attributes);
        $this->changer
            ->method('change')
            ->willReturn('chosen');

        $this->setPassword(
            [
                'user' => self::AMY,
                '--generate' => true,
            ],
            $verbosity,
        );

        self::assertSame(
            $expected,
            $this->tester->getDisplay(normalize: true),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, int, string}>
     */
    public static function generatedProvider(): iterable
    {
        $changed = 'Changed the password of ' . self::AMY . "\nNew password: chosen\n";

        yield 'a user who can log in' => [
            [],
            OutputInterface::VERBOSITY_NORMAL,
            $changed,
        ];
        yield 'a user who has to change it and is disabled' => [
            [
                'pwdReset' => 'TRUE',
                'pwdAccountLockedTime' => '000001010000Z',
            ],
            OutputInterface::VERBOSITY_NORMAL,
            $changed
            . "The user has to change it at the next login.\n"
            . "The account is disabled, and the user still cannot log in. Use user:enable.\n",
        ];
        yield 'only the password when quiet' => [
            ['pwdReset' => 'TRUE'],
            OutputInterface::VERBOSITY_QUIET,
            "New password: chosen\n",
        ];
    }

    public function test_it_should_print_each_line_as_plain_text(): void
    {
        $this->connectTo([]);
        $this->changer
            ->method('change')
            ->willReturn("<info>a\nb");

        $this->setPassword([
            'user' => "uid=amy\n,dc=example,dc=com",
            '--generate' => true,
        ]);

        self::assertSame(
            "Changed the password of uid=amy\\0A,dc=example,dc=com\nNew password: <info>a\\0Ab\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_search_below_the_base_dn_of_a_profile(): void
    {
        $this->connectTo([]);
        $this->profiles
            ->method('get')
            ->willReturn(new Profile(
                'staging',
                new ServerTarget(ServerUri::parse('ldaps://staging.example.com')),
                layout: new DirectoryLayout('dc=staging,dc=com'),
            ));
        $this->finder
            ->expects(self::once())
            ->method('find')
            ->with(
                self::anything(),
                'dc=staging,dc=com',
                'uid',
                'amy',
            )
            ->willReturn([self::AMY]);

        $this->tester->execute([
            'user' => 'amy',
            '--profile' => 'staging',
            '--new-password-file' => __FILE__,
        ]);
    }

    /**
     * @param array<string, string|true> $options
     */
    #[DataProvider('refusedOptionsProvider')]
    public function test_it_should_refuse_invalid_input_before_connecting(
        array $options,
        string $message,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
    ): void {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->prompt
            ->expects(self::never())
            ->method('ask');
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->tester->execute(
            $options + ['user' => 'amy'],
            ['verbosity' => $verbosity],
        );
    }

    /**
     * @return iterable<string, array{0: array<string, string|true>, 1: string, 2?: int}>
     */
    public static function refusedOptionsProvider(): iterable
    {
        yield 'no base DN, before the password to bind with' => [
            [
                '--generate' => true,
                '--allow-cleartext' => true,
                '--bind-dn' => 'cn=manager,cn=config',
            ],
            'There is no base DN to find the user below.',
        ];
        yield 'an unencrypted connection' => [
            [
                'user' => self::AMY,
                '--generate' => true,
            ],
            'The new password would be sent unencrypted.',
        ];
        yield 'no terminal to ask on, before the password to bind with' => [
            [
                '--allow-cleartext' => true,
                '--bind-dn' => 'cn=manager,cn=config',
            ],
            'Use --new-password-file or --generate.',
        ];
        yield 'a missing password file, before the password to bind with' => [
            [
                '--allow-cleartext' => true,
                '--bind-dn' => 'cn=manager,cn=config',
                '--new-password-file' => __DIR__ . '/missing',
            ],
            'The new password file cannot be read.',
        ];
        yield 'a password file and a generated password' => [
            [
                '--new-password-file' => __FILE__,
                '--generate' => true,
            ],
            'Give either --new-password-file or --generate.',
        ];
        yield 'a generated password that would not be shown' => [
            ['--generate' => true],
            'Use --generate without --silent.',
            OutputInterface::VERBOSITY_SILENT,
        ];
    }

    /**
     * @param array<string, string> $attributes
     */
    private function connectTo(array $attributes): void
    {
        $client = $this->createMock(LdapClient::class);
        $client
            ->method('read')
            ->willReturn(Entry::fromArray(
                self::AMY,
                $attributes,
            ));
        $this->clients
            ->method('create')
            ->willReturn($client);
    }

    /**
     * @param array<string, string|true> $input
     */
    private function setPassword(
        array $input,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
    ): void {
        $this->tester->execute(
            $input + ['--allow-cleartext' => true],
            ['verbosity' => $verbosity],
        );
    }
}
