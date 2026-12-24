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

namespace FreeDSx\LdapCli\Command;

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Connection\ConnectionSettings;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\ResolvedConnection;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Exception\ConnectFailedException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Output\ErrorOutput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A command that talks to a running server.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
abstract class ServerCommand extends Command
{
    public function __construct(
        private readonly SettingsReader $settings,
        private readonly ServerConnector $connector,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->settings->defineOptions($this->getDefinition());
    }

    /**
     * @throws InvalidInputException
     */
    protected function resolveConnection(
        InputInterface $input,
        OutputInterface $output,
    ): ResolvedConnection {
        return $this->settings->resolve(
            $input,
            ErrorOutput::of($output),
        );
    }

    /**
     * @throws InvalidInputException
     */
    protected function readBindPassword(
        ResolvedConnection $connection,
        InputInterface $input,
        OutputInterface $output,
    ): ConnectionSettings {
        return $this->settings->readPassword(
            $connection,
            $input,
            ErrorOutput::of($output),
        );
    }

    /**
     * @throws InvalidInputException
     */
    protected function assertMayCarryPasswords(ResolvedConnection $connection): void
    {
        if ($connection->mayCarryPasswords) {
            return;
        }

        throw new InvalidInputException(
            'The new password would be sent unencrypted. '
            . 'Use ldaps://, --starttls or, to send it anyway, --allow-cleartext.',
        );
    }

    /**
     * @throws ConnectFailedException
     */
    protected function connect(ConnectionSettings $settings): LdapClient
    {
        return $this->connector->connect($settings);
    }
}
