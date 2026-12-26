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

namespace Tests\Unit\FreeDSx\LdapCli\Command\PasswordPolicy;

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyShowCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\SettingRules;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PasswordPolicyShowCommandTest extends TestCase
{
    private PolicyReader&MockObject $policies;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->policies = $this->createMock(PolicyReader::class);
        $this->tester = new CommandTester(new PasswordPolicyShowCommand(
            new SettingsReader(
                new OptionSource(),
                new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
                new ProfileSource($this->createMock(ProfileStore::class)),
                new ConnectionResolver(),
                new BindPasswordReader($this->createMock(PasswordPromptInterface::class)),
            ),
            new ServerConnector($this->createMock(ClientFactory::class)),
            $this->policies,
            new SettingRules(),
        ));
    }

    public function test_it_should_show_a_policy_as_plain_text_and_point_out_what_does_nothing(): void
    {
        $this->policies
            ->method('read')
            ->willReturn(Entry::fromArray(
                'cn=staff,cn=password policies,cn=shared',
                [
                    'pwdMaxFailure' => '5',
                    'pwdLockout' => 'FALSE',
                    'pwdStorageScheme' => "<info>ssha</info>\n",
                ],
            ));

        $this->tester->execute(
            ['policy' => 'staff'],
            ['capture_stderr_separately' => true],
        );

        self::assertSame(
            "cn=staff,cn=password policies,cn=shared\n"
            . "  Lockout after failures  no\n"
            . "  Failures to lock out    5\n"
            . "  Storage scheme          <info>ssha</info>\\0A\n",
            $this->tester->getDisplay(normalize: true),
        );
        self::assertSame(
            "Note: --max-failures has no effect without pwdLockout.\n",
            $this->tester->getErrorOutput(normalize: true),
        );
    }
}
