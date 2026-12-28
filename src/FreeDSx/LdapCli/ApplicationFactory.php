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
use FreeDSx\LdapCli\Command\EntryCreateCommand;
use FreeDSx\LdapCli\Command\Group\GroupCreateCommand;
use FreeDSx\LdapCli\Command\Group\GroupMembersAddCommand;
use FreeDSx\LdapCli\Command\Group\GroupMembersCommand;
use FreeDSx\LdapCli\Command\Group\GroupMembersRemoveCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyAssignCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyCreateCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyDefaultCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyEditCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyListCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyShowCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyUnassignCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyUsersCommand;
use FreeDSx\LdapCli\Command\Profile\ProfileListCommand;
use FreeDSx\LdapCli\Command\Profile\ProfileRemoveCommand;
use FreeDSx\LdapCli\Command\Profile\ProfileSetCommand;
use FreeDSx\LdapCli\Command\User\UserCreateCommand;
use FreeDSx\LdapCli\Command\User\UserDisableCommand;
use FreeDSx\LdapCli\Command\User\UserEnableCommand;
use FreeDSx\LdapCli\Command\User\UserPasswordCommand;
use FreeDSx\LdapCli\Command\User\UserStateCommand;
use FreeDSx\LdapCli\Command\User\UserUnlockCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\AttributeArguments;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryPlacer;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\Group\GroupCreator;
use FreeDSx\LdapCli\Entry\Group\MemberChanger;
use FreeDSx\LdapCli\Entry\Group\MemberReader;
use FreeDSx\LdapCli\Entry\LdifEntries;
use FreeDSx\LdapCli\Entry\PasswordPolicy\BranchPreparer;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyChanger;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyCreator;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingOptions;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Entry\User\AccountChanger;
use FreeDSx\LdapCli\Entry\User\UserCreator;
use FreeDSx\LdapCli\File\PathTrust;
use FreeDSx\LdapCli\Output\Confirmation;
use FreeDSx\LdapCli\Output\ConsoleConfirmationPrompt;
use FreeDSx\LdapCli\Output\FailureReporter;
use FreeDSx\LdapCli\Password\ConsolePasswordPrompt;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use FreeDSx\LdapCli\Password\PasswordChanger;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileFile;
use FreeDSx\LdapCli\Profile\ProfileFormat;
use FreeDSx\LdapCli\Profile\ProfilePath;
use FreeDSx\LdapCli\Profile\ProfileStore;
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
            EntryCreateCommand::NAME => $this->makeEntryCreateCommand(...),
            GroupCreateCommand::NAME => $this->makeGroupCreateCommand(...),
            GroupMembersAddCommand::NAME => fn(): GroupMembersCommand => $this->makeGroupMembersCommand(
                GroupMembersAddCommand::class,
            ),
            GroupMembersRemoveCommand::NAME => fn(): GroupMembersCommand => $this->makeGroupMembersCommand(
                GroupMembersRemoveCommand::class,
            ),
            PasswordPolicyAssignCommand::NAME => fn(): PasswordPolicyUsersCommand => $this->makePasswordPolicyUsersCommand(
                PasswordPolicyAssignCommand::class,
            ),
            PasswordPolicyCreateCommand::NAME => $this->makePasswordPolicyCreateCommand(...),
            PasswordPolicyDefaultCommand::NAME => $this->makePasswordPolicyDefaultCommand(...),
            PasswordPolicyEditCommand::NAME => fn(): PasswordPolicyEditCommand => new PasswordPolicyEditCommand(
                $this->makeSettingsReader(new ConsolePasswordPrompt(new QuestionHelper())),
                new ServerConnector(new ClientFactory()),
                new SettingOptions(),
                new SettingRules(),
                new PolicyReader(),
                new PolicyChanger(),
            ),
            PasswordPolicyListCommand::NAME => fn(): PasswordPolicyListCommand => new PasswordPolicyListCommand(
                $this->makeSettingsReader(new ConsolePasswordPrompt(new QuestionHelper())),
                new ServerConnector(new ClientFactory()),
                new PolicyReader(),
            ),
            PasswordPolicyShowCommand::NAME => fn(): PasswordPolicyShowCommand => new PasswordPolicyShowCommand(
                $this->makeSettingsReader(new ConsolePasswordPrompt(new QuestionHelper())),
                new ServerConnector(new ClientFactory()),
                new PolicyReader(),
                new SettingRules(),
            ),
            PasswordPolicyUnassignCommand::NAME => fn(): PasswordPolicyUsersCommand => $this->makePasswordPolicyUsersCommand(
                PasswordPolicyUnassignCommand::class,
            ),
            ProfileListCommand::NAME => fn(): ProfileListCommand => new ProfileListCommand(
                $this->makeProfileStore(),
                new ProfileFormat(),
            ),
            ProfileRemoveCommand::NAME => fn(): ProfileRemoveCommand => new ProfileRemoveCommand(
                $this->makeProfileStore(),
            ),
            ProfileSetCommand::NAME => fn(): ProfileSetCommand => new ProfileSetCommand(
                $this->makeProfileStore(),
                new OptionSource(),
                new LayoutOptions(),
                new PathTrust(),
            ),
            UserCreateCommand::NAME => $this->makeUserCreateCommand(...),
            UserDisableCommand::NAME => fn(): UserStateCommand => $this->makeUserStateCommand(UserDisableCommand::class),
            UserEnableCommand::NAME => fn(): UserStateCommand => $this->makeUserStateCommand(UserEnableCommand::class),
            UserPasswordCommand::NAME => $this->makeUserPasswordCommand(...),
            UserUnlockCommand::NAME => fn(): UserStateCommand => $this->makeUserStateCommand(UserUnlockCommand::class),
        ]));

        return $application;
    }

    private function makeEntryCreateCommand(): EntryCreateCommand
    {
        $prompt = new ConsolePasswordPrompt(new QuestionHelper());

        return new EntryCreateCommand(
            $this->makeSettingsReader($prompt),
            new ServerConnector(new ClientFactory()),
            new AttributeArguments(),
            new LdifEntries(),
            new NewPasswordReader($prompt),
            new EntryAdder(),
        );
    }

    private function makeGroupCreateCommand(): GroupCreateCommand
    {
        return new GroupCreateCommand(
            $this->makeSettingsReader(new ConsolePasswordPrompt(new QuestionHelper())),
            new ServerConnector(new ClientFactory()),
            new LayoutOptions(),
            new AttributeArguments(),
            new MemberReader(),
            new GroupCreator(
                new EntryResolver(new EntryFinder()),
                new EntryPlacer(new EntryAdder()),
            ),
        );
    }

    /**
     * @param class-string<GroupMembersCommand> $command
     */
    private function makeGroupMembersCommand(string $command): GroupMembersCommand
    {
        return new $command(
            $this->makeSettingsReader(new ConsolePasswordPrompt(new QuestionHelper())),
            new ServerConnector(new ClientFactory()),
            new LayoutOptions(),
            new MemberReader(),
            new EntryResolver(new EntryFinder()),
            new MemberChanger(),
        );
    }

    private function makePasswordPolicyCreateCommand(): PasswordPolicyCreateCommand
    {
        $questions = new QuestionHelper();

        return new PasswordPolicyCreateCommand(
            $this->makeSettingsReader(new ConsolePasswordPrompt($questions)),
            new ServerConnector(new ClientFactory()),
            new SettingOptions(),
            new SettingRules(),
            new Confirmation(new ConsoleConfirmationPrompt($questions)),
            new PolicyCreator(
                new EntryAdder(),
                new BranchPreparer(new PolicyReader()),
            ),
        );
    }

    private function makePasswordPolicyDefaultCommand(): PasswordPolicyDefaultCommand
    {
        $questions = new QuestionHelper();
        $policies = new PolicyReader();

        return new PasswordPolicyDefaultCommand(
            $this->makeSettingsReader(new ConsolePasswordPrompt($questions)),
            new ServerConnector(new ClientFactory()),
            $policies,
            new PolicyAssigner($policies),
            new Confirmation(new ConsoleConfirmationPrompt($questions)),
        );
    }

    /**
     * @param class-string<PasswordPolicyUsersCommand> $command
     */
    private function makePasswordPolicyUsersCommand(string $command): PasswordPolicyUsersCommand
    {
        $questions = new QuestionHelper();

        return new $command(
            $this->makeSettingsReader(new ConsolePasswordPrompt($questions)),
            new ServerConnector(new ClientFactory()),
            new LayoutOptions(),
            new EntryResolver(new EntryFinder()),
            new PolicyAssigner(new PolicyReader()),
            new Confirmation(new ConsoleConfirmationPrompt($questions)),
        );
    }

    private function makeUserCreateCommand(): UserCreateCommand
    {
        $prompt = new ConsolePasswordPrompt(new QuestionHelper());

        return new UserCreateCommand(
            $this->makeSettingsReader($prompt),
            new ServerConnector(new ClientFactory()),
            new LayoutOptions(),
            new AttributeArguments(),
            new NewPasswordReader($prompt),
            new UserCreator(
                new EntryFinder(),
                new EntryPlacer(new EntryAdder()),
            ),
        );
    }

    private function makeUserPasswordCommand(): UserPasswordCommand
    {
        $prompt = new ConsolePasswordPrompt(new QuestionHelper());

        return new UserPasswordCommand(
            $this->makeSettingsReader($prompt),
            new ServerConnector(new ClientFactory()),
            new LayoutOptions(),
            new EntryResolver(new EntryFinder()),
            new NewPasswordReader($prompt),
            new PasswordChanger(),
        );
    }

    /**
     * @param class-string<UserStateCommand> $command
     */
    private function makeUserStateCommand(string $command): UserStateCommand
    {
        return new $command(
            $this->makeSettingsReader(new ConsolePasswordPrompt(new QuestionHelper())),
            new ServerConnector(new ClientFactory()),
            new LayoutOptions(),
            new EntryResolver(new EntryFinder()),
            new AccountChanger(),
        );
    }

    private function makeProfileStore(): ProfileStore
    {
        $path = new ProfilePath(getenv());

        return new ProfileStore(
            new ProfileFile(
                $path->find(),
                new PathTrust(),
            ),
            new ProfileFormat(),
        );
    }

    private function makeSettingsReader(PasswordPromptInterface $prompt): SettingsReader
    {
        return new SettingsReader(
            new OptionSource(),
            new EnvironmentSource(getenv()),
            new ProfileSource($this->makeProfileStore()),
            new ConnectionResolver(),
            new BindPasswordReader($prompt),
        );
    }
}
