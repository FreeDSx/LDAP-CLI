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
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyDefaultCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Output\Confirmation;
use FreeDSx\LdapCli\Output\ConfirmationPromptInterface;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PasswordPolicyDefaultCommandTest extends TestCase
{
    private const STAFF = 'cn=staff,cn=password policies,cn=shared';

    private ClientFactory&MockObject $clients;

    private PolicyReader&MockObject $policies;

    private PolicyAssigner&MockObject $assigner;

    private ConfirmationPromptInterface&MockObject $prompt;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->policies = $this->createMock(PolicyReader::class);
        $this->assigner = $this->createMock(PolicyAssigner::class);
        $this->prompt = $this->createMock(ConfirmationPromptInterface::class);
        $this->tester = new CommandTester(new PasswordPolicyDefaultCommand(
            new SettingsReader(
                new OptionSource(),
                new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
                new ProfileSource($this->createMock(ProfileStore::class)),
                new ConnectionResolver(),
                new BindPasswordReader($this->createMock(PasswordPromptInterface::class)),
            ),
            new ServerConnector($this->clients),
            $this->policies,
            $this->assigner,
            new Confirmation($this->prompt),
        ));
    }

    #[DataProvider('beforeProvider')]
    public function test_it_should_make_a_policy_the_default_once_confirmed(
        ?Dn $before,
        string $current,
        string $expected,
    ): void {
        $this->policies
            ->method('defaultDn')
            ->willReturn($before);
        $this->answer(true);
        $this->assigner
            ->expects(self::once())
            ->method('makeDefault')
            ->with(
                self::anything(),
                PolicyReference::parse('staff'),
            );

        $this->tester->execute(
            ['policy' => 'staff'],
            ['capture_stderr_separately' => true],
        );

        self::assertStringStartsWith(
            'Password policy: ' . self::STAFF . "\nCurrent default: $current\n\n",
            $this->tester->getErrorOutput(normalize: true),
        );
        self::assertSame(
            "$expected\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    /**
     * @return iterable<string, array{Dn|null, string, string}>
     */
    public static function beforeProvider(): iterable
    {
        yield 'another default' => [
            new Dn('cn=<info>old,cn=password policies,cn=shared'),
            'cn=<info>old,cn=password policies,cn=shared',
            'Made ' . self::STAFF . ' the default instead of cn=<info>old,cn=password policies,cn=shared',
        ];
        yield 'no default' => [
            null,
            'none',
            'Made ' . self::STAFF . ' the default',
        ];
    }

    public function test_it_should_keep_the_default_when_the_answer_is_no(): void
    {
        $this->answer(false);
        $this->assigner
            ->expects(self::never())
            ->method('makeDefault');
        $this->expectExceptionObject(new RuntimeException('Nothing was changed.'));

        $this->tester->execute(['policy' => 'staff']);
    }

    public function test_it_should_change_nothing_when_the_policy_is_already_the_default(): void
    {
        $this->policies
            ->method('defaultDn')
            ->willReturn(new Dn('CN=Staff, cn=Password Policies,cn=shared'));
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->expects(self::never())
            ->method('confirm');
        $this->assigner
            ->expects(self::never())
            ->method('makeDefault');

        $this->tester->execute(['policy' => 'staff']);

        self::assertSame(
            self::STAFF . " is already the default.\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    /**
     * @param array<string, string|bool> $input
     */
    #[DataProvider('invalidProvider')]
    public function test_it_should_refuse_invalid_input_before_connecting(array $input): void
    {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectException(InvalidInputException::class);

        $this->tester->execute($input);
    }

    /**
     * @return iterable<string, array{array<string, string|bool>}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'a policy that is neither a name nor a DN' => [
            [
                'policy' => 'cn=staff',
                '--yes' => true,
            ],
        ];
        yield 'no one to ask' => [['policy' => 'staff']];
    }

    private function answer(bool $isConfirmed): void
    {
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->expects(self::once())
            ->method('confirm')
            ->willReturn($isConfirmed);
    }
}
