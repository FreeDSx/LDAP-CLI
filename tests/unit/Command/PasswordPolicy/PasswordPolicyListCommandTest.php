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

use FreeDSx\Ldap\Entry\Dn;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyListCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PasswordPolicyListCommandTest extends TestCase
{
    private PolicyReader&MockObject $policies;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->policies = $this->createMock(PolicyReader::class);
        $this->tester = new CommandTester(new PasswordPolicyListCommand(
            new SettingsReader(
                new OptionSource(),
                new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
                new ProfileSource($this->createMock(ProfileStore::class)),
                new ConnectionResolver(),
                new BindPasswordReader($this->createMock(PasswordPromptInterface::class)),
            ),
            new ServerConnector($this->createMock(ClientFactory::class)),
            $this->policies,
        ));
    }

    #[DataProvider('defaultProvider')]
    public function test_it_should_print_the_names_and_the_default(
        ?Dn $default,
        string $output,
        string $errorOutput,
    ): void {
        $this->policies
            ->method('shared')
            ->willReturn([
                'cn=default,cn=password policies,cn=shared',
                'cn=<info>staff\2c old,cn=password policies,cn=shared',
            ]);
        $this->policies
            ->method('defaultDn')
            ->willReturn($default);

        $this->tester->execute(
            [],
            ['capture_stderr_separately' => true],
        );

        self::assertSame(
            $output,
            $this->tester->getDisplay(normalize: true),
        );
        self::assertSame(
            $errorOutput,
            $this->tester->getErrorOutput(normalize: true),
        );
    }

    /**
     * @return iterable<string, array{Dn|null, string, string}>
     */
    public static function defaultProvider(): iterable
    {
        yield 'a default written in another way' => [
            new Dn('CN=Default, cn=Password Policies,cn=shared'),
            "default (the server default)\n<info>staff, old\n",
            '',
        ];
        yield 'no default' => [
            null,
            "default\n<info>staff, old\n",
            "There is no server default.\n",
        ];
    }

    public function test_it_should_print_the_policies_of_branches_without_access_to_the_shared_ones(): void
    {
        $denied = new PolicyAccessException(new OperationException());
        $this->policies
            ->method('ofBranches')
            ->willReturn(['cn=staff,ou=staff,dc=example,dc=com']);
        $this->policies
            ->method('shared')
            ->willThrowException($denied);

        try {
            $this->tester->execute([]);
            self::fail('The missing access was not reported.');
        } catch (PolicyAccessException $e) {
            self::assertSame(
                $denied,
                $e,
            );
        }

        self::assertSame(
            "cn=staff,ou=staff,dc=example,dc=com\n",
            $this->tester->getDisplay(normalize: true),
        );
    }
}
