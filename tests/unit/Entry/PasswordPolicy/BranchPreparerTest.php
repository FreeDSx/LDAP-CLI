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
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Entry\PasswordPolicy\BranchPreparer;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class BranchPreparerTest extends TestCase
{
    private const BRANCH = 'ou=staff,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private PolicyReader&MockObject $policies;

    private BranchPreparer $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->policies = $this->createMock(PolicyReader::class);
        $this->subject = new BranchPreparer($this->policies);
    }

    public function test_it_should_give_the_branch_a_role(): void
    {
        $this->findBranch(['objectClass' => 'organizationalUnit']);
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(self::equalTo(Operations::modify(
                self::BRANCH,
                Change::add(
                    'administrativeRole',
                    '2.5.23.4',
                ),
            )));

        self::assertTrue($this->prepare());
    }

    public function test_it_should_leave_a_branch_that_has_a_role_alone(): void
    {
        $this->findBranch([
            'objectClass' => 'organizationalUnit',
            'administrativeRole' => '2.5.23.1',
        ]);
        $this->expectNoChange();

        self::assertFalse($this->prepare());
    }

    /**
     * @param array<string, string> $attributes
     * @param list<string> $policies
     */
    #[DataProvider('refusedProvider')]
    public function test_it_should_not_change_a_branch_that_cannot_have_the_policy(
        array $attributes,
        array $policies,
        string $message,
    ): void {
        $this->findBranch($attributes);
        $this->policies
            ->method('ofBranch')
            ->willReturn($policies);
        $this->expectNoChange();
        $this->expectExceptionObject(new RuntimeException($message));

        $this->prepare();
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'a branch with a policy' => [
            ['objectClass' => 'organizationalUnit'],
            ['cn=old,ou=staff,dc=example,dc=com'],
            'ou=staff,dc=example,dc=com already has the password policy cn=old,ou=staff,dc=example,dc=com. '
            . 'Use password-policy:edit to change it.',
        ];
        yield 'a group' => [
            ['objectClass' => 'groupofnames'],
            [],
            'ou=staff,dc=example,dc=com is a group, and its members would not get the policy. '
            . 'Give the branch that the users are under.',
        ];
        yield 'a policy' => [
            ['objectClass' => 'subentry'],
            [],
            'ou=staff,dc=example,dc=com is not a branch, as no users can be under it. '
            . 'Give the branch that the users are under.',
        ];
        yield 'an alias' => [
            ['objectClass' => 'alias'],
            [],
            'ou=staff,dc=example,dc=com is not a branch, as no users can be under it. '
            . 'Give the branch that the users are under.',
        ];
    }

    public function test_it_should_say_when_the_branch_does_not_exist(): void
    {
        $this->client
            ->method('read')
            ->willReturn(null);
        $this->expectNoChange();
        $this->expectExceptionObject(new EntryNotFoundException(
            self::BRANCH . ' does not exist, or you cannot read it.',
        ));

        $this->prepare();
    }

    public function test_it_should_say_when_the_branch_cannot_be_read(): void
    {
        $this->client
            ->method('read')
            ->willThrowException(new ConnectionException());
        $this->expectException(SearchFailedException::class);

        $this->prepare();
    }

    public function test_it_should_say_when_the_role_is_refused(): void
    {
        $this->findBranch(['objectClass' => 'organizationalUnit']);
        $reason = OperationException::relayed(
            '',
            ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
        );
        $this->client
            ->method('sendAndReceive')
            ->willThrowException($reason);

        try {
            $this->prepare();
            self::fail('The refusal was not reported.');
        } catch (EntryChangeFailedException $e) {
            self::assertSame(
                self::BRANCH,
                $e->dn,
            );
            self::assertSame(
                $reason,
                $e->reason,
            );
        }
    }

    /**
     * @param array<string, string> $attributes
     */
    private function findBranch(array $attributes): void
    {
        $this->client
            ->method('read')
            ->willReturn(Entry::fromArray(
                self::BRANCH,
                $attributes,
            ));
    }

    private function expectNoChange(): void
    {
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');
    }

    private function prepare(): bool
    {
        return $this->subject->prepare(
            $this->client,
            self::BRANCH,
        );
    }
}
