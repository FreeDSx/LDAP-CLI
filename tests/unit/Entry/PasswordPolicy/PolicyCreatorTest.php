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

use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\Request\AddRequest;
use FreeDSx\Ldap\Operation\Response\AddResponse;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyCreator;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Entry\PasswordPolicy\Setting\PolicySettings;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

final class PolicyCreatorTest extends TestCase
{
    private LdapClient&MockObject $client;

    private PolicyCreator $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new PolicyCreator(new EntryAdder());
    }

    public function test_it_should_store_the_policy_among_the_shared_ones(): void
    {
        $sent = null;
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->willReturnCallback(static function (AddRequest $request) use (&$sent): LdapMessageResponse {
                $sent = $request->getEntry();

                return new LdapMessageResponse(
                    1,
                    new AddResponse(ResultCode::SUCCESS),
                );
            });

        $this->create();

        self::assertSame(
            'cn=staff\2c old,cn=password policies,cn=shared',
            $sent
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
            $sent->toArray(),
        );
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

        $this->create();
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

    private function create(): void
    {
        $this->subject->create(
            $this->client,
            PolicyReference::named('staff, old'),
            PolicySettings::startingWith([
                'pwdMinLength' => null,
                'pwdMinDelay' => null,
            ]),
        );
    }
}
