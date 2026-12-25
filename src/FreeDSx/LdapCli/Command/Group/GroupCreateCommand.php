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
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\ExtraAttributes;
use FreeDSx\LdapCli\Entry\Group\GroupCreator;
use FreeDSx\LdapCli\Entry\Group\MemberReader;
use FreeDSx\LdapCli\Entry\Group\NewGroup;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;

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

    private const MEMBER = 'member';

    private const MEMBERS_FILE = 'members-file';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly LayoutOptions $layout,
        private readonly AttributeArguments $arguments,
        private readonly MemberReader $members,
        private readonly GroupCreator $groups,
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
            ->addOption(
                self::MEMBER,
                mode: InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                description: 'Username, attribute as name=value, or full DN of a member',
            )
            ->addOption(
                self::MEMBERS_FILE,
                mode: InputOption::VALUE_REQUIRED,
                description: 'File with one member on each line, or --members-file=- for standard input',
            )
            ->addUsage('developers --description "Development team"')
            ->addUsage('developers --member amy --member bob')
            ->addUsage('developers --members-file members.txt');
        $this->layout->defineBaseDn($this->getDefinition());
        $this->layout->defineGroupsPath($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $entry = $this->entry($input);
        $members = $this->members($input);
        $connection = $this->resolveConnection(
            $input,
            $output,
        );
        $layout = $this->layout->read(
            $input,
            $connection->layout,
        );
        $entry = $entry->under($layout->groupsDn());

        $client = $this->connect($this->readBindPassword(
            $connection,
            $input,
            $output,
        ));
        $added = $this->groups->create(
            $client,
            $entry,
            $members,
            $layout,
        );
        $this->writeCreated(
            $entry->dn(),
            $added,
            $output,
        );

        return Command::SUCCESS;
    }

    /**
     * @return list<EntryReference>
     */
    private function members(InputInterface $input): array
    {
        /** @var list<string> $typed */
        $typed = $input->getOption(self::MEMBER);
        /** @var string|null $file */
        $file = $input->getOption(self::MEMBERS_FILE);

        return $this->members->read(
            $typed,
            $file,
        );
    }

    /**
     * @param list<string> $members
     */
    private function writeCreated(
        string $group,
        array $members,
        OutputInterface $output,
    ): void {
        $lines = ["Created $group"];
        foreach ($members as $member) {
            $lines[] = "Added $member to $group";
        }

        $output->writeln(
            array_map(
                PrintableText::escape(...),
                $lines,
            ),
            OutputInterface::OUTPUT_RAW,
        );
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
