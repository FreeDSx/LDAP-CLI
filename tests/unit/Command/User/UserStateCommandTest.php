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

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\User\UserDisableCommand;
use FreeDSx\LdapCli\Command\User\UserEnableCommand;
use FreeDSx\LdapCli\Command\User\UserStateCommand;
use FreeDSx\LdapCli\Command\User\UserUnlockCommand;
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
use FreeDSx\LdapCli\Entry\User\AccountChanger;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class UserStateCommandTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private ClientFactory&MockObject $clients;

    private ProfileStore&MockObject $profiles;

    private EntryFinder&MockObject $finder;

    private AccountChanger&MockObject $accounts;

    private PasswordPromptInterface&MockObject $prompt;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->profiles = $this->createMock(ProfileStore::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->accounts = $this->createMock(AccountChanger::class);
        $this->prompt = $this->createMock(PasswordPromptInterface::class);
    }

    /**
     * @param class-string<UserStateCommand> $command
     */
    #[DataProvider('outcomeProvider')]
    public function test_it_should_say_whether_the_user_was_changed(
        string $command,
        string $method,
        bool $isChanged,
        string $expected,
    ): void {
        $this->clients
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));
        $this->finder
            ->method('find')
            ->willReturn([self::AMY]);
        $this->accounts
            ->expects(self::once())
            ->method($method)
            ->with(
                self::anything(),
                self::AMY,
            )
            ->willReturn($isChanged);
        $tester = $this->tester($command);

        $tester->execute([
            'user' => 'amy',
            '--base-dn' => 'dc=example,dc=com',
        ]);

        self::assertSame(
            "$expected\n",
            $tester->getDisplay(normalize: true),
        );
    }

    /**
     * @return iterable<string, array{class-string<UserStateCommand>, string, bool, string}>
     */
    public static function outcomeProvider(): iterable
    {
        yield 'unlocked' => [
            UserUnlockCommand::class,
            'unlock',
            true,
            'Unlocked ' . self::AMY,
        ];
        yield 'not locked' => [
            UserUnlockCommand::class,
            'unlock',
            false,
            self::AMY . ' is not locked.',
        ];
        yield 'disabled' => [
            UserDisableCommand::class,
            'disable',
            true,
            'Disabled ' . self::AMY,
        ];
        yield 'already disabled' => [
            UserDisableCommand::class,
            'disable',
            false,
            self::AMY . ' is already disabled.',
        ];
        yield 'enabled' => [
            UserEnableCommand::class,
            'enable',
            true,
            'Enabled ' . self::AMY,
        ];
        yield 'not disabled' => [
            UserEnableCommand::class,
            'enable',
            false,
            self::AMY . ' is not disabled.',
        ];
    }

    public function test_it_should_print_the_user_as_plain_text(): void
    {
        $this->clients
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));
        $this->accounts
            ->method('disable')
            ->willReturn(true);
        $tester = $this->tester(UserDisableCommand::class);

        $tester->execute(['user' => "uid=<info>amy</info>\n,dc=example,dc=com"]);

        self::assertSame(
            "Disabled uid=<info>amy</info>\\0A,dc=example,dc=com\n",
            $tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_search_below_the_base_dn_of_a_profile(): void
    {
        $this->clients
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));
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

        $this
            ->tester(UserUnlockCommand::class)
            ->execute([
                'user' => 'amy',
                '--profile' => 'staging',
            ]);
    }

    public function test_it_should_need_a_base_dn_before_the_password_to_bind_with(): void
    {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->prompt
            ->expects(self::never())
            ->method('ask');
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('There is no base DN to find the user below.');

        $this
            ->tester(UserDisableCommand::class)
            ->execute([
                'user' => 'amy',
                '--bind-dn' => 'cn=manager,cn=config',
                '--allow-cleartext' => true,
            ]);
    }

    /**
     * @param class-string<UserStateCommand> $command
     */
    private function tester(string $command): CommandTester
    {
        return new CommandTester(new $command(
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
            $this->accounts,
        ));
    }
}
