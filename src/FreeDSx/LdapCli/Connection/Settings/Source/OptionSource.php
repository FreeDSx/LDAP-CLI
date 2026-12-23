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
    private const URI = 'uri';

    private const BIND_DN = 'bind-dn';

    private const PASSWORD_FILE = 'password-file';

    private const START_TLS = 'starttls';

    private const CA_FILE = 'ca-file';

    private const ALLOW_CLEARTEXT = 'allow-cleartext';

    public function define(InputDefinition $definition): void
    {
        $definition->addOptions([
            new InputOption(
                self::URI,
                mode: InputOption::VALUE_REQUIRED,
                description: 'Server as ldap://, ldaps:// or ldapi://%2Fpath%2Fto%2Fsocket [env: ' . EnvironmentSource::URI . ']',
            ),
            new InputOption(
                self::BIND_DN,
                mode: InputOption::VALUE_REQUIRED,
                description: 'DN to bind as [env: ' . EnvironmentSource::BIND_DN . ']',
            ),
            new InputOption(
                self::PASSWORD_FILE,
                mode: InputOption::VALUE_REQUIRED,
                description: 'File holding the password, asked for otherwise '
                    . '[env: ' . EnvironmentSource::PASSWORD . ', the password itself]',
            ),
            new InputOption(
                self::START_TLS,
                mode: InputOption::VALUE_NONE,
                description: 'Encrypt an ldap:// connection with StartTLS',
            ),
            new InputOption(
                self::CA_FILE,
                mode: InputOption::VALUE_REQUIRED,
                description: 'CA certificate to verify the server with',
            ),
            new InputOption(
                self::ALLOW_CLEARTEXT,
                mode: InputOption::VALUE_NONE,
                description: 'Allow passwords over an unencrypted ldap:// connection',
            ),
        ]);
    }

    /**
     * @throws InvalidInputException
     */
    public function read(InputInterface $input): ConnectionValues
    {
        return new ConnectionValues(
            $this->value(
                $input,
                self::URI,
            ),
            $input->getOption(self::START_TLS) === true,
            $this->value(
                $input,
                self::CA_FILE,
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
            $input->getOption(self::ALLOW_CLEARTEXT) === true,
        );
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
