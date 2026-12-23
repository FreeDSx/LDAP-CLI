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

namespace Tests\Unit\FreeDSx\LdapCli\Connection;

use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use PHPUnit\Framework\TestCase;

final class ClientFactoryTest extends TestCase
{
    private ClientFactory $subject;

    protected function setUp(): void
    {
        $this->subject = new ClientFactory();
    }

    public function test_it_should_verify_the_certificate_of_an_encrypted_host(): void
    {
        $options = $this->subject
            ->create(new ServerTarget(
                ServerUri::parse('ldaps://ldap.example.com:3636'),
                caFile: '/ca.pem',
            ))
            ->getOptions();

        self::assertSame(
            ['ldap.example.com'],
            $options->getServers(),
        );
        self::assertSame(
            3636,
            $options->getPort(),
        );
        self::assertTrue($options->isUseSsl());
        self::assertTrue($options->isSslValidateCert());
        self::assertFalse($options->isSslAllowSelfSigned());
        self::assertSame(
            '/ca.pem',
            $options->getSslCaCert(),
        );
    }

    public function test_it_should_verify_an_ipv6_address_without_its_brackets(): void
    {
        $options = $this->subject
            ->create(new ServerTarget(ServerUri::parse('ldaps://[::1]')))
            ->getOptions();

        self::assertSame(
            ['[::1]'],
            $options->getServers(),
        );
        self::assertSame(
            '::1',
            $options->getSslPeerName(),
        );
    }

    public function test_it_should_use_a_socket_path(): void
    {
        $options = $this->subject
            ->create(new ServerTarget(ServerUri::parse('ldapi://%2Frun%2Fldap.sock')))
            ->getOptions();

        self::assertSame(
            'unix',
            $options->getTransport(),
        );
        self::assertSame(
            ['/run/ldap.sock'],
            $options->getServers(),
        );
    }
}
