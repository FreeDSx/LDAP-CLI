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

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\Request\AddRequest;
use FreeDSx\Ldap\Operation\Response\AddResponse;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\PasswordPolicy\BranchPreparer;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyCreator;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

final class PolicyCreatorTest extends TestCase
{
    private const BRANCH = 'ou=staff,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private BranchPreparer&MockObject $branches;

    private PolicyCreator $subject;

    private ?Entry $sent = null;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->branches = $this->createMock(BranchPreparer::class);
        $this->subject = new PolicyCreator(
            new EntryAdder(),
            $this->branches,
        );
    }

    public function test_it_should_store_the_policy_among_the_shared_ones(): void
    {
        $this->acceptEntry();
        $this->branches
            ->expects(self::never())
            ->method('prepare');

        $this->create(PolicyReference::named('staff, old'));

        self::assertSame(
            'cn=staff\2c old,cn=password policies,cn=shared',
            $this->sent
                ?->getDn()
                ->toString(),
        );
        self::assertSame(
            [
                'objectClass' => [
                    'freeDSxServerConfig',
                    'pwdPolicy',
                ],
                'cn' => ['staff, old'],
                'pwdAttribute' => ['userPassword'],
                'pwdCheckQuality' => ['1'],
                'pwdLockout' => ['FALSE'],
            ],
            $this->sent->toArray(),
        );
    }

    public function test_it_should_store_the_policy_of_a_branch_for_everything_under_it(): void
    {
        $this->acceptEntry();
        $this->branches
            ->expects(self::once())
            ->method('prepare')
            ->with(
                $this->client,
                self::BRANCH,
            );

        $this->create($this->ofBranch());

        self::assertSame(
            'cn=staff\2c old,ou=staff,dc=example,dc=com',
            $this->sent
                ?->getDn()
                ->toString(),
        );
        self::assertSame(
            [
                'objectClass' => [
                    'subentry',
                    'pwdPolicy',
                ],
                'subtreeSpecification' => ['{ }'],
                'cn' => ['staff, old'],
                'pwdAttribute' => ['userPassword'],
                'pwdCheckQuality' => ['1'],
                'pwdLockout' => ['FALSE'],
            ],
            $this->sent->toArray(),
        );
    }

    /**
     * @param class-string<Throwable> $expected
     */
    #[DataProvider('branchFailureProvider')]
    public function test_it_should_say_whether_the_branch_was_changed_before_a_failure(
        bool $isBranchChanged,
        string $expected,
    ): void {
        $this->branches
            ->method('prepare')
            ->willReturn($isBranchChanged);
        $this->client
            ->method('sendAndReceive')
            ->willThrowException(OperationException::relayed(
                '',
                ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
            ));
        $this->expectException($expected);

        $this->create($this->ofBranch());
    }

    /**
     * @return iterable<string, array{bool, class-string<Throwable>}>
     */
    public static function branchFailureProvider(): iterable
    {
        yield 'changed' => [
            true,
            UnfinishedChangeException::class,
        ];
        yield 'left alone' => [
            false,
            AddFailedException::class,
        ];
    }

    /**
     * @param class-string<Throwable> $expected
     */
    #[DataProvider('failureProvider')]
    public function test_it_should_only_ask_for_the_manager_when_access_is_denied(
        Throwable $reason,
        string $expected,
    ): void {
        $this->client
            ->method('sendAndReceive')
            ->willThrowException($reason);
        $this->expectException($expected);

        $this->create(PolicyReference::named('staff, old'));
    }

    /**
     * @return iterable<string, array{Throwable, class-string<Throwable>}>
     */
    public static function failureProvider(): iterable
    {
        yield 'access denied' => [
            OperationException::relayed(
                '',
                ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
            ),
            PolicyAccessException::class,
        ];
        yield 'a policy that exists' => [
            OperationException::relayed(
                '',
                ResultCode::ENTRY_ALREADY_EXISTS,
            ),
            AddFailedException::class,
        ];
        yield 'a lost connection' => [
            new ConnectionException(),
            AddFailedException::class,
        ];
    }

    private function acceptEntry(): void
    {
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->willReturnCallback(function (AddRequest $request): LdapMessageResponse {
                $this->sent = $request->getEntry();

                return new LdapMessageResponse(
                    1,
                    new AddResponse(ResultCode::SUCCESS),
                );
            });
    }

    private function ofBranch(): PolicyReference
    {
        return PolicyReference::ofBranch(
            'staff, old',
            self::BRANCH,
        );
    }

    private function create(PolicyReference $policy): void
    {
        $this->subject->create(
            $this->client,
            $policy,
            PolicySettings::startingWith([
                'pwdMinLength' => null,
                'pwdMinDelay' => null,
            ]),
        );
    }
}
