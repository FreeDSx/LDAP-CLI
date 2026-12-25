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

namespace Tests\Integration\FreeDSx\LdapCli;

use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Support\FreeDSx\LdapCli\CliProcess;
use Tests\Support\FreeDSx\LdapCli\TestServer;

use const PHP_OS_FAMILY;

final class EncryptedConnectionTest extends TestCase
{
    private TestServer $server;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The server does not run on Windows.');
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->server->stop();
        }
    }

    /**
     * @param list<string> $options
     */
    #[DataProvider('encryptionProvider')]
    public function test_it_should_create_over_an_encrypted_connection_only_when_the_certificate_is_trusted(
        string $transport,
        array $options,
        string $untrustedMessage,
    ): void {
        $this->server = TestServer::start($transport);

        $untrusted = $this->create($options);
        $isCreatedUntrusted = $this->server->find(TestServer::BASE_DN) !== null;
        $trusted = $this->create([
            ...$options,
            '--ca-file',
            TestServer::CERTIFICATE,
        ]);

        self::assertSame(
            1,
            $untrusted->getExitCode(),
        );
        self::assertStringContainsString(
            $untrustedMessage,
            $untrusted->getErrorOutput(),
        );
        self::assertFalse($isCreatedUntrusted);
        self::assertSame(
            '',
            $trusted->getErrorOutput(),
        );
        self::assertNotNull($this->server->find(TestServer::BASE_DN));
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function encryptionProvider(): iterable
    {
        yield 'LDAPS' => [
            TestServer::LDAPS,
            [],
            'Check the certificate of the server, its host name and --ca-file.',
        ];
        yield 'StartTLS' => [
            TestServer::TCP,
            ['--starttls'],
            'certificate verify failed',
        ];
    }

    /**
     * @param list<string> $options
     */
    private function create(array $options): Process
    {
        return CliProcess::run(
            [
                'entry:create',
                TestServer::BASE_DN,
                'objectClass=domain',
                ...$options,
            ],
            [
                EnvironmentSource::URI => $this->server->uri,
                EnvironmentSource::BIND_DN => TestServer::MANAGER_DN,
                EnvironmentSource::PASSWORD => TestServer::MANAGER_PASSWORD,
            ],
        );
    }
}
