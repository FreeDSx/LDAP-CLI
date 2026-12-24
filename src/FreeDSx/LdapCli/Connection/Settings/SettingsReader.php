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
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Connection\Settings\Source\ConnectionValues;
use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\FileReader;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function in_array;

/**
 * Turns the options, the profile and the environment into checked connection settings.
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
        private ProfileSource $profiles,
        private ConnectionResolver $resolver,
        private BindPasswordReader $passwords,
    ) {}

    public function defineOptions(InputDefinition $definition): void
    {
        $this->options->define($definition);
    }

    /**
     * Checks everything that can be checked before a password is asked for.
     *
     * @throws InvalidInputException
     */
    public function resolve(
        InputInterface $input,
        OutputInterface $errorOutput,
    ): ResolvedConnection {
        $options = $this->options->read($input);
        $environment = $this->environment->read();
        $profile = $this->profiles->read(
            $options,
            $environment,
        );
        $this->showServer(
            $this->resolver->chooseServer(
                $options,
                $profile,
                $environment,
            ),
            $profile->profile,
            $errorOutput,
        );
        $resolved = $this->resolver->resolve(
            $options,
            $profile,
            $environment,
        );
        if ($resolved->note !== null) {
            $errorOutput->writeln($resolved->note);
        }

        $this->assertFilesReadable(
            $resolved,
            $options,
            $profile->profile,
        );
        if ($resolved->credentials->bindDn !== null && !$resolved->mayCarryPasswords) {
            throw new InvalidInputException(
                'The password would be sent unencrypted. Use ldaps://, --starttls or, to send it anyway, --allow-cleartext.',
            );
        }

        return $resolved;
    }

    /**
     * Asks for the password to bind with when it is not saved or given.
     *
     * @throws InvalidInputException
     */
    public function readPassword(
        ResolvedConnection $connection,
        InputInterface $input,
        OutputInterface $errorOutput,
    ): ConnectionSettings {
        return new ConnectionSettings(
            $connection->target,
            $this->bindCredentials(
                $connection->credentials,
                $input,
                $errorOutput,
            ),
        );
    }

    private function showServer(
        ServerUri $server,
        ?string $profile,
        OutputInterface $errorOutput,
    ): void {
        $message = "Using $server->uri";
        $errorOutput->writeln(
            PrintableText::escape($profile === null
                ? $message
                : "$message from the profile \"$profile\""),
            OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_VERBOSE,
        );
    }

    /**
     * Names the profile when a file it saved cannot be read.
     */
    private function assertFilesReadable(
        ResolvedConnection $resolved,
        ConnectionValues $options,
        ?string $profile,
    ): void {
        $typed = [
            $options->server->caFile,
            $options->credentials->passwordFile,
        ];
        $files = [
            'CA certificate file' => $resolved->target->caFile,
            'password file' => $resolved->credentials->passwordFile,
        ];
        foreach ($files as $description => $file) {
            if ($file === null) {
                continue;
            }

            $isTyped = in_array(
                $file,
                $typed,
                true,
            );
            FileReader::assertReadable(
                $file,
                $isTyped
                    ? $description
                    : "$description of the profile \"$profile\"",
            );
        }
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
}
