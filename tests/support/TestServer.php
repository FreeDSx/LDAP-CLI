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

namespace Tests\Support\FreeDSx\LdapCli;

use FreeDSx\Ldap\ClientOptions;
use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\BindException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Server\Configuration\Directory\ConfigDn;
use RuntimeException;
use Symfony\Component\Process\Process;

use function array_map;
use function bin2hex;
use function fclose;
use function glob;
use function mkdir;
use function parse_url;
use function random_bytes;
use function rawurlencode;
use function rmdir;
use function str_contains;
use function stream_socket_get_name;
use function stream_socket_server;
use function sys_get_temp_dir;

use const PHP_BINARY;
use const PHP_URL_PORT;

/**
 * A real server in its own process, on a fresh database.
 */
final class TestServer
{
    public const UNIX = 'unix';

    public const LDAPS = 'ldaps';

    public const TCP = 'ldap';

    public const BASE_DN = 'dc=example,dc=com';

    public const HELP_DESK_DN = 'uid=help,dc=example,dc=com';

    public const ADMINISTRATOR_DN = 'uid=admin,dc=example,dc=com';

    public const MANAGER_DN = ConfigDn::Manager->value;

    public const MANAGER_PASSWORD = 'manager-secret';

    public const CERTIFICATE = __DIR__ . '/../resources/cert/server.crt';

    public const READY = 'ready';

    private const DEFAULT_POLICY_DN = ConfigDn::DefaultPasswordPolicy->value;

    private const SCRIPT = __DIR__ . '/../bin/ldap-server.php';

    private const START_TIMEOUT = 15;

    private const STOP_TIMEOUT = 5;

    private function __construct(
        public readonly string $uri,
        private readonly ClientOptions $clientOptions,
        private readonly string $directory,
        private readonly Process $process,
    ) {}

    public static function start(string $transport): self
    {
        $directory = sys_get_temp_dir() . '/ldap-cli-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $port = $transport === self::UNIX
            ? 0
            : self::freePort();

        $process = new Process(
            [
                PHP_BINARY,
                self::SCRIPT,
                $transport,
                $directory,
                (string) $port,
            ],
            timeout: null,
        );
        $server = new self(
            $transport === self::UNIX
                ? 'ldapi://' . rawurlencode("$directory/ldap.sock")
                : "$transport://127.0.0.1:$port",
            self::clientOptions(
                $transport,
                $directory,
                $port,
            ),
            $directory,
            $process,
        );
        $server->waitUntilReady();

        return $server;
    }

    public function stop(): void
    {
        $this->process->stop(self::STOP_TIMEOUT);
        array_map(
            unlink(...),
            glob("$this->directory/*") ?: [],
        );
        rmdir($this->directory);
    }

    /**
     * Reads the user attributes, or only the ones named, as operational attributes have to be.
     *
     * @param list<string> $attributes
     */
    public function find(
        string $dn,
        array $attributes = [],
    ): ?Entry {
        return $this->manager()->read(
            $dn,
            $attributes,
        );
    }

    public function changeDefaultPolicy(Change ...$changes): void
    {
        $this->manager()->sendAndReceive(Operations::modify(
            self::DEFAULT_POLICY_DN,
            ...$changes,
        ));
    }

    public function acceptsLogin(
        string $dn,
        string $password,
    ): bool {
        try {
            (new LdapClient($this->clientOptions))->bind(
                $dn,
                $password,
            );
        } catch (BindException $e) {
            if ($e->getCode() !== ResultCode::INVALID_CREDENTIALS) {
                throw $e;
            }

            return false;
        }

        return true;
    }

    /**
     * Whether the password policy of a user lets the password be set.
     */
    public function acceptsPassword(
        string $dn,
        string $password,
    ): bool {
        try {
            $this->manager()->sendAndReceive(Operations::modify(
                $dn,
                Change::replace(
                    'userPassword',
                    $password,
                ),
            ));
        } catch (OperationException $e) {
            if ($e->getCode() !== ResultCode::CONSTRAINT_VIOLATION) {
                throw $e;
            }

            return false;
        }

        return true;
    }

    private function manager(): LdapClient
    {
        $client = new LdapClient($this->clientOptions);
        $client->bind(
            self::MANAGER_DN,
            self::MANAGER_PASSWORD,
        );

        return $client;
    }

    private function waitUntilReady(): void
    {
        $this->process->setTimeout(self::START_TIMEOUT);
        $this->process->start();
        $isReady = $this->process->waitUntil(
            static fn(string $type, string $output): bool => str_contains(
                $output,
                self::READY,
            ),
        );
        if (!$isReady) {
            $this->stop();

            throw new RuntimeException(
                "The test server did not start: {$this->process->getOutput()}{$this->process->getErrorOutput()}",
            );
        }

        $this->process->setTimeout(null);
    }

    private static function clientOptions(
        string $transport,
        string $directory,
        int $port,
    ): ClientOptions {
        $options = new ClientOptions();

        return $transport === self::UNIX
            ? $options
                ->setTransport('unix')
                ->setServers(["$directory/ldap.sock"])
            : $options
                ->setServers(['127.0.0.1'])
                ->setPort($port)
                ->setUseSsl($transport === self::LDAPS)
                ->setSslCaCert(self::CERTIFICATE);
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('No free port was found.');
        }

        $port = parse_url(
            'tcp://' . stream_socket_get_name(
                $socket,
                remote: false,
            ),
            PHP_URL_PORT,
        );
        fclose($socket);

        return (int) $port;
    }
}
