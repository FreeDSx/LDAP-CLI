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

namespace FreeDSx\LdapCli\Directory;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Defines the options for where entries are kept and reads what was typed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class LayoutOptions
{
    private const BASE_DN = 'base-dn';

    private const USERS_PATH = 'users-path';

    public function define(InputDefinition $definition): void
    {
        $this->defineBaseDn($definition);
        $definition->addOption(new InputOption(
            self::USERS_PATH,
            mode: InputOption::VALUE_REQUIRED,
            description: 'Where users are, relative to the base DN, such as ou=staff',
        ));
    }

    public function defineBaseDn(InputDefinition $definition): void
    {
        $definition->addOption(new InputOption(
            self::BASE_DN,
            mode: InputOption::VALUE_REQUIRED,
            description: 'DN that all of your entries are under',
        ));
    }

    /**
     * Fills in what was not typed from what was saved, for the options that were defined.
     *
     * @throws InvalidInputException
     */
    public function read(
        InputInterface $input,
        DirectoryLayout $saved = new DirectoryLayout(),
    ): DirectoryLayout {
        /** @var string|null $baseDn */
        $baseDn = $input->getOption(self::BASE_DN);
        $baseDn ??= $saved->baseDn;
        if (!$input->hasOption(self::USERS_PATH)) {
            return new DirectoryLayout($baseDn);
        }
        /** @var string|null $usersPath */
        $usersPath = $input->getOption(self::USERS_PATH);

        return new DirectoryLayout(
            $baseDn,
            $usersPath ?? $saved->usersPath,
        );
    }
}
