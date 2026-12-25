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

use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Command\ServerCommand;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\EntryKind;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\Group\MemberChanger;
use FreeDSx\LdapCli\Entry\Group\MemberReader;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\PrintableText;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function in_array;

/**
 * Changes who is a member of one group.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
abstract class GroupMembersCommand extends ServerCommand
{
    private const GROUP = 'group';

    private const MEMBERS = 'members';

    private const MEMBERS_FILE = 'members-file';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly LayoutOptions $layout,
        private readonly MemberReader $members,
        private readonly EntryResolver $entries,
        protected readonly MemberChanger $changer,
    ) {
        parent::__construct(
            $settings,
            $connector,
        );
    }

    /**
     * Returns the members this made a difference for.
     *
     * @param list<string> $members
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    abstract protected function change(
        LdapClient $client,
        string $group,
        array $members,
    ): array;

    /**
     * Returns what to tell the user about one member.
     */
    abstract protected function describe(
        string $member,
        string $group,
        bool $isChanged,
    ): string;

    protected function configure(): void
    {
        $this
            ->addArgument(
                self::GROUP,
                InputArgument::REQUIRED,
                'Group name, an attribute as name=value, or a full DN',
            )
            ->addArgument(
                self::MEMBERS,
                InputArgument::IS_ARRAY,
                'Usernames, attributes as name=value, or full DNs',
            )
            ->addOption(
                self::MEMBERS_FILE,
                mode: InputOption::VALUE_REQUIRED,
                description: 'File with one member on each line, or --members-file=- for standard input',
            )
            ->addUsage('developers amy bob')
            ->addUsage('developers mail=amy@example.com cn=contractors')
            ->addUsage('developers --members-file members.txt');
        $this->layout->defineBaseDn($this->getDefinition());

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $text */
        $text = $input->getArgument(self::GROUP);
        $group = EntryReference::parse(
            EntryKind::Group,
            $text,
        );
        $members = $this->members($input);
        $connection = $this->resolveConnection(
            $input,
            $output,
        );
        $layout = $this->layout->read(
            $input,
            $connection->layout,
        );
        $this->entries->assertCanFind(
            $layout,
            $group,
            ...$members,
        );

        $client = $this->connect($this->readBindPassword(
            $connection,
            $input,
            $output,
        ));
        $this->changeAll(
            $client,
            $group,
            $members,
            $layout,
            $output,
        );

        return Command::SUCCESS;
    }

    /**
     * @return non-empty-list<EntryReference>
     */
    private function members(InputInterface $input): array
    {
        /** @var list<string> $typed */
        $typed = $input->getArgument(self::MEMBERS);
        /** @var string|null $file */
        $file = $input->getOption(self::MEMBERS_FILE);
        $members = $this->members->read(
            $typed,
            $file,
        );
        if ($members === []) {
            throw new InvalidInputException('No members were given. Name them, or use --members-file.');
        }

        return $members;
    }

    /**
     * @param list<EntryReference> $references
     */
    private function changeAll(
        LdapClient $client,
        EntryReference $reference,
        array $references,
        DirectoryLayout $layout,
        OutputInterface $output,
    ): void {
        $group = $this->entries->find(
            $client,
            $reference,
            $layout,
        );
        $members = $this->entries->findAll(
            $client,
            $references,
            $layout,
        );
        $changed = $this->change(
            $client,
            $group,
            $members,
        );
        foreach ($members as $member) {
            $output->writeln(
                PrintableText::escape($this->describe(
                    $member,
                    $group,
                    in_array(
                        $member,
                        $changed,
                        true,
                    ),
                )),
                OutputInterface::OUTPUT_RAW,
            );
        }
    }
}
