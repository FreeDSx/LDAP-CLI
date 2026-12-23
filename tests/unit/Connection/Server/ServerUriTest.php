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

namespace Tests\Unit\FreeDSx\LdapCli\Connection\Server;

use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServerUriTest extends TestCase
{
    #[DataProvider('hostProvider')]
    public function test_it_should_parse_a_host(
        string $uri,
        string $address,
        int $port,
        bool $isSsl,
    ): void {
        $subject = ServerUri::parse($uri);

        self::assertSame(
            [
                $address,
                $port,
                $isSsl,
                false,
            ],
            [
                $subject->address,
                $subject->port,
                $subject->isSsl,
                $subject->isSocket,
            ],
        );
    }

    /**
     * @return iterable<string, array{string, string, int, bool}>
     */
    public static function hostProvider(): iterable
    {
        yield 'ldap' => [
            'ldap://ldap.example.com',
            'ldap.example.com',
            389,
            false,
        ];
        yield 'ldaps with a trailing slash' => [
            'LDAPS://ldap.example.com/',
            'ldap.example.com',
            636,
            true,
        ];
        yield 'a port' => [
            'ldap://127.0.0.1:3389',
            '127.0.0.1',
            3389,
            false,
        ];
        yield 'IPv6' => [
            'ldaps://[::1]:3636',
            '[::1]',
            3636,
            true,
        ];
    }

    public function test_it_should_parse_a_socket_path(): void
    {
        $subject = ServerUri::parse('ldapi://%2Frun%2Fldap.sock');

        self::assertTrue($subject->isSocket);
        self::assertSame(
            '/run/ldap.sock',
            $subject->address,
        );
    }

    #[DataProvider('invalidUriProvider')]
    public function test_it_should_refuse_anything_but_one_server(string $uri): void
    {
        $this->expectException(InvalidInputException::class);

        ServerUri::parse($uri);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUriProvider(): iterable
    {
        yield 'no scheme' => ['ldap.example.com'];
        yield 'another scheme' => ['https://ldap.example.com'];
        yield 'no host' => ['ldap:///'];
        yield 'user info' => ['ldap://user@ldap.example.com'];
        yield 'user info that looks like a host' => ['ldap://ldap.example.com:x@other.example.com/'];
        yield 'a DN' => ['ldap://ldap.example.com/dc=example,dc=com'];
        yield 'a query' => ['ldap://ldap.example.com?cn'];
        yield 'a fragment' => ['ldap://ldap.example.com/#cn'];
        yield 'two hosts' => ['ldap://one.example.com,two.example.com'];
        yield 'two URIs' => ['ldap://one.example.com ldap://two.example.com'];
        yield 'a line break' => ["ldap://ldap.example.com\n"];
        yield 'port zero' => ['ldap://ldap.example.com:0'];
        yield 'a port out of range' => ['ldap://ldap.example.com:65536'];
        yield 'a socket path that is not encoded' => ['ldapi:///run/ldap.sock'];
        yield 'a relative socket path' => ['ldapi://ldap.sock'];
        yield 'a null byte in the socket path' => ['ldapi://%2Frun%00'];
    }
}
