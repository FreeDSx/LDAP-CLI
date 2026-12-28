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

use FreeDSx\Ldap\LdapServer;
use FreeDSx\Ldap\Server\AccessControl\Preset\RulePresets;
use FreeDSx\Ldap\Server\AccessControl\Subject\Subject;
use FreeDSx\Ldap\Server\Config\DatabaseConfig;
use FreeDSx\Ldap\Server\Config\InitialSettings;
use FreeDSx\Ldap\Server\Config\NetworkConfig;
use FreeDSx\Ldap\Server\Config\Stored\AccessSettings;
use FreeDSx\Ldap\Server\PasswordPolicy\PasswordPolicy;
use FreeDSx\Ldap\ServerOptions;
use Tests\Support\FreeDSx\LdapCli\TestServer;

require __DIR__ . '/../../vendor/autoload.php';

/** @var list<string> $argv */
[, $transport, $directory, $port] = $argv;

$certificates = __DIR__ . '/../resources/cert';
$network = (new NetworkConfig())->setIp('127.0.0.1');
if ($transport === TestServer::UNIX) {
    $network
        ->setTransport('unix')
        ->setUnixSocket("$directory/ldap.sock");
} else {
    $network
        ->setPort((int) $port)
        ->setSslCert("$certificates/server.crt")
        ->setSslCertKey("$certificates/server.key")
        ->setUseSsl($transport === TestServer::LDAPS);
}

$options = new ServerOptions(
    databaseConfig: DatabaseConfig::forSqlite(
        "$directory/ldap.sqlite",
        [TestServer::BASE_DN],
    ),
    networkConfig: $network,
    initialSettings: (new InitialSettings())
        ->setManagerPassword('{BCRYPT}' . password_hash(
            TestServer::MANAGER_PASSWORD,
            PASSWORD_BCRYPT,
        ))
        ->setPasswordPolicy(new PasswordPolicy())
        ->setAccess(new AccessSettings(administrators: [TestServer::ADMINISTRATOR_DN])),
);
$options->setAclRules($options->getAclRules()->with(RulePresets::accountUnlock(Subject::dn(TestServer::HELP_DESK_DN))));
$options->setOnServerReady(static function (): void {
    echo TestServer::READY . PHP_EOL;
});

(new LdapServer($options))->run();
