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

use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\Source\ConnectionValues;
use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConnectionResolverTest extends TestCase
{
    private const PROD = 'ldaps://prod.example.com';

    private const TEST = 'ldaps://test.example.com';

    private const MANAGER = 'cn=manager,cn=config';

    private const AMY = 'cn=amy,dc=example,dc=com';

    private ConnectionResolver $subject;

    protected function setUp(): void
    {
        $this->subject = new ConnectionResolver();
    }

    #[DataProvider('sourceProvider')]
    public function test_it_should_only_use_credentials_with_the_server_and_dn_they_belong_to(
        ConnectionValues $options,
        ConnectionValues $environment,
        string $expectedUri,
        CredentialValues $expected,
        bool $hasNote,
    ): void {
        $resolved = $this->subject->resolve(
            $options,
            $environment,
        );

        self::assertSame(
            $expectedUri,
            $resolved->target->server->uri,
        );
        self::assertEquals(
            $expected,
            $resolved->credentials,
        );
        self::assertSame(
            $hasNote,
            $resolved->note !== null,
        );
    }

    /**
     * @return iterable<string, array{ConnectionValues, ConnectionValues, string, CredentialValues, bool}>
     */
    public static function sourceProvider(): iterable
    {
        $manager = new CredentialValues(
            self::MANAGER,
            password: 'secret',
        );

        yield 'the environment alone' => [
            new ConnectionValues(),
            new ConnectionValues(
                self::PROD,
                credentials: $manager,
            ),
            self::PROD,
            $manager,
            false,
        ];
        yield 'another server' => [
            new ConnectionValues(self::TEST),
            new ConnectionValues(
                self::PROD,
                credentials: $manager,
            ),
            self::TEST,
            new CredentialValues(),
            true,
        ];
        yield 'another server and no credentials to leave out' => [
            new ConnectionValues(self::TEST),
            new ConnectionValues(self::PROD),
            self::TEST,
            new CredentialValues(),
            false,
        ];
        yield 'the same server' => [
            new ConnectionValues(self::PROD),
            new ConnectionValues(
                self::PROD,
                credentials: $manager,
            ),
            self::PROD,
            $manager,
            false,
        ];
        yield 'an environment that names no server' => [
            new ConnectionValues(self::TEST),
            new ConnectionValues(credentials: $manager),
            self::TEST,
            $manager,
            false,
        ];
        yield 'another DN' => [
            new ConnectionValues(credentials: new CredentialValues(self::AMY)),
            new ConnectionValues(
                self::PROD,
                credentials: $manager,
            ),
            self::PROD,
            new CredentialValues(self::AMY),
            true,
        ];
        yield 'an environment password that names no DN' => [
            new ConnectionValues(credentials: new CredentialValues(self::AMY)),
            new ConnectionValues(
                self::PROD,
                credentials: new CredentialValues(password: 'secret'),
            ),
            self::PROD,
            new CredentialValues(
                self::AMY,
                password: 'secret',
            ),
            false,
        ];
        yield 'a password file over the environment password' => [
            new ConnectionValues(credentials: new CredentialValues(
                self::AMY,
                '/secret',
            )),
            new ConnectionValues(
                self::PROD,
                credentials: $manager,
            ),
            self::PROD,
            new CredentialValues(
                self::AMY,
                '/secret',
            ),
            false,
        ];
        yield 'a password and no DN' => [
            new ConnectionValues(),
            new ConnectionValues(
                self::PROD,
                credentials: new CredentialValues(password: 'secret'),
            ),
            self::PROD,
            new CredentialValues(),
            false,
        ];
    }

    #[DataProvider('invalidOptionsProvider')]
    public function test_it_should_refuse_options_that_do_not_fit_the_server(ConnectionValues $options): void
    {
        $this->expectException(InvalidInputException::class);

        $this->subject->resolve(
            $options,
            new ConnectionValues(),
        );
    }

    /**
     * @return iterable<string, array{ConnectionValues}>
     */
    public static function invalidOptionsProvider(): iterable
    {
        yield 'no server' => [new ConnectionValues()];
        yield 'StartTLS on LDAPS' => [
            new ConnectionValues(
                self::PROD,
                useStartTls: true,
            ),
        ];
        yield 'StartTLS on a socket' => [
            new ConnectionValues(
                'ldapi://%2Frun%2Fldap.sock',
                useStartTls: true,
            ),
        ];
        yield 'a CA file without encryption' => [
            new ConnectionValues(
                'ldap://prod.example.com',
                caFile: '/ca.pem',
            ),
        ];
        yield 'cleartext on an encrypted connection' => [
            new ConnectionValues(
                self::PROD,
                allowCleartext: true,
            ),
        ];
        yield 'a password file without a DN' => [
            new ConnectionValues(
                self::PROD,
                credentials: new CredentialValues(passwordFile: '/secret'),
            ),
        ];
    }
}
