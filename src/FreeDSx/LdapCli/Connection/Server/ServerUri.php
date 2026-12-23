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

namespace FreeDSx\LdapCli\Connection\Server;

use FreeDSx\LdapCli\Exception\InvalidInputException;

use function preg_match;
use function rawurldecode;
use function str_contains;
use function str_starts_with;
use function strtolower;

/**
 * The address of one server, by host and port or by unix socket path.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ServerUri
{
    private const HOST_PATTERN = '~^(ldaps?)://(\[[0-9a-f:.]+\]|[^\x00-\x20\x7f/?#@,:\[\]%]+)(?::(\d{1,5}))?/?$~iD';

    private const SOCKET_PATTERN = '~^ldapi://([^\x00-\x20\x7f/?#]+)/?$~iD';

    private const LDAP_PORT = 389;

    private const LDAPS_PORT = 636;

    private const MAX_PORT = 65535;

    private function __construct(
        public string $uri,
        public string $address,
        public int $port,
        public bool $isSsl,
        public bool $isSocket,
    ) {}

    /**
     * @throws InvalidInputException
     */
    public static function parse(string $uri): self
    {
        if (preg_match(self::SOCKET_PATTERN, $uri, $matches) === 1) {
            return self::forSocket(
                $uri,
                rawurldecode($matches[1]),
            );
        }
        if (preg_match(self::HOST_PATTERN, $uri, $matches) !== 1) {
            throw new InvalidInputException(
                'The server URI is not valid. Write it as ldap://host, ldaps://host or ldapi://%2Fpath%2Fto%2Fsocket, '
                . 'with an optional port after the host and nothing else.',
            );
        }

        $isSsl = strtolower($matches[1]) === 'ldaps';
        $port = isset($matches[3])
            ? (int) $matches[3]
            : ($isSsl ? self::LDAPS_PORT : self::LDAP_PORT);
        if ($port < 1 || $port > self::MAX_PORT) {
            throw new InvalidInputException('The port of the server URI is not valid.');
        }

        return new self(
            $uri,
            $matches[2],
            $port,
            isSsl: $isSsl,
            isSocket: false,
        );
    }

    /**
     * @throws InvalidInputException
     */
    private static function forSocket(
        string $uri,
        string $path,
    ): self {
        if (!str_starts_with($path, '/') || str_contains($path, "\0")) {
            throw new InvalidInputException(
                'Write the socket as an absolute path with each slash encoded, as in ldapi://%2Frun%2Fldap.sock.',
            );
        }

        return new self(
            $uri,
            $path,
            0,
            isSsl: false,
            isSocket: true,
        );
    }
}
