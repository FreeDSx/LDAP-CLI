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

namespace FreeDSx\LdapCli\Connection\Settings;

use FreeDSx\LdapCli\Connection\BindCredentials;
use FreeDSx\LdapCli\Connection\ConnectionSettings;
use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function is_dir;
use function is_readable;

/**
 * Turns the options and the environment into checked connection settings.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class SettingsReader
{
    public function __construct(
        private OptionSource $options,
        private EnvironmentSource $environment,
        private ConnectionResolver $resolver,
        private BindPasswordReader $passwords,
    ) {}

    public function defineOptions(InputDefinition $definition): void
    {
        $this->options->define($definition);
    }

    /**
     * @throws InvalidInputException
     */
    public function read(
        InputInterface $input,
        OutputInterface $errorOutput,
    ): ConnectionSettings {
        $options = $this->options->read($input);
        $resolved = $this->resolver->resolve(
            $options,
            $this->environment->read(),
        );
        if ($resolved->note !== null) {
            $errorOutput->writeln($resolved->note);
        }

        $this->assertCaFileIsReadable($resolved->target->caFile);
        $mayCarryPasswords = $resolved->target->isPrivate()
            || $options->allowCleartext;
        if ($resolved->credentials->bindDn !== null && !$mayCarryPasswords) {
            throw new InvalidInputException(
                'The password would be sent unencrypted. Use ldaps://, --starttls or, to send it anyway, --allow-cleartext.',
            );
        }

        return new ConnectionSettings(
            $resolved->target,
            $this->bindCredentials(
                $resolved->credentials,
                $input,
                $errorOutput,
            ),
            $mayCarryPasswords,
        );
    }

    private function bindCredentials(
        CredentialValues $credentials,
        InputInterface $input,
        OutputInterface $errorOutput,
    ): ?BindCredentials {
        if ($credentials->bindDn === null) {
            return null;
        }

        return new BindCredentials(
            $credentials->bindDn,
            $this->passwords->read(
                $credentials,
                $input,
                $errorOutput,
            ),
        );
    }

    private function assertCaFileIsReadable(?string $caFile): void
    {
        if ($caFile === null) {
            return;
        }
        if (is_dir($caFile) || !is_readable($caFile)) {
            throw new InvalidInputException('The CA certificate file cannot be read.');
        }
    }
}
