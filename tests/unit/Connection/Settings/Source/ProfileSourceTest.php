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

namespace Tests\Unit\FreeDSx\LdapCli\Connection\Settings\Source;

use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Connection\Settings\Source\ConnectionValues;
use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ServerValues;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ProfileSourceTest extends TestCase
{
    private const URI = 'ldap://ldap.example.com';

    private ProfileStore&MockObject $profiles;

    private ProfileSource $subject;

    protected function setUp(): void
    {
        $this->profiles = $this->createMock(ProfileStore::class);
        $this->profiles
            ->method('get')
            ->willReturnCallback(static fn(string $name): Profile => new Profile(
                $name,
                new ServerTarget(
                    ServerUri::parse(self::URI),
                    true,
                    '/ca.pem',
                ),
                'cn=manager,cn=config',
                '/secret',
                new DirectoryLayout('dc=example,dc=com'),
            ));
        $this->subject = new ProfileSource($this->profiles);
    }

    #[DataProvider('chosenProvider')]
    public function test_it_should_read_the_chosen_profile(
        ConnectionValues $options,
        ConnectionValues $environment,
        string $expected,
    ): void {
        $this->profiles
            ->method('has')
            ->willReturn($expected === 'default');

        self::assertEquals(
            new ConnectionValues(
                new ServerValues(
                    self::URI,
                    true,
                    '/ca.pem',
                ),
                new CredentialValues(
                    'cn=manager,cn=config',
                    '/secret',
                ),
                profile: $expected,
                layout: new DirectoryLayout('dc=example,dc=com'),
            ),
            $this->subject->read(
                $options,
                $environment,
            ),
        );
    }

    /**
     * @return iterable<string, array{ConnectionValues, ConnectionValues, string}>
     */
    public static function chosenProvider(): iterable
    {
        $server = new ConnectionValues(new ServerValues('ldaps://other.example.com'));
        $production = new ConnectionValues(profile: 'production');
        $staging = new ConnectionValues(profile: 'staging');

        yield 'the default' => [
            new ConnectionValues(),
            new ConnectionValues(),
            'default',
        ];
        yield 'from the environment' => [
            new ConnectionValues(),
            $production,
            'production',
        ];
        yield 'typed over a profile in the environment' => [
            $staging,
            $production,
            'staging',
        ];
        yield 'typed over a server in the environment' => [
            $staging,
            $server,
            'staging',
        ];
        yield 'typed over both in the environment' => [
            $staging,
            new ConnectionValues(
                new ServerValues(self::URI),
                profile: 'production',
            ),
            'staging',
        ];
    }

    #[DataProvider('serverProvider')]
    public function test_it_should_not_read_the_profiles_when_a_server_was_given(
        ConnectionValues $options,
        ConnectionValues $environment,
    ): void {
        $this->profiles
            ->expects(self::never())
            ->method(self::anything());

        self::assertEquals(
            new ConnectionValues(),
            $this->subject->read(
                $options,
                $environment,
            ),
        );
    }

    /**
     * @return iterable<string, array{ConnectionValues, ConnectionValues}>
     */
    public static function serverProvider(): iterable
    {
        $server = new ConnectionValues(new ServerValues(self::URI));

        yield 'typed' => [
            $server,
            new ConnectionValues(profile: 'production'),
        ];
        yield 'typed over both in the environment' => [
            $server,
            new ConnectionValues(
                new ServerValues(self::URI),
                profile: 'production',
            ),
        ];
        yield 'from the environment' => [
            new ConnectionValues(),
            $server,
        ];
    }

    public function test_it_should_read_nothing_when_there_is_no_default(): void
    {
        self::assertEquals(
            new ConnectionValues(),
            $this->subject->read(
                new ConnectionValues(),
                new ConnectionValues(),
            ),
        );
    }

    #[DataProvider('ambiguousProvider')]
    public function test_it_should_refuse_both_a_server_and_a_profile(
        ConnectionValues $options,
        ConnectionValues $environment,
        string $message,
    ): void {
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->subject->read(
            $options,
            $environment,
        );
    }

    /**
     * @return iterable<string, array{ConnectionValues, ConnectionValues, string}>
     */
    public static function ambiguousProvider(): iterable
    {
        $both = new ConnectionValues(
            new ServerValues(self::URI),
            profile: 'staging',
        );

        yield 'typed' => [
            $both,
            new ConnectionValues(),
            'Give either --uri or --profile.',
        ];
        yield 'from the environment' => [
            new ConnectionValues(),
            $both,
            'Set either FREEDSX_LDAP_URI or FREEDSX_LDAP_PROFILE',
        ];
    }
}
