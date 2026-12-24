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
use FreeDSx\LdapCli\Profile\ProfileStore;

use function sprintf;

/**
 * Reads the profile that was named, or the default one when no server was given.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ProfileSource
{
    private const DEFAULT = 'default';

    public function __construct(private ProfileStore $profiles) {}

    /**
     * @throws InvalidInputException
     */
    public function read(
        ConnectionValues $options,
        ConnectionValues $environment,
    ): ConnectionValues {
        if ($options->server->uri !== null && $options->profile !== null) {
            throw new InvalidInputException('Give either --uri or --profile.');
        }
        if ($options->server->uri !== null) {
            return new ConnectionValues();
        }
        if ($options->profile !== null) {
            return $this->profile($options->profile);
        }

        if ($environment->server->uri !== null && $environment->profile !== null) {
            throw new InvalidInputException(sprintf(
                'Set either %s or %s, or choose the server with --uri or --profile.',
                EnvironmentSource::URI,
                EnvironmentSource::PROFILE,
            ));
        }
        if ($environment->server->uri !== null) {
            return new ConnectionValues();
        }
        if ($environment->profile === null && !$this->profiles->has(self::DEFAULT)) {
            return new ConnectionValues();
        }

        return $this->profile($environment->profile ?? self::DEFAULT);
    }

    private function profile(string $name): ConnectionValues
    {
        $profile = $this->profiles->get($name);

        return new ConnectionValues(
            new ServerValues(
                $profile->target->server->uri,
                $profile->target->useStartTls,
                $profile->target->caFile,
            ),
            new CredentialValues(
                $profile->bindDn,
                $profile->passwordFile,
            ),
            profile: $name,
            layout: $profile->layout,
        );
    }
}
