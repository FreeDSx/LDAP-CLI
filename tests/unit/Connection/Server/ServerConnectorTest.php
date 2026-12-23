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

use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\Request\AnonBindRequest;
use FreeDSx\LdapCli\Connection\BindCredentials;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\ConnectionSettings;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Exception\ConnectFailedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ServerConnectorTest extends TestCase
{
    private LdapClient&MockObject $client;

    private ServerConnector $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $clients = $this->createMock(ClientFactory::class);
        $clients
            ->method('create')
            ->willReturn($this->client);
        $this->subject = new ServerConnector($clients);
    }

    public function test_it_should_never_send_the_password_when_starttls_fails(): void
    {
        $this->client
            ->method('startTls')
            ->willThrowException(new ConnectionException());
        $this->client
            ->expects(self::never())
            ->method('bind');
        $this->client
            ->expects(self::once())
            ->method('close');

        $this->expectException(ConnectFailedException::class);

        $this->subject->connect($this->settings(new BindCredentials(
            'cn=amy,dc=example,dc=com',
            'secret',
        )));
    }

    public function test_it_should_bind_anonymously_without_credentials(): void
    {
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(self::isInstanceOf(AnonBindRequest::class));

        $this->subject->connect($this->settings());
    }

    private function settings(?BindCredentials $credentials = null): ConnectionSettings
    {
        return new ConnectionSettings(
            new ServerTarget(
                ServerUri::parse('ldap://ldap.example.com'),
                useStartTls: true,
            ),
            $credentials,
        );
    }
}
