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
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Output\NullOutput;

final class SettingsReaderTest extends TestCase
{
    private const DN = 'cn=amy,dc=example,dc=com';

    private InputDefinition $definition;

    private SettingsReader $subject;

    protected function setUp(): void
    {
        $this->definition = new InputDefinition();
        $this->subject = new SettingsReader(
            new OptionSource(),
            new EnvironmentSource([
                EnvironmentSource::BIND_DN => '',
                EnvironmentSource::PASSWORD => 'secret',
            ]),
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
        $settings = $this->read($options + ['--bind-dn' => self::DN]);

        self::assertSame(
            self::DN,
            $settings->credentials?->dn,
        );
        self::assertSame(
            'secret',
            $settings->credentials->password,
        );
        self::assertTrue($settings->mayCarryPasswords);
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
        $settings = $this->read([]);

        self::assertNull($settings->credentials);
        self::assertFalse($settings->mayCarryPasswords);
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
            ['--bind-dn' => self::DN],
            'sent unencrypted',
        ];
        yield 'an empty option' => [
            ['--uri' => ''],
            '--uri option needs a value',
        ];
        yield 'a missing CA file' => [
            [
                '--uri' => 'ldaps://ldap.example.com',
                '--ca-file' => __DIR__ . '/missing.pem',
            ],
            'CA certificate file cannot be read',
        ];
    }

    /**
     * @param array<string, string|true> $options
     */
    private function read(array $options): ConnectionSettings
    {
        return $this->subject->read(
            new ArrayInput(
                $options + ['--uri' => 'ldap://ldap.example.com'],
                $this->definition,
            ),
            new NullOutput(),
        );
    }
}
