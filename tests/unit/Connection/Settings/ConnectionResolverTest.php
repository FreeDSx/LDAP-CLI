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
use FreeDSx\LdapCli\Connection\Settings\Source\ServerValues;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConnectionResolverTest extends TestCase
{
    private const PROD = 'ldaps://prod.example.com';

    private const TEST = 'ldaps://test.example.com';

    private const PLAIN = 'ldap://prod.example.com';

    private const MANAGER = 'cn=manager,cn=config';

    private const AMY = 'cn=amy,dc=example,dc=com';

    private const OTHER_SERVER = 'Ignoring the credentials in the environment. They are for another server or profile.';

    private const OTHER_DN = 'Ignoring the password in the environment. FREEDSX_LDAP_BIND_DN names another DN.';

    private const OTHER_PROFILE_DN = 'Ignoring the credentials in the environment. The profile names another DN.';

    private const PROFILE_FILE = 'Ignoring the password in the environment. The profile names a password file.';

    private ConnectionResolver $subject;

    protected function setUp(): void
    {
        $this->subject = new ConnectionResolver();
    }

    #[DataProvider('environmentProvider')]
    #[DataProvider('profileProvider')]
    public function test_it_should_only_use_credentials_with_the_server_and_dn_they_belong_to(
        ConnectionValues $options,
        ConnectionValues $profile,
        ConnectionValues $environment,
        string $expectedUri,
        CredentialValues $expected,
        ?string $expectedNote,
    ): void {
        $resolved = $this->subject->resolve(
            $options,
            $profile,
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
            $expectedNote,
            $resolved->note,
        );
    }

    /**
     * @return iterable<string, array{ConnectionValues, ConnectionValues, ConnectionValues, string, CredentialValues, string|null}>
     */
    public static function environmentProvider(): iterable
    {
        $none = new CredentialValues();
        $amy = new CredentialValues(self::AMY);
        $manager = new CredentialValues(
            self::MANAGER,
            password: 'secret',
        );
        $passwordOnly = new CredentialValues(password: 'secret');
        $passwordFile = new CredentialValues(
            self::AMY,
            '/secret',
        );

        yield 'the environment alone' => [
            self::noServer(),
            self::noServer(),
            self::prod($manager),
            self::PROD,
            $manager,
            null,
        ];
        yield 'another server' => [
            self::test(),
            self::noServer(),
            self::prod($manager),
            self::TEST,
            $none,
            self::OTHER_SERVER,
        ];
        yield 'another server and no credentials to leave out' => [
            self::test(),
            self::noServer(),
            self::prod(),
            self::TEST,
            $none,
            null,
        ];
        yield 'the same server' => [
            self::prod(),
            self::noServer(),
            self::prod($manager),
            self::PROD,
            $manager,
            null,
        ];
        yield 'an environment that names no server' => [
            self::test(),
            self::noServer(),
            self::noServer($manager),
            self::TEST,
            $manager,
            null,
        ];
        yield 'another DN' => [
            self::noServer($amy),
            self::noServer(),
            self::prod($manager),
            self::PROD,
            $amy,
            self::OTHER_DN,
        ];
        yield 'an environment password that names no DN' => [
            self::noServer($amy),
            self::noServer(),
            self::prod($passwordOnly),
            self::PROD,
            new CredentialValues(
                self::AMY,
                password: 'secret',
            ),
            null,
        ];
        yield 'a password file over the environment password' => [
            self::noServer($passwordFile),
            self::noServer(),
            self::prod($manager),
            self::PROD,
            $passwordFile,
            null,
        ];
        yield 'a password and no DN' => [
            self::noServer(),
            self::noServer(),
            self::prod($passwordOnly),
            self::PROD,
            $none,
            null,
        ];
    }

    /**
     * @return iterable<string, array{ConnectionValues, ConnectionValues, ConnectionValues, string, CredentialValues, string|null}>
     */
    public static function profileProvider(): iterable
    {
        $manager = new CredentialValues(self::MANAGER);
        $managerWithFile = new CredentialValues(
            self::MANAGER,
            '/saved',
        );
        $amy = new CredentialValues(self::AMY);
        $amyWithPassword = new CredentialValues(
            self::AMY,
            password: 'secret',
        );
        $passwordOnly = new CredentialValues(password: 'secret');
        $managerWithPassword = new CredentialValues(
            self::MANAGER,
            password: 'secret',
        );
        $production = new ConnectionValues(
            new ServerValues(self::PROD),
            $manager,
            profile: 'production',
        );
        $forStaging = new ConnectionValues(
            credentials: $managerWithPassword,
            profile: 'staging',
        );
        $forProduction = new ConnectionValues(
            credentials: $managerWithPassword,
            profile: 'production',
        );

        yield 'a typed profile other than the one in the environment' => [
            self::noServer(),
            $production,
            $forStaging,
            self::PROD,
            $manager,
            self::OTHER_SERVER,
        ];
        yield 'a typed server and a profile in the environment' => [
            self::test($manager),
            self::noServer(),
            $forStaging,
            self::TEST,
            $manager,
            self::OTHER_SERVER,
        ];
        yield 'the profile in the environment' => [
            self::noServer(),
            $production,
            $forProduction,
            self::PROD,
            $managerWithPassword,
            null,
        ];
        yield 'the profile alone' => [
            self::noServer(),
            self::prod($managerWithFile),
            self::noServer(),
            self::PROD,
            $managerWithFile,
            null,
        ];
        yield 'the profile and an environment with another server' => [
            self::noServer(),
            self::prod($manager),
            self::test($passwordOnly),
            self::PROD,
            $manager,
            self::OTHER_SERVER,
        ];
        yield 'the profile and an environment with another DN' => [
            self::noServer(),
            self::prod($managerWithFile),
            self::noServer($amyWithPassword),
            self::PROD,
            $managerWithFile,
            self::OTHER_PROFILE_DN,
        ];
        yield 'a profile without a password and an environment with another DN' => [
            self::noServer(),
            self::prod($manager),
            self::noServer($amyWithPassword),
            self::PROD,
            $manager,
            self::OTHER_PROFILE_DN,
        ];
        yield 'a profile without a password and an environment with only that' => [
            self::noServer(),
            self::prod($manager),
            self::noServer($passwordOnly),
            self::PROD,
            $managerWithPassword,
            null,
        ];
        yield 'a saved password file over the environment password' => [
            self::noServer(),
            self::prod($managerWithFile),
            self::noServer($passwordOnly),
            self::PROD,
            $managerWithFile,
            self::PROFILE_FILE,
        ];
        yield 'a profile without a DN' => [
            self::noServer(),
            self::prod(),
            self::noServer($amyWithPassword),
            self::PROD,
            $amyWithPassword,
            null,
        ];
        yield 'a typed DN other than the saved one' => [
            self::noServer($amy),
            self::prod($managerWithFile),
            self::noServer(),
            self::PROD,
            $amy,
            null,
        ];
        yield 'a typed DN that is also the saved one' => [
            self::noServer($manager),
            self::prod($managerWithFile),
            self::noServer(),
            self::PROD,
            $managerWithFile,
            null,
        ];
        yield 'a typed password file over the saved one' => [
            self::noServer(new CredentialValues(passwordFile: '/typed')),
            self::prod($managerWithFile),
            self::noServer(),
            self::PROD,
            new CredentialValues(
                self::MANAGER,
                '/typed',
            ),
            null,
        ];
    }

    #[DataProvider('encryptionProvider')]
    public function test_it_should_add_typed_encryption_to_the_profile(
        ServerValues $typed,
        ServerValues $saved,
    ): void {
        $target = $this->subject
            ->resolve(
                new ConnectionValues($typed),
                new ConnectionValues($saved),
                new ConnectionValues(),
            )
            ->target;

        self::assertTrue($target->useStartTls);
        self::assertSame(
            '/ca.pem',
            $target->caFile,
        );
    }

    /**
     * @return iterable<string, array{ServerValues, ServerValues}>
     */
    public static function encryptionProvider(): iterable
    {
        yield 'only saved' => [
            new ServerValues(),
            new ServerValues(
                self::PLAIN,
                true,
                '/ca.pem',
            ),
        ];
        yield 'only typed' => [
            new ServerValues(
                null,
                true,
                '/ca.pem',
            ),
            new ServerValues(self::PLAIN),
        ];
        yield 'a typed CA file over the saved one' => [
            new ServerValues(caFile: '/ca.pem'),
            new ServerValues(
                self::PLAIN,
                true,
                '/saved.pem',
            ),
        ];
    }

    #[DataProvider('invalidOptionsProvider')]
    public function test_it_should_refuse_options_that_do_not_fit_the_server(
        ConnectionValues $options,
        string $message,
    ): void {
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->subject->resolve(
            $options,
            new ConnectionValues(),
            new ConnectionValues(),
        );
    }

    /**
     * @return iterable<string, array{ConnectionValues, string}>
     */
    public static function invalidOptionsProvider(): iterable
    {
        yield 'no server' => [
            self::noServer(),
            'No server was given.',
        ];
        yield 'StartTLS on LDAPS' => [
            new ConnectionValues(new ServerValues(
                self::PROD,
                useStartTls: true,
            )),
            '--starttls',
        ];
        yield 'StartTLS on a socket' => [
            new ConnectionValues(new ServerValues(
                'ldapi://%2Frun%2Fldap.sock',
                useStartTls: true,
            )),
            '--starttls',
        ];
        yield 'a CA file without encryption' => [
            new ConnectionValues(new ServerValues(
                self::PLAIN,
                caFile: '/ca.pem',
            )),
            '--ca-file',
        ];
        yield 'cleartext on an encrypted connection' => [
            new ConnectionValues(
                new ServerValues(self::PROD),
                allowCleartext: true,
            ),
            '--allow-cleartext',
        ];
        yield 'a password file without a DN' => [
            self::prod(new CredentialValues(passwordFile: '/secret')),
            '--password-file',
        ];
    }

    private static function prod(CredentialValues $credentials = new CredentialValues()): ConnectionValues
    {
        return new ConnectionValues(
            new ServerValues(self::PROD),
            $credentials,
        );
    }

    private static function test(CredentialValues $credentials = new CredentialValues()): ConnectionValues
    {
        return new ConnectionValues(
            new ServerValues(self::TEST),
            $credentials,
        );
    }

    private static function noServer(CredentialValues $credentials = new CredentialValues()): ConnectionValues
    {
        return new ConnectionValues(credentials: $credentials);
    }
}
