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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\PasswordPolicy;

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\Request\ModifyRequest;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

use function count;
use function iterator_to_array;

final class PolicyAssignerTest extends TestCase
{
    private const STAFF = 'cn=staff,cn=password policies,cn=shared';

    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = 'uid=bob,dc=example,dc=com';

    private const CAT = 'uid=cat,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private PolicyReader&MockObject $policies;

    private PolicyAssigner $subject;

    /**
     * @var list<ModifyRequest>
     */
    private array $sent = [];

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->policies = $this->createMock(PolicyReader::class);
        $this->subject = new PolicyAssigner($this->policies);
    }

    public function test_it_should_assign_a_policy_to_each_user(): void
    {
        $this->answerWith();

        $assigned = $this->assign([
            self::AMY,
            self::BOB,
        ]);

        self::assertSame(
            [
                self::AMY,
                self::BOB,
            ],
            iterator_to_array($assigned),
        );
        self::assertEquals(
            [
                $this->assignment(self::AMY),
                $this->assignment(self::BOB),
            ],
            $this->sent,
        );
    }

    public function test_it_should_still_check_the_users_when_a_shared_policy_cannot_be_read(): void
    {
        $this->policies
            ->method('read')
            ->willThrowException(new PolicyAccessException(new OperationException()));
        $this->client
            ->expects(self::exactly(2))
            ->method('read')
            ->willReturn(Entry::fromArray(
                self::AMY,
                ['objectClass' => 'inetOrgPerson'],
            ));

        $this->assertCanAssign([
            self::AMY,
            self::BOB,
        ]);
    }

    public function test_it_should_refuse_something_that_is_not_a_policy(): void
    {
        $refusal = new RuntimeException('It is not a password policy.');
        $this->policies
            ->method('read')
            ->willThrowException($refusal);
        $this->expectExceptionObject($refusal);

        $this->assertCanAssign([self::AMY]);
    }

    #[DataProvider('notUserProvider')]
    public function test_it_should_refuse_an_entry_that_holds_users(string $objectClass): void
    {
        $this->client
            ->method('read')
            ->willReturnMap([
                [
                    self::AMY,
                    ['objectClass'],
                    Entry::fromArray(
                        self::AMY,
                        ['objectClass' => 'inetOrgPerson'],
                    ),
                ],
                [
                    self::BOB,
                    ['objectClass'],
                    Entry::fromArray(
                        self::BOB,
                        ['objectClass' => $objectClass],
                    ),
                ],
            ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(self::BOB . ' is a group or a branch');

        $this->assertCanAssign([
            self::AMY,
            self::BOB,
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notUserProvider(): iterable
    {
        yield 'a group' => ['GROUPOFNAMES'];
        yield 'a group of unique names' => ['groupOfUniqueNames'];
        yield 'a POSIX group' => ['posixGroup'];
        yield 'an organizational unit' => ['organizationalUnit'];
        yield 'an organization' => ['organization'];
        yield 'a domain' => ['domain'];
    }

    public function test_it_should_fail_when_a_user_cannot_be_checked(): void
    {
        $this->client
            ->method('read')
            ->willThrowException(new ConnectionException());
        $this->expectException(SearchFailedException::class);

        $this->assertCanAssign([self::AMY]);
    }

    public function test_it_should_stop_assigning_at_the_first_failure(): void
    {
        $this->answerWith(
            null,
            $this->refusal(ResultCode::INSUFFICIENT_ACCESS_RIGHTS),
        );
        $assigned = $this->assign([
            self::AMY,
            self::BOB,
            self::CAT,
        ]);

        $this->assertStops(
            $assigned,
            [self::AMY],
        );
    }

    public function test_it_should_unassign_the_policy_of_each_user(): void
    {
        $this->answerWith(
            $this->refusal(ResultCode::NO_SUCH_ATTRIBUTE),
            null,
        );

        $unassigned = $this->subject->unassign(
            $this->client,
            [
                self::AMY,
                self::BOB,
            ],
        );

        self::assertSame(
            [
                self::AMY => false,
                self::BOB => true,
            ],
            iterator_to_array($unassigned),
        );
        self::assertEquals(
            [
                Operations::modify(
                    self::AMY,
                    Change::delete('freeDSxPasswordPolicy'),
                ),
                Operations::modify(
                    self::BOB,
                    Change::delete('freeDSxPasswordPolicy'),
                ),
            ],
            $this->sent,
        );
    }

    public function test_it_should_only_count_the_users_it_unassigned_a_policy_of(): void
    {
        $this->answerWith(
            $this->refusal(ResultCode::NO_SUCH_ATTRIBUTE),
            null,
            $this->refusal(ResultCode::INSUFFICIENT_ACCESS_RIGHTS),
        );
        $unassigned = $this->subject->unassign(
            $this->client,
            [
                self::AMY,
                self::BOB,
                self::CAT,
            ],
        );

        $this->assertStops(
            $unassigned,
            [
                false,
                true,
            ],
        );
    }

    public function test_it_should_make_a_policy_the_default(): void
    {
        $this->answerWith();

        $this->makeDefault();

        self::assertEquals(
            [
                Operations::modify(
                    'cn=password,cn=shared',
                    Change::replace(
                        'freeDSxPasswordDefaultPolicy',
                        self::STAFF,
                    ),
                ),
            ],
            $this->sent,
        );
    }

    /**
     * @param class-string<Throwable> $expected
     */
    #[DataProvider('defaultFailureProvider')]
    public function test_it_should_ask_for_the_manager_when_the_default_cannot_be_changed(
        int $code,
        string $expected,
    ): void {
        $this->answerWith($this->refusal($code));
        $this->expectException($expected);

        $this->makeDefault();
    }

    /**
     * @return iterable<string, array{int, class-string<Throwable>}>
     */
    public static function defaultFailureProvider(): iterable
    {
        yield 'access denied' => [
            ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
            PolicyAccessException::class,
        ];
        yield 'a policy that does not exist' => [
            ResultCode::CONSTRAINT_VIOLATION,
            EntryChangeFailedException::class,
        ];
    }

    /**
     * @param Generator<int, string>|Generator<string, bool> $changes
     * @param list<string|bool> $expected
     */
    private function assertStops(
        Generator $changes,
        array $expected,
    ): void {
        $changed = [];

        try {
            foreach ($changes as $change) {
                $changed[] = $change;
            }
            self::fail('No failure was reported.');
        } catch (EntryChangeFailedException $e) {
            self::assertSame(
                1,
                $e->changedBefore,
            );
        }

        self::assertSame(
            $expected,
            $changed,
        );
    }

    /**
     * @param list<string> $users
     */
    private function assertCanAssign(array $users): void
    {
        $this->subject->assertCanAssign(
            $this->client,
            PolicyReference::parse('staff'),
            $users,
        );
    }

    /**
     * @param list<string> $users
     *
     * @return Generator<int, string>
     */
    private function assign(array $users): Generator
    {
        return $this->subject->assign(
            $this->client,
            PolicyReference::parse('staff'),
            $users,
        );
    }

    private function makeDefault(): void
    {
        $this->subject->makeDefault(
            $this->client,
            PolicyReference::parse('staff'),
        );
    }

    private function assignment(string $user): ModifyRequest
    {
        return Operations::modify(
            $user,
            Change::replace(
                'freeDSxPasswordPolicy',
                self::STAFF,
            ),
        );
    }

    private function refusal(int $code): OperationException
    {
        return OperationException::relayed(
            '',
            $code,
        );
    }

    private function answerWith(?Throwable ...$failures): void
    {
        $this->client
            ->method('sendAndReceive')
            ->willReturnCallback(function (ModifyRequest $request) use ($failures): LdapMessageResponse {
                $failure = $failures[count($this->sent)] ?? null;
                $this->sent[] = $request;

                return $failure === null
                    ? $this->createMock(LdapMessageResponse::class)
                    : throw $failure;
            });
    }
}
