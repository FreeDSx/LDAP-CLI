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
use FreeDSx\LdapCli\Command\Group\GroupCreateCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryPlacer;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\Group\GroupCreator;
use FreeDSx\LdapCli\Entry\Group\MemberReader;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;

final class GroupCreateCommandTest extends TestCase
{
    private ClientFactory&MockObject $clients;

    private EntryFinder&MockObject $finder;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $prompt = $this->createMock(PasswordPromptInterface::class);
        $prompt
            ->expects(self::never())
            ->method('ask');
        $this->tester = new CommandTester(new GroupCreateCommand(
            new SettingsReader(
                new OptionSource(),
                new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
                new ProfileSource($this->createMock(ProfileStore::class)),
                new ConnectionResolver(),
                new BindPasswordReader($prompt),
            ),
            new ServerConnector($this->clients),
            new LayoutOptions(),
            new AttributeArguments(),
            new MemberReader(),
            new GroupCreator(
                new EntryResolver($this->finder),
                new EntryPlacer(new EntryAdder()),
            ),
        ));
    }

    public function test_it_should_print_the_members_that_were_found(): void
    {
        $this->clients
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));
        $this->finder
            ->method('find')
            ->willReturnOnConsecutiveCalls(
                ["uid=<info>amy</info>\n,dc=example,dc=com"],
                ['uid=bob,dc=example,dc=com'],
            );

        $this->tester->execute([
            'name' => 'developers',
            '--member' => [
                'amy',
                'mail=bob@example.com',
            ],
            '--base-dn' => 'dc=example,dc=com',
            '--groups-path' => 'ou=groups',
        ]);

        self::assertSame(
            "Created cn=developers,ou=groups,dc=example,dc=com\n"
            . "Added uid=<info>amy</info>\\0A,dc=example,dc=com to cn=developers,ou=groups,dc=example,dc=com\n"
            . "Added uid=bob,dc=example,dc=com to cn=developers,ou=groups,dc=example,dc=com\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_print_the_created_dn_as_plain_text(): void
    {
        $this->clients
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));

        $this->tester->execute([
            'name' => 'developers',
            '--base-dn' => 'dc=example,dc=com',
            '--groups-path' => "ou=<info>groups</info>\nCreated cn=admins",
        ]);

        self::assertSame(
            "Created cn=developers,ou=<info>groups</info>\\0ACreated cn=admins,dc=example,dc=com\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_not_take_a_location_for_users(): void
    {
        $this->expectExceptionObject(new InvalidOptionException('The "--users-path" option does not exist.'));

        $this->tester->execute([
            'name' => 'developers',
            '--users-path' => 'ou=staff',
        ]);
    }

    /**
     * @param array<string, string|list<string>> $options
     */
    #[DataProvider('refusedOptionsProvider')]
    public function test_it_should_refuse_invalid_input_before_the_password_to_bind_with(
        array $options,
        string $message,
    ): void {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->tester->execute($options + [
            'name' => 'developers',
            '--bind-dn' => 'cn=manager,cn=config',
            '--allow-cleartext' => true,
        ]);
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>>, string}>
     */
    public static function refusedOptionsProvider(): iterable
    {
        yield 'no location' => [
            ['--base-dn' => 'dc=example,dc=com'],
            'There is no location for groups.',
        ];
        yield 'an invalid attribute' => [
            [
                '--base-dn' => 'dc=example,dc=com',
                '--groups-path' => 'ou=groups',
                'attributes' => ['owner'],
            ],
            'Write each attribute as name=value.',
        ];
        yield 'an invalid member' => [
            [
                '--base-dn' => 'dc=example,dc=com',
                '--groups-path' => 'ou=groups',
                '--member' => ['uid='],
            ],
            'Give the member by name, as attribute=value or as a full DN.',
        ];
    }
}
