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
use FreeDSx\Ldap\Operation\LdapResult;
use FreeDSx\Ldap\Operation\Response\SearchResponse;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\LdapCli\Command\User\UserCreateCommand;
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
use FreeDSx\LdapCli\Entry\User\UserCreator;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;

final class UserCreateCommandTest extends TestCase
{
    private const LOCATION = [
        '--base-dn' => 'dc=example,dc=com',
        '--users-path' => 'ou=staff',
    ];

    private ClientFactory&MockObject $clients;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $prompt = $this->createMock(PasswordPromptInterface::class);
        $prompt
            ->expects(self::never())
            ->method('ask');
        $this->tester = new CommandTester(new UserCreateCommand(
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
            new NewPasswordReader($prompt),
            new UserCreator(
                new EntryFinder(),
                new EntryPlacer(new EntryAdder()),
            ),
        ));
    }

    public function test_it_should_print_the_created_dn_on_one_line(): void
    {
        $client = $this->createMock(LdapClient::class);
        $client
            ->method('sendAndReceive')
            ->willReturn(new LdapMessageResponse(
                1,
                new SearchResponse(new LdapResult(ResultCode::SUCCESS)),
            ));
        $this->clients
            ->method('create')
            ->willReturn($client);

        $this->create([
            '--base-dn' => 'dc=example,dc=com',
            '--users-path' => "ou=staff\nCreated uid=bob",
            '--no-password' => true,
        ]);

        self::assertSame(
            "Created uid=amy,ou=staff\\0ACreated uid=bob,dc=example,dc=com\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_not_take_a_location_for_groups(): void
    {
        $this->expectExceptionObject(new InvalidOptionException('The "--groups-path" option does not exist.'));

        $this->create(['--groups-path' => 'ou=groups']);
    }

    /**
     * @param array<string, string|true|list<string>> $options
     */
    #[DataProvider('refusedOptionsProvider')]
    public function test_it_should_refuse_invalid_input_before_connecting(
        array $options,
        string $message,
    ): void {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->create($options);
    }

    /**
     * @return iterable<string, array{array<string, string|true|list<string>>, string}>
     */
    public static function refusedOptionsProvider(): iterable
    {
        yield 'no location, before the password to bind with' => [
            [
                '--no-password' => true,
                '--allow-cleartext' => true,
                '--bind-dn' => 'cn=manager,cn=config',
            ],
            'There is no location for users.',
        ];
        yield 'a password over an unencrypted connection' => [
            self::LOCATION + ['--new-password-file' => __FILE__],
            'sent unencrypted',
        ];
        yield 'no terminal to ask on, before the password to bind with' => [
            self::LOCATION + [
                '--allow-cleartext' => true,
                '--bind-dn' => 'cn=manager,cn=config',
            ],
            'Use --new-password-file or --no-password.',
        ];
        yield 'a missing password file, before the password to bind with' => [
            self::LOCATION + [
                '--allow-cleartext' => true,
                '--bind-dn' => 'cn=manager,cn=config',
                '--new-password-file' => __DIR__ . '/missing',
            ],
            'The new password file cannot be read.',
        ];
        yield 'an invalid attribute, before the password to bind with' => [
            self::LOCATION + [
                '--allow-cleartext' => true,
                '--bind-dn' => 'cn=manager,cn=config',
                '--no-password' => true,
                'attributes' => ['title'],
            ],
            'Write each attribute as name=value.',
        ];
        yield 'a password file and no password' => [
            self::LOCATION + [
                '--new-password-file' => __FILE__,
                '--no-password' => true,
            ],
            'Give either --new-password-file or --no-password.',
        ];
    }

    /**
     * @param array<string, string|true|list<string>> $options
     */
    private function create(array $options): void
    {
        $this->tester->execute($options + [
            'username' => 'amy',
            '--last-name' => 'Lee',
        ]);
    }
}
