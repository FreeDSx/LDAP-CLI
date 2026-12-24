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

namespace Tests\Unit\FreeDSx\LdapCli\Connection\Settings;

use FreeDSx\LdapCli\Connection\ConnectionSettings;
use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\ResolvedConnection;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

use const PHP_EOL;

final class SettingsReaderTest extends TestCase
{
    private const DN = 'cn=amy,dc=example,dc=com';

    private const BASE_DN = 'dc=example,dc=com';

    private const URI = 'ldap://ldap.example.com';

    private const MISSING = __DIR__ . '/missing';

    private InputDefinition $definition;

    private BufferedOutput $output;

    private SettingsReader $subject;

    protected function setUp(): void
    {
        $profiles = $this->createMock(ProfileStore::class);
        $profiles
            ->method('get')
            ->willReturnCallback(static fn(string $name): Profile => new Profile(
                $name,
                new ServerTarget(
                    ServerUri::parse('ldaps://saved.example.com'),
                    caFile: $name === 'missing-ca'
                        ? self::MISSING
                        : null,
                ),
                self::DN,
                $name === 'missing-password'
                    ? self::MISSING
                    : null,
                new DirectoryLayout(self::BASE_DN),
            ));
        $this->definition = new InputDefinition();
        $this->output = new BufferedOutput();
        $this->subject = new SettingsReader(
            new OptionSource(),
            new EnvironmentSource([
                EnvironmentSource::BIND_DN => '',
                EnvironmentSource::PASSWORD => 'secret',
            ]),
            new ProfileSource($profiles),
            new ConnectionResolver(),
            new BindPasswordReader($this->createMock(PasswordPromptInterface::class)),
        );
        $this->subject->defineOptions($this->definition);
    }

    /**
     * @param array<string, string|true> $options
     */
    #[DataProvider('protectedConnectionProvider')]
    public function test_it_should_bind_with_a_password_when_the_connection_may_carry_it(array $options): void
    {
        $settings = $this->read($options + [
            '--uri' => self::URI,
            '--bind-dn' => self::DN,
        ]);

        self::assertSame(
            self::DN,
            $settings->credentials?->dn,
        );
        self::assertSame(
            'secret',
            $settings->credentials->password,
        );
    }

    /**
     * @return iterable<string, array{array<string, string|true>}>
     */
    public static function protectedConnectionProvider(): iterable
    {
        yield 'LDAPS' => [['--uri' => 'ldaps://ldap.example.com']];
        yield 'StartTLS' => [['--starttls' => true]];
        yield 'a socket' => [['--uri' => 'ldapi://%2Frun%2Fldap.sock']];
        yield 'cleartext when allowed' => [['--allow-cleartext' => true]];
    }

    public function test_it_should_read_an_anonymous_connection(): void
    {
        self::assertNull($this->read(['--uri' => self::URI])->credentials);
    }

    public function test_it_should_not_let_a_password_be_sent_unencrypted_by_default(): void
    {
        self::assertFalse($this->resolve(['--uri' => self::URI])->mayCarryPasswords);
    }

    /**
     * @param array<string, string|true> $options
     */
    #[DataProvider('protectedConnectionProvider')]
    public function test_it_should_let_a_password_be_sent_when_the_connection_may_carry_it(array $options): void
    {
        self::assertTrue($this->resolve($options + ['--uri' => self::URI])->mayCarryPasswords);
    }

    public function test_it_should_read_the_layout_of_a_profile(): void
    {
        self::assertSame(
            self::BASE_DN,
            $this->resolve(['--profile' => 'staging'])->layout->baseDn,
        );
    }

    public function test_it_should_read_a_profile_and_show_it_only_when_verbose(): void
    {
        $settings = $this->read(['--profile' => "a\nb"]);
        $quiet = $this->output->fetch();
        $this->output->setVerbosity(OutputInterface::VERBOSITY_VERBOSE);
        $this->read(['--profile' => "a\nb"]);

        self::assertSame(
            'ldaps://saved.example.com',
            $settings->target->server->uri,
        );
        self::assertSame(
            self::DN,
            $settings->credentials?->dn,
        );
        self::assertSame(
            '',
            $quiet,
        );
        self::assertSame(
            'Using ldaps://saved.example.com from the profile "a\0Ab"' . PHP_EOL,
            $this->output->fetch(),
        );
    }

    public function test_it_should_show_the_server_that_was_given(): void
    {
        $this->output->setVerbosity(OutputInterface::VERBOSITY_VERBOSE);

        $this->read(['--uri' => self::URI]);

        self::assertSame(
            'Using ' . self::URI . PHP_EOL,
            $this->output->fetch(),
        );
    }

    public function test_it_should_show_the_profile_before_refusing_an_option_that_does_not_fit_it(): void
    {
        $this->output->setVerbosity(OutputInterface::VERBOSITY_VERBOSE);

        try {
            $this->read([
                '--profile' => 'staging',
                '--starttls' => true,
            ]);
            self::fail('StartTLS was accepted on an ldaps:// server.');
        } catch (InvalidInputException) {
            self::assertStringContainsString(
                'from the profile "staging"',
                $this->output->fetch(),
            );
        }
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('invalidOptionsProvider')]
    public function test_it_should_refuse_options_that_cannot_be_used(
        array $options,
        string $message,
    ): void {
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->read($options);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidOptionsProvider(): iterable
    {
        yield 'a bind over an unencrypted connection' => [
            [
                '--uri' => self::URI,
                '--bind-dn' => self::DN,
            ],
            'sent unencrypted',
        ];
        yield 'an empty option' => [
            ['--uri' => ''],
            '--uri option needs a value',
        ];
        yield 'an empty profile' => [
            ['--profile' => ''],
            '--profile option needs a value',
        ];
        yield 'a missing CA file' => [
            [
                '--uri' => 'ldaps://ldap.example.com',
                '--ca-file' => self::MISSING,
            ],
            'CA certificate file cannot be read',
        ];
        yield 'a missing CA file in a profile' => [
            ['--profile' => 'missing-ca'],
            'The CA certificate file of the profile "missing-ca" cannot be read.',
        ];
        yield 'a missing password file in a profile' => [
            ['--profile' => 'missing-password'],
            'The password file of the profile "missing-password" cannot be read.',
        ];
    }

    /**
     * @param array<string, string|true> $options
     */
    private function read(array $options): ConnectionSettings
    {
        return $this->subject->readPassword(
            $this->resolve($options),
            new ArrayInput([]),
            $this->output,
        );
    }

    /**
     * @param array<string, string|true> $options
     */
    private function resolve(array $options): ResolvedConnection
    {
        return $this->subject->resolve(
            new ArrayInput(
                $options,
                $this->definition,
            ),
            $this->output,
        );
    }
}
