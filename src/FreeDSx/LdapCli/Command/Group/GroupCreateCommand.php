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

namespace FreeDSx\LdapCli\Command\Group;

use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Entry\EntryPlacer;
use FreeDSx\LdapCli\Entry\ExtraAttributes;
use FreeDSx\LdapCli\Entry\Group\NewGroup;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Creates one group.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Create a group',
)]
class GroupCreateCommand extends ServerCommand
{
    public const NAME = 'group:create';

    private const GROUP = 'name';

    private const ATTRIBUTES = 'attributes';

    private const DESCRIPTION = 'description';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly LayoutOptions $layout,
        private readonly AttributeArguments $arguments,
        private readonly EntryPlacer $entries,
    ) {
        parent::__construct(
            $settings,
            $connector,
        );
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                self::GROUP,
                InputArgument::REQUIRED,
                'Name of the group, which becomes the cn',
            )
            ->addArgument(
                self::ATTRIBUTES,
                InputArgument::IS_ARRAY,
                'More attributes as name=value, repeating the name for each value',
            )
            ->addOption(
                self::DESCRIPTION,
                mode: InputOption::VALUE_REQUIRED,
                description: 'What the group is for',
            )
            ->addUsage('developers --description "Development team"');
        $this->layout->defineBaseDn($this->getDefinition());
        $this->layout->defineGroupsPath($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $entry = $this->entry($input);
        $connection = $this->resolveConnection(
            $input,
            $output,
        );
        $groupsDn = $this->layout
            ->read(
                $input,
                $connection->layout,
            )
            ->groupsDn();
        $entry = $entry->under($groupsDn);

        $client = $this->connect($this->readBindPassword(
            $connection,
            $input,
            $output,
        ));
        $this->entries->add(
            $client,
            $entry,
            $groupsDn,
            LayoutOptions::GROUPS_PATH,
        );
        $output->writeln(
            sprintf(
                'Created %s',
                PrintableText::escape($entry->dn()),
            ),
            OutputInterface::OUTPUT_RAW,
        );

        return Command::SUCCESS;
    }

    private function entry(InputInterface $input): NewEntry
    {
        /** @var string $name */
        $name = $input->getArgument(self::GROUP);
        /** @var string|null $description */
        $description = $input->getOption(self::DESCRIPTION);
        /** @var list<string> $attributes */
        $attributes = $input->getArgument(self::ATTRIBUTES);
        $group = new NewGroup(
            $name,
            $description,
            new ExtraAttributes($attributes),
        );

        return $this->arguments->toEntry(
            $group->rdn(),
            $group->toArguments(),
        );
    }
}
