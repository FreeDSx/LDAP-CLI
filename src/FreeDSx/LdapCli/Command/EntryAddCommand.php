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

namespace FreeDSx\LdapCli\Command;

use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\LdifEntries;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Output\ErrorOutput;
use FreeDSx\LdapCli\Output\PrintableText;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_string;
use function sprintf;

/**
 * Adds one entry from arguments, or many from LDIF.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Add entries from arguments or LDIF',
)]
class EntryAddCommand extends ServerCommand
{
    public const NAME = 'entry:add';

    private const DN = 'dn';

    private const ATTRIBUTES = 'attributes';

    private const LDIF = 'ldif';

    private const STANDARD_INPUT = '-';

    public function __construct(
        SettingsReader $settings,
        ServerConnector $connector,
        private readonly AttributeArguments $arguments,
        private readonly LdifEntries $ldif,
        private readonly NewPasswordReader $passwords,
        private readonly EntryAdder $adder,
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
                self::DN,
                InputArgument::OPTIONAL,
                'DN of the entry to add',
            )
            ->addArgument(
                self::ATTRIBUTES,
                InputArgument::IS_ARRAY,
                'Attributes as name=value, repeating the name for each value, or userPassword alone to be asked for it',
            )
            ->addOption(
                self::LDIF,
                mode: InputOption::VALUE_REQUIRED,
                description: 'LDIF file to add instead, or --ldif=- for standard input',
            )
            ->addUsage('--uri ldaps://ldap.example.com ou=people,dc=example,dc=com objectClass=organizationalUnit')
            ->addUsage('--uri ldaps://ldap.example.com --ldif people.ldif');

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $entries = $this->entries($input);
        $settings = $this->readSettings(
            $input,
            $output,
        );
        if (!$settings->mayCarryPasswords) {
            $this->assertNoPasswords($entries);
        }
        $this->askForMissingPasswords(
            $entries,
            $input,
            $output,
        );

        $added = $this->adder->add(
            $this->connect($settings),
            $entries,
        );
        foreach ($added as $entry) {
            $output->writeln(
                sprintf(
                    'Added %s',
                    PrintableText::escape($entry->dn()),
                ),
                OutputInterface::OUTPUT_RAW,
            );
        }

        return Command::SUCCESS;
    }

    /**
     * @return non-empty-list<NewEntry>
     */
    private function entries(InputInterface $input): array
    {
        $dn = $input->getArgument(self::DN);
        $ldif = $input->getOption(self::LDIF);
        if (is_string($dn) === is_string($ldif)) {
            throw new InvalidInputException('Give either a DN with its attributes or --ldif.');
        }
        if (is_string($ldif)) {
            return $this->ldif->fromFile(
                $ldif === self::STANDARD_INPUT
                    ? 'php://stdin'
                    : $ldif,
            );
        }

        /** @var list<string> $attributes */
        $attributes = $input->getArgument(self::ATTRIBUTES);

        return [
            $this->arguments->toEntry(
                (string) $dn,
                $attributes,
            ),
        ];
    }

    /**
     * @param list<NewEntry> $entries
     */
    private function assertNoPasswords(array $entries): void
    {
        foreach ($entries as $entry) {
            if ($entry->hasPassword()) {
                throw new InvalidInputException(
                    'The entry has a password, which would be sent unencrypted. '
                    . 'Use ldaps://, --starttls or, to send it anyway, --allow-cleartext.',
                );
            }
        }
    }

    /**
     * @param list<NewEntry> $entries
     */
    private function askForMissingPasswords(
        array $entries,
        InputInterface $input,
        OutputInterface $output,
    ): void {
        foreach ($entries as $entry) {
            foreach ($entry->missingPasswords() as $attribute) {
                $attribute->add($this->passwords->read(
                    $entry->dn(),
                    $input,
                    ErrorOutput::of($output),
                ));
            }
        }
    }
}
