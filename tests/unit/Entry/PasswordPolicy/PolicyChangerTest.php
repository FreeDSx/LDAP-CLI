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
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyChanger;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

final class PolicyChangerTest extends TestCase
{
    private const ELSEWHERE = 'cn=staff,ou=policies,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private PolicyChanger $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new PolicyChanger();
    }

    public function test_it_should_send_everything_as_one_change(): void
    {
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(Operations::modify(
                self::ELSEWHERE,
                Change::replace(
                    'pwdMinLength',
                    '14',
                ),
                Change::replace('pwdMaxAge'),
            ));

        $this->change(self::ELSEWHERE);
    }

    /**
     * @param class-string<Throwable> $expected
     */
    #[DataProvider('failureProvider')]
    public function test_it_should_only_ask_for_the_manager_when_access_to_a_shared_policy_is_denied(
        string $policy,
        Throwable $reason,
        string $expected,
    ): void {
        $this->client
            ->method('sendAndReceive')
            ->willThrowException($reason);
        $this->expectException($expected);

        $this->change($policy);
    }

    /**
     * @return iterable<string, array{string, Throwable, class-string<Throwable>}>
     */
    public static function failureProvider(): iterable
    {
        $denied = OperationException::relayed(
            '',
            ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
        );

        yield 'access denied to a shared policy' => [
            'staff',
            $denied,
            PolicyAccessException::class,
        ];
        yield 'access denied to another policy' => [
            self::ELSEWHERE,
            $denied,
            EntryChangeFailedException::class,
        ];
        yield 'a value that is refused' => [
            'staff',
            OperationException::relayed(
                '',
                ResultCode::CONSTRAINT_VIOLATION,
            ),
            EntryChangeFailedException::class,
        ];
        yield 'a lost connection' => [
            'staff',
            new ConnectionException(),
            EntryChangeFailedException::class,
        ];
    }

    private function change(string $policy): void
    {
        $this->subject->change(
            $this->client,
            PolicyReference::parse($policy),
            [
                'pwdMinLength' => '14',
                'pwdMaxAge' => null,
            ],
        );
    }
}
