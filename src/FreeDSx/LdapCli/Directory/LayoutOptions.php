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
    public const USERS_PATH = 'users-path';

    public const GROUPS_PATH = 'groups-path';

    private const BASE_DN = 'base-dn';

    public function defineAll(InputDefinition $definition): void
    {
        $this->defineBaseDn($definition);
        $this->defineUsersPath($definition);
        $this->defineGroupsPath($definition);
    }

    public function defineBaseDn(InputDefinition $definition): void
    {
        $definition->addOption(new InputOption(
            self::BASE_DN,
            mode: InputOption::VALUE_REQUIRED,
            description: 'DN that all of your entries are under',
        ));
    }

    public function defineUsersPath(InputDefinition $definition): void
    {
        $definition->addOption(new InputOption(
            self::USERS_PATH,
            mode: InputOption::VALUE_REQUIRED,
            description: 'Where users are, relative to the base DN, such as ou=staff',
        ));
    }

    public function defineGroupsPath(InputDefinition $definition): void
    {
        $definition->addOption(new InputOption(
            self::GROUPS_PATH,
            mode: InputOption::VALUE_REQUIRED,
            description: 'Where groups are, relative to the base DN, such as ou=groups',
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
        return new DirectoryLayout(
            $this->option(
                $input,
                self::BASE_DN,
                $saved->baseDn,
            ),
            $this->option(
                $input,
                self::USERS_PATH,
                $saved->usersPath,
            ),
            $this->option(
                $input,
                self::GROUPS_PATH,
                $saved->groupsPath,
            ),
        );
    }

    private function option(
        InputInterface $input,
        string $name,
        ?string $saved,
    ): ?string {
        if (!$input->hasOption($name)) {
            return null;
        }
        /** @var string|null $typed */
        $typed = $input->getOption($name);

        return $typed ?? $saved;
    }
}
