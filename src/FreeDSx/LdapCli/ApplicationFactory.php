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

namespace FreeDSx\LdapCli;

use Composer\InstalledVersions;
use FreeDSx\LdapCli\Command\EntryAddCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\LdifEntries;
use FreeDSx\LdapCli\Output\FailureReporter;
use FreeDSx\LdapCli\Password\ConsolePasswordPrompt;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Helper\QuestionHelper;

use function getenv;

/**
 * Builds the console application.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class ApplicationFactory
{
    private const NAME = 'FreeDSx LDAP CLI';

    private const PACKAGE = 'freedsx/ldap-cli';

    public function create(): Application
    {
        $application = new CliApplication(
            new FailureReporter(),
            self::NAME,
            InstalledVersions::getPrettyVersion(self::PACKAGE) ?? 'UNKNOWN',
        );
        $application->setCommandLoader(new FactoryCommandLoader([
            EntryAddCommand::NAME => $this->makeEntryAddCommand(...),
        ]));

        return $application;
    }

    private function makeEntryAddCommand(): EntryAddCommand
    {
        $prompt = new ConsolePasswordPrompt(new QuestionHelper());

        return new EntryAddCommand(
            $this->makeSettingsReader($prompt),
            new ServerConnector(new ClientFactory()),
            new AttributeArguments(),
            new LdifEntries(),
            new NewPasswordReader($prompt),
            new EntryAdder(),
        );
    }

    private function makeSettingsReader(PasswordPromptInterface $prompt): SettingsReader
    {
        return new SettingsReader(
            new OptionSource(),
            new EnvironmentSource(getenv()),
            new ConnectionResolver(),
            new BindPasswordReader($prompt),
        );
    }
}
