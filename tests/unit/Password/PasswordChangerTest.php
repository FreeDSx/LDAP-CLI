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

namespace Tests\Unit\FreeDSx\LdapCli\Password;

use FreeDSx\Ldap\Control\Control;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\LdapResult;
use FreeDSx\Ldap\Operation\Request\PasswordModifyRequest;
use FreeDSx\Ldap\Operation\Response\PasswordModifyResponse;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\LdapCli\Exception\PasswordChangeFailedException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;
use FreeDSx\LdapCli\Password\PasswordChanger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

final class PasswordChangerTest extends TestCase
{
    private const DN = 'uid=amy,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private PasswordChanger $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new PasswordChanger();
    }

    public function test_it_should_send_a_given_password(): void
    {
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(
                self::callback(
                    static fn(PasswordModifyRequest $request): bool => $request->getUsername() === self::DN
                        && $request->getNewPassword() === 'secret'
                        && $request->getOldPassword() === null,
                ),
                self::callback(
                    static fn(Control $control): bool => $control->getTypeOid() === Control::OID_PWD_POLICY
                        && !$control->getCriticality(),
                ),
            )
            ->willReturn($this->response(null));

        self::assertNull($this->change('secret'));
    }

    public function test_it_should_return_the_password_the_server_chose(): void
    {
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(self::callback(
                static fn(PasswordModifyRequest $request): bool => $request->getNewPassword() === null,
            ))
            ->willReturn($this->response('chosen'));

        self::assertSame(
            'chosen',
            $this->change(null),
        );
    }

    #[DataProvider('missingPasswordProvider')]
    public function test_it_should_ask_for_another_change_when_the_server_does_not_return_its_choice(
        ?string $generated,
    ): void {
        $this->client
            ->method('sendAndReceive')
            ->willReturn($this->response($generated));
        $this->expectExceptionObject(new UnfinishedChangeException(
            'The password of ' . self::DN . ' was changed, but the server did not return the new one. Set another password.',
        ));

        $this->change(null);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function missingPasswordProvider(): iterable
    {
        yield 'none' => [null];
        yield 'an empty one' => [''];
    }

    #[DataProvider('failureProvider')]
    public function test_it_should_keep_whether_the_password_may_have_changed(
        Throwable $failure,
        bool $isUnchanged,
    ): void {
        $this->client
            ->method('sendAndReceive')
            ->willThrowException($failure);

        try {
            $this->change('secret');
            self::fail('The failure was not reported.');
        } catch (PasswordChangeFailedException $e) {
            self::assertSame(
                $isUnchanged,
                $e->isUnchanged(),
            );
        }
    }

    /**
     * @return iterable<string, array{Throwable, bool}>
     */
    public static function failureProvider(): iterable
    {
        yield 'a refusal' => [
            new OperationException(),
            true,
        ];
        yield 'a lost connection' => [
            new ConnectionException(),
            false,
        ];
    }

    private function response(?string $generated): LdapMessageResponse
    {
        return new LdapMessageResponse(
            1,
            new PasswordModifyResponse(
                new LdapResult(0),
                $generated,
            ),
        );
    }

    private function change(?string $password): ?string
    {
        return $this->subject->change(
            $this->client,
            self::DN,
            $password,
        );
    }
}
