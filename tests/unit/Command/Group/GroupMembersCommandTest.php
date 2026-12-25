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

namespace Tests\Unit\FreeDSx\LdapCli\Command\Group;

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\Group\GroupMembersAddCommand;
use FreeDSx\LdapCli\Command\Group\GroupMembersCommand;
use FreeDSx\LdapCli\Command\Group\GroupMembersRemoveCommand;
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
use FreeDSx\LdapCli\Entry\Group\MemberChanger;
use FreeDSx\LdapCli\Entry\Group\MemberReader;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class GroupMembersCommandTest extends TestCase
{
    private const DEVELOPERS = 'cn=developers,dc=example,dc=com';

    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = "uid=<info>bob</info>\n,dc=example,dc=com";

    private ClientFactory&MockObject $clients;

    private ProfileStore&MockObject $profiles;

    private EntryFinder&MockObject $finder;

    private MemberChanger&MockObject $changer;

    private PasswordPromptInterface&MockObject $prompt;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->profiles = $this->createMock(ProfileStore::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->changer = $this->createMock(MemberChanger::class);
        $this->prompt = $this->createMock(PasswordPromptInterface::class);
    }

    /**
     * @param class-string<GroupMembersCommand> $command
     */
    #[DataProvider('outcomeProvider')]
    public function test_it_should_say_what_changed_for_each_member(
        string $command,
        string $method,
        string $expected,
    ): void {
        $client = $this->createMock(LdapClient::class);
        $client
            ->method('compare')
            ->willReturn(true);
        $this->finder
            ->method('findByDn')
            ->willReturnArgument(1);
        $this->clients
            ->method('create')
            ->willReturn($client);
        $this->changer
            ->expects(self::once())
            ->method($method)
            ->with(
                $client,
                self::DEVELOPERS,
                [
                    self::AMY,
                    self::BOB,
                ],
            )
            ->willReturn([self::BOB]);
        $tester = $this->tester($command);

        $tester->execute([
            'group' => self::DEVELOPERS,
            'members' => [
                self::AMY,
                self::BOB,
            ],
        ]);

        self::assertSame(
            $expected,
            $tester->getDisplay(normalize: true),
        );
    }

    /**
     * @return iterable<string, array{class-string<GroupMembersCommand>, string, string}>
     */
    public static function outcomeProvider(): iterable
    {
        yield 'add' => [
            GroupMembersAddCommand::class,
            'add',
            self::AMY . ' is already a member of ' . self::DEVELOPERS . ".\n"
            . 'Added uid=<info>bob</info>\0A,dc=example,dc=com to ' . self::DEVELOPERS . "\n",
        ];
        yield 'remove' => [
            GroupMembersRemoveCommand::class,
            'remove',
            self::AMY . ' is not a member of ' . self::DEVELOPERS . ".\n"
            . 'Removed uid=<info>bob</info>\0A,dc=example,dc=com from ' . self::DEVELOPERS . "\n",
        ];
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
            ->expects(self::exactly(2))
            ->method('find')
            ->with(
                self::anything(),
                'dc=staging,dc=com',
            )
            ->willReturnOnConsecutiveCalls(
                [self::DEVELOPERS],
                [self::AMY],
            );

        $this
            ->tester(GroupMembersAddCommand::class)
            ->execute([
                'group' => 'developers',
                'members' => ['amy'],
                '--profile' => 'staging',
            ]);
    }

    /**
     * @param array<string, string|bool|list<string>> $input
     */
    #[DataProvider('invalidProvider')]
    public function test_it_should_refuse_invalid_input_before_the_password_to_bind_with(
        array $input,
        string $message,
    ): void {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->prompt
            ->expects(self::never())
            ->method('ask');
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this
            ->tester(GroupMembersAddCommand::class)
            ->execute($input + [
                '--bind-dn' => 'cn=manager,cn=config',
                '--allow-cleartext' => true,
            ]);
    }

    /**
     * @return iterable<string, array{array<string, string|bool|list<string>>, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'no members' => [
            ['group' => self::DEVELOPERS],
            'No members were given.',
        ];
        yield 'no base DN for the group' => [
            [
                'group' => 'developers',
                'members' => [self::AMY],
            ],
            'There is no base DN to find the group below.',
        ];
        yield 'no base DN for a member' => [
            [
                'group' => self::DEVELOPERS,
                'members' => ['amy'],
            ],
            'There is no base DN to find the member below.',
        ];
    }

    /**
     * @param class-string<GroupMembersCommand> $command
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
            new MemberReader(),
            new EntryResolver($this->finder),
            $this->changer,
        ));
    }
}
