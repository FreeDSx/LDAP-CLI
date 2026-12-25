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

namespace Tests\Unit\FreeDSx\LdapCli\Command;

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\EntryCreateCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\LdifEntries;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

use function base64_encode;
use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class EntryCreateCommandTest extends TestCase
{
    private const PASSWORD_LDIF = "dn: cn=amy,dc=example,dc=com\nuserPassword: secret\n";

    private ClientFactory&MockObject $clients;

    private PasswordPromptInterface&MockObject $prompt;

    private string $file;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->prompt = $this->createMock(PasswordPromptInterface::class);
        $this->file = (string) tempnam(
            sys_get_temp_dir(),
            'ldap-cli',
        );
        $this->tester = new CommandTester(new EntryCreateCommand(
            new SettingsReader(
                new OptionSource(),
                new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
                new ProfileSource($this->createMock(ProfileStore::class)),
                new ConnectionResolver(),
                new BindPasswordReader($this->prompt),
            ),
            new ServerConnector($this->clients),
            new AttributeArguments(),
            new LdifEntries(),
            new NewPasswordReader($this->prompt),
            new EntryAdder(),
        ));
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function test_it_should_print_each_created_dn_on_one_line(): void
    {
        $this->expectConnection();

        $this->createFromLdif(
            "dn: ou=<info>,dc=example,dc=com\nou: <info>\n\n"
            . 'dn:: ' . base64_encode("cn=amy\nCreated cn=bob,dc=example,dc=com") . "\ncn: amy\n",
        );

        self::assertSame(
            "Created ou=<info>,dc=example,dc=com\nCreated cn=amy\\0ACreated cn=bob,dc=example,dc=com\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_send_an_ldif_password_unencrypted_only_when_allowed(): void
    {
        $this->expectConnection();

        $this->createFromLdif(
            self::PASSWORD_LDIF,
            ['--allow-cleartext' => true],
        );

        $this->tester->assertCommandIsSuccessful();
    }

    public function test_it_should_refuse_an_ldif_password_over_an_unencrypted_connection(): void
    {
        $this->expectRefusal('sent unencrypted');

        $this->createFromLdif(self::PASSWORD_LDIF);
    }

    public function test_it_should_not_ask_for_a_password_it_would_not_send(): void
    {
        $this->prompt
            ->expects(self::never())
            ->method(self::anything());
        $this->expectRefusal('sent unencrypted');

        $this->tester->execute([
            'dn' => 'cn=amy,dc=example,dc=com',
            'attributes' => ['userPassword'],
        ]);
    }

    public function test_it_should_not_connect_when_the_new_password_is_refused(): void
    {
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->method('ask')
            ->willReturn('');
        $this->expectRefusal('The password is empty');

        $this->tester->execute([
            'dn' => 'cn=amy,dc=example,dc=com',
            'attributes' => ['userPassword'],
            '--allow-cleartext' => true,
        ]);
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('ambiguousInputProvider')]
    public function test_it_should_take_either_a_dn_or_ldif(array $input): void
    {
        $this->expectRefusal('Give either a DN');

        $this->tester->execute($input);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function ambiguousInputProvider(): iterable
    {
        yield 'neither' => [[]];
        yield 'both' => [
            [
                'dn' => 'cn=amy,dc=example,dc=com',
                '--ldif' => 'people.ldif',
            ],
        ];
    }

    private function expectConnection(): void
    {
        $this->clients
            ->expects(self::once())
            ->method('create')
            ->willReturn($this->createMock(LdapClient::class));
    }

    private function expectRefusal(string $message): void
    {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);
    }

    /**
     * @param array<string, bool> $options
     */
    private function createFromLdif(
        string $ldif,
        array $options = [],
    ): void {
        file_put_contents(
            $this->file,
            $ldif,
        );
        $this->tester->execute($options + ['--ldif' => $this->file]);
    }
}
