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

namespace FreeDSx\LdapCli\Connection\Settings\Source;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

use function is_string;
use function sprintf;

/**
 * Defines the connection options and reads what was typed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class OptionSource
{
    private const PROFILE = 'profile';

    private const URI = 'uri';

    private const BIND_DN = 'bind-dn';

    private const PASSWORD_FILE = 'password-file';

    private const START_TLS = 'starttls';

    private const CA_FILE = 'ca-file';

    private const ALLOW_CLEARTEXT = 'allow-cleartext';

    private const DESCRIPTIONS = [
        self::URI => 'Server as ldap://, ldaps:// or ldapi://%2Fpath%2Fto%2Fsocket',
        self::BIND_DN => 'DN to bind as',
        self::PASSWORD_FILE => 'File holding the password, asked for otherwise',
        self::CA_FILE => 'CA certificate to verify the server with',
    ];

    private const ENVIRONMENT = [
        self::URI => ' [env: ' . EnvironmentSource::URI . ']',
        self::BIND_DN => ' [env: ' . EnvironmentSource::BIND_DN . ']',
        self::PASSWORD_FILE => ' [env: ' . EnvironmentSource::PASSWORD . ', the password itself]',
    ];

    public function define(InputDefinition $definition): void
    {
        $definition->addOptions([
            new InputOption(
                self::PROFILE,
                mode: InputOption::VALUE_REQUIRED,
                description: 'Saved profile to use instead of --uri, "default" if neither is given '
                    . '[env: ' . EnvironmentSource::PROFILE . ']',
            ),
            ...$this->savedOptions(self::ENVIRONMENT),
            new InputOption(
                self::ALLOW_CLEARTEXT,
                mode: InputOption::VALUE_NONE,
                description: 'Allow passwords over an unencrypted ldap:// connection',
            ),
        ]);
    }

    /**
     * Defines only what a profile can save, which never comes from the environment.
     */
    public function defineForProfile(InputDefinition $definition): void
    {
        $definition->addOptions($this->savedOptions());
    }

    /**
     * @throws InvalidInputException
     */
    public function read(InputInterface $input): ConnectionValues
    {
        return new ConnectionValues(
            new ServerValues(
                $this->value(
                    $input,
                    self::URI,
                ),
                $input->getOption(self::START_TLS) === true,
                $this->value(
                    $input,
                    self::CA_FILE,
                ),
            ),
            new CredentialValues(
                $this->value(
                    $input,
                    self::BIND_DN,
                ),
                $this->value(
                    $input,
                    self::PASSWORD_FILE,
                ),
            ),
            $input->hasOption(self::ALLOW_CLEARTEXT)
                && $input->getOption(self::ALLOW_CLEARTEXT) === true,
            $input->hasOption(self::PROFILE)
                ? $this->value(
                    $input,
                    self::PROFILE,
                )
                : null,
        );
    }

    /**
     * @param array<string, string> $environment
     *
     * @return list<InputOption>
     */
    private function savedOptions(array $environment = []): array
    {
        $options = [];
        foreach (self::DESCRIPTIONS as $name => $description) {
            $options[] = new InputOption(
                $name,
                mode: InputOption::VALUE_REQUIRED,
                description: $description . ($environment[$name] ?? ''),
            );
        }
        $options[] = new InputOption(
            self::START_TLS,
            mode: InputOption::VALUE_NONE,
            description: 'Encrypt an ldap:// connection with StartTLS',
        );

        return $options;
    }

    private function value(
        InputInterface $input,
        string $option,
    ): ?string {
        $value = $input->getOption($option);
        if ($value === '') {
            throw new InvalidInputException(sprintf(
                'The --%s option needs a value.',
                $option,
            ));
        }

        return is_string($value)
            ? $value
            : null;
    }
}
