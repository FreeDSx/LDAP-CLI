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

use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyAssignCommand;
use FreeDSx\LdapCli\Command\PasswordPolicy\PasswordPolicyUnassignCommand;
use FreeDSx\LdapCli\Connection\ClientFactory;
use FreeDSx\LdapCli\Connection\Server\ServerConnector;
use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\ConnectionResolver;
use FreeDSx\LdapCli\Connection\Settings\SettingsReader;
use FreeDSx\LdapCli\Connection\Settings\Source\EnvironmentSource;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Connection\Settings\Source\ProfileSource;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\UnresolvedEntriesException;
use FreeDSx\LdapCli\Output\Confirmation;
use FreeDSx\LdapCli\Output\ConfirmationPromptInterface;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use FreeDSx\LdapCli\Profile\ProfileStore;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PasswordPolicyUsersCommandTest extends TestCase
{
    private const STAFF = 'cn=staff,cn=password policies,cn=shared';

    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private const BOB = 'uid=<info>bob</info>,ou=staff,dc=example,dc=com';

    private const BOTH = [
        'users' => [
            'amy',
            self::BOB,
        ],
        '--base-dn' => 'dc=example,dc=com',
    ];

    private ClientFactory&MockObject $clients;

    private EntryFinder&MockObject $finder;

    private PolicyAssigner&MockObject $assigner;

    private ConfirmationPromptInterface&MockObject $prompt;

    private CommandTester $assign;

    private CommandTester $unassign;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(ClientFactory::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->assigner = $this->createMock(PolicyAssigner::class);
        $this->prompt = $this->createMock(ConfirmationPromptInterface::class);
        $settings = new SettingsReader(
            new OptionSource(),
            new EnvironmentSource([EnvironmentSource::URI => 'ldap://ldap.example.com']),
            new ProfileSource($this->createMock(ProfileStore::class)),
            new ConnectionResolver(),
            new BindPasswordReader($this->createMock(PasswordPromptInterface::class)),
        );
        $this->assign = new CommandTester(new PasswordPolicyAssignCommand(
            $settings,
            new ServerConnector($this->clients),
            new LayoutOptions(),
            new EntryResolver($this->finder),
            $this->assigner,
            new Confirmation($this->prompt),
        ));
        $this->unassign = new CommandTester(new PasswordPolicyUnassignCommand(
            $settings,
            new ServerConnector($this->clients),
            new LayoutOptions(),
            new EntryResolver($this->finder),
            $this->assigner,
            new Confirmation($this->prompt),
        ));
    }

    public function test_it_should_assign_a_policy_once_the_users_are_confirmed(): void
    {
        $this->findUsers();
        $this->answer(true);
        $this->assigner
            ->expects(self::once())
            ->method('assign')
            ->with(
                self::anything(),
                PolicyReference::parse('staff'),
                [
                    self::AMY,
                    self::BOB,
                ],
            )
            ->willReturn($this->yields([
                self::AMY,
                self::BOB,
            ]));

        $this->assign->execute(
            self::BOTH + ['policy' => 'staff'],
            ['capture_stderr_separately' => true],
        );

        self::assertSame(
            <<<'TEXT'
                Password policy: cn=staff,cn=password policies,cn=shared
                Users:
                  uid=amy,ou=staff,dc=example,dc=com
                  uid=<info>bob</info>,ou=staff,dc=example,dc=com

                The policy applies at once.
                TEXT
            . ' Users whose password is too old for it, or who have not logged in for too long, can no longer log in.'
            . "\n\n",
            $this->assign->getErrorOutput(normalize: true),
        );
        self::assertSame(
            'Assigned ' . self::STAFF . ' to ' . self::AMY . "\n"
            . 'Assigned ' . self::STAFF . ' to ' . self::BOB . "\n",
            $this->assign->getDisplay(normalize: true),
        );
    }

    public function test_it_should_assign_nothing_when_the_answer_is_no(): void
    {
        $this->findUsers();
        $this->answer(false);
        $this->assigner
            ->expects(self::never())
            ->method('assign');
        $this->expectExceptionObject(new RuntimeException('Nothing was changed.'));

        $this->assign->execute(self::BOTH + ['policy' => 'staff']);
    }

    public function test_it_should_not_ask_about_something_that_cannot_be_assigned(): void
    {
        $refusal = new RuntimeException('It is not a password policy.');
        $this->findUsers();
        $this->assigner
            ->method('assertCanAssign')
            ->willThrowException($refusal);
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->expects(self::never())
            ->method('confirm');
        $this->expectExceptionObject($refusal);

        $this->assign->execute(self::BOTH + ['policy' => 'staff']);
    }

    public function test_it_should_unassign_nothing_when_the_answer_is_no(): void
    {
        $this->findUsers();
        $this->answer(false);
        $this->assigner
            ->expects(self::never())
            ->method('unassign');
        $this->expectExceptionObject(new RuntimeException('Nothing was changed.'));

        $this->unassign->execute(self::BOTH);
    }

    public function test_it_should_say_whose_policy_was_unassigned_once_confirmed(): void
    {
        $this->findUsers();
        $this->answer(true);
        $this->assigner
            ->expects(self::once())
            ->method('unassign')
            ->with(
                self::anything(),
                [
                    self::AMY,
                    self::BOB,
                ],
            )
            ->willReturn($this->yields([
                self::AMY => true,
                self::BOB => false,
            ]));

        $this->unassign->execute(
            self::BOTH,
            ['capture_stderr_separately' => true],
        );

        self::assertStringStartsWith(
            "Users:\n  " . self::AMY . "\n  " . self::BOB . "\n\nAnother policy applies at once",
            $this->unassign->getErrorOutput(normalize: true),
        );
        self::assertSame(
            'Unassigned the policy of ' . self::AMY . "\n"
            . self::BOB . " has no policy of its own.\n",
            $this->unassign->getDisplay(normalize: true),
        );
    }

    public function test_it_should_say_who_was_changed_before_a_failure(): void
    {
        $this->findUsers();
        $this->assigner
            ->method('assign')
            ->willReturnCallback(function (): Generator {
                yield self::AMY;

                throw new EntryChangeFailedException(
                    self::BOB,
                    'given the policy',
                    new OperationException(),
                    1,
                );
            });

        try {
            $this->assign->execute(self::BOTH + [
                'policy' => 'staff',
                '--yes' => true,
            ]);
            self::fail('No failure was reported.');
        } catch (EntryChangeFailedException) {
            self::assertSame(
                'Assigned ' . self::STAFF . ' to ' . self::AMY . "\n",
                $this->assign->getDisplay(normalize: true),
            );
        }
    }

    public function test_it_should_change_nobody_when_a_user_is_not_found(): void
    {
        $this->finder
            ->method('find')
            ->willReturn([]);
        $this->assigner
            ->expects(self::never())
            ->method('assign');
        $this->expectException(UnresolvedEntriesException::class);

        $this->assign->execute(self::BOTH + [
            'policy' => 'staff',
            '--yes' => true,
        ]);
    }

    /**
     * @param array<string, string|bool|list<string>> $input
     */
    #[DataProvider('invalidProvider')]
    public function test_it_should_refuse_invalid_input_before_connecting(
        array $input,
        string $message,
    ): void {
        $this->clients
            ->expects(self::never())
            ->method('create');
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->assign->execute($input);
    }

    /**
     * @return iterable<string, array{array<string, string|bool|list<string>>, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'a policy that is neither a name nor a DN' => [
            [
                'policy' => 'cn=staff',
                'users' => [self::AMY],
                '--yes' => true,
            ],
            'Give the password policy by name or as a full DN.',
        ];
        yield 'a username without a base DN' => [
            [
                'policy' => 'staff',
                'users' => ['amy'],
                '--yes' => true,
            ],
            'There is no base DN to find the user below.',
        ];
        yield 'an empty user' => [
            [
                'policy' => 'staff',
                'users' => [''],
                '--yes' => true,
            ],
            'The user is empty.',
        ];
        yield 'no one to ask' => [
            [
                'policy' => 'staff',
                'users' => [self::AMY],
            ],
            'Use --yes to go on without asking.',
        ];
    }

    private function findUsers(): void
    {
        $this->finder
            ->method('find')
            ->willReturn([self::AMY]);
        $this->finder
            ->method('findByDn')
            ->willReturnArgument(1);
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

    /**
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $values
     *
     * @return Generator<TKey, TValue>
     */
    private function yields(array $values): Generator
    {
        yield from $values;
    }
}
