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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\User;

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\LdapCli\Entry\User\AccountChanger;
use FreeDSx\LdapCli\Exception\AccountChangeFailedException;
use FreeDSx\LdapCli\Exception\IdentityFailedException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class AccountChangerTest extends TestCase
{
    private const AMY = 'uid=amy,dc=example,dc=com';

    private const LOCKED_OUT = '20261224224427.517166Z';

    private const DISABLED = '000001010000Z';

    private const DISABLED_IN_ANOTHER_WAY = '00000101000000.0Z';

    private const UNLOCK = 'unlock';

    private const DISABLE = 'disable';

    private const ENABLE = 'enable';

    private LdapClient&MockObject $client;

    private AccountChanger $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new AccountChanger();
    }

    /**
     * @param list<string> $lock
     */
    #[DataProvider('changeProvider')]
    public function test_it_should_change_an_account_that_is_in_the_other_state(
        string $action,
        array $lock,
        Change $expected,
    ): void {
        $this->readLock(...$lock);
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(self::equalTo(Operations::modify(
                self::AMY,
                $expected,
            )));

        self::assertTrue($this->change($action));
    }

    /**
     * @return iterable<string, array{string, list<string>, Change}>
     */
    public static function changeProvider(): iterable
    {
        yield 'unlocking removes only the lock that was read' => [
            self::UNLOCK,
            [self::LOCKED_OUT],
            Change::delete(
                'pwdAccountLockedTime',
                self::LOCKED_OUT,
            ),
        ];
        yield 'enabling removes only the value that was read' => [
            self::ENABLE,
            [self::DISABLED_IN_ANOTHER_WAY],
            Change::delete(
                'pwdAccountLockedTime',
                self::DISABLED_IN_ANOTHER_WAY,
            ),
        ];
        yield 'enabling a user who is also locked out' => [
            self::ENABLE,
            [
                self::LOCKED_OUT,
                self::DISABLED,
            ],
            Change::delete(
                'pwdAccountLockedTime',
                self::LOCKED_OUT,
                self::DISABLED,
            ),
        ];
        yield 'enabling when no lock was visible' => [
            self::ENABLE,
            [],
            Change::delete(
                'pwdAccountLockedTime',
                self::DISABLED,
            ),
        ];
        yield 'disabling' => [
            self::DISABLE,
            [],
            Change::replace(
                'pwdAccountLockedTime',
                self::DISABLED,
            ),
        ];
        yield 'disabling a user who is locked out' => [
            self::DISABLE,
            [self::LOCKED_OUT],
            Change::replace(
                'pwdAccountLockedTime',
                self::DISABLED,
            ),
        ];
    }

    #[DataProvider('notVisibleProvider')]
    public function test_it_should_ask_the_server_when_no_lock_is_visible(
        string $action,
        string $value,
    ): void {
        $this->readLock();
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(self::equalTo(Operations::modify(
                self::AMY,
                Change::delete(
                    'pwdAccountLockedTime',
                    $value,
                ),
            )))
            ->willThrowException(new OperationException(
                '',
                ResultCode::NO_SUCH_ATTRIBUTE,
            ));

        self::assertFalse($this->change($action));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notVisibleProvider(): iterable
    {
        yield 'unlocking never names the value of a disabled user' => [
            self::UNLOCK,
            '19700101000000Z',
        ];
        yield 'enabling' => [
            self::ENABLE,
            self::DISABLED,
        ];
    }

    #[DataProvider('disabledProvider')]
    public function test_it_should_send_nothing_when_the_user_is_already_disabled(string ...$lock): void
    {
        $this->readLock(...$lock);
        $this->expectNoChange();

        self::assertFalse($this->change(self::DISABLE));
    }

    #[DataProvider('disabledProvider')]
    public function test_it_should_not_unlock_a_disabled_user(string ...$lock): void
    {
        $this->readLock(...$lock);
        $this->expectNoChange();
        $this->expectExceptionObject(new RuntimeException(
            self::AMY . ' is disabled, not locked by failed logins. Use user:enable.',
        ));

        $this->change(self::UNLOCK);
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function disabledProvider(): iterable
    {
        yield 'disabled' => [self::DISABLED];
        yield 'with the time written in another way' => [self::DISABLED_IN_ANOTHER_WAY];
        yield 'also locked out' => [
            self::LOCKED_OUT,
            self::DISABLED,
        ];
    }

    public function test_it_should_not_enable_a_user_who_is_only_locked_out(): void
    {
        $this->readLock(self::LOCKED_OUT);
        $this->expectNoChange();
        $this->expectExceptionObject(new RuntimeException(
            self::AMY . ' is not disabled, but locked by failed logins. Use user:unlock.',
        ));

        $this->change(self::ENABLE);
    }

    #[DataProvider('ownIdentityProvider')]
    public function test_it_should_not_disable_the_account_that_is_logged_in(string $identity): void
    {
        $this->readLock();
        $this->client
            ->method('whoami')
            ->willReturn($identity);
        $this->expectNoChange();
        $this->expectExceptionObject(new RuntimeException(
            'You are logged in as ' . self::AMY . '. Use another account to disable it.',
        ));

        $this->change(self::DISABLE);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ownIdentityProvider(): iterable
    {
        yield 'the DN written in another way' => ['dn:UID=Amy, dc=example, dc=com'];
        yield 'the prefix in another case' => ['DN:' . self::AMY];
    }

    public function test_it_should_not_disable_an_account_when_the_identity_is_not_a_dn(): void
    {
        $this->readLock();
        $this->client
            ->method('whoami')
            ->willReturn('u:amy');
        $this->expectNoChange();
        $this->expectExceptionObject(new RuntimeException(
            'The server says you are logged in as u:amy, which is not a DN. Nothing was changed.',
        ));

        $this->change(self::DISABLE);
    }

    public function test_it_should_not_disable_an_account_when_it_cannot_tell_who_is_logged_in(): void
    {
        $this->readLock();
        $this->client
            ->method('whoami')
            ->willThrowException(new ConnectionException());
        $this->expectNoChange();
        $this->expectException(IdentityFailedException::class);

        $this->change(self::DISABLE);
    }

    public function test_it_should_say_when_the_user_does_not_exist(): void
    {
        $this->client
            ->method('read')
            ->willReturn(null);
        $this->expectExceptionObject(new RuntimeException(
            self::AMY . ' does not exist, or you cannot read it.',
        ));

        $this->change(self::UNLOCK);
    }

    public function test_it_should_fail_when_the_state_cannot_be_read(): void
    {
        $this->client
            ->method('read')
            ->willThrowException(new ConnectionException());
        $this->expectException(SearchFailedException::class);

        $this->change(self::UNLOCK);
    }

    #[DataProvider('meantimeProvider')]
    public function test_it_should_not_undo_a_change_that_was_made_in_the_meantime(
        string $action,
        string $lock,
        string $outcome,
    ): void {
        $this->readLock($lock);
        $this->client
            ->method('sendAndReceive')
            ->willThrowException(new OperationException(
                '',
                ResultCode::NO_SUCH_ATTRIBUTE,
            ));
        $this->expectExceptionObject(new RuntimeException(
            self::AMY . " was not $outcome, as the account was changed in the meantime. Run the command again.",
        ));

        $this->change($action);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function meantimeProvider(): iterable
    {
        yield 'unlocking' => [
            self::UNLOCK,
            self::LOCKED_OUT,
            'unlocked',
        ];
        yield 'enabling' => [
            self::ENABLE,
            self::DISABLED,
            'enabled',
        ];
    }

    public function test_it_should_fail_without_the_rights_to_change_the_account(): void
    {
        $this->readLock();
        $this->client
            ->method('sendAndReceive')
            ->willThrowException(new OperationException(
                'Access denied.',
                ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
            ));
        $this->expectException(AccountChangeFailedException::class);

        $this->change(self::ENABLE);
    }

    private function readLock(string ...$values): void
    {
        $this->client
            ->method('read')
            ->with(
                self::AMY,
                ['pwdAccountLockedTime'],
            )
            ->willReturn(Entry::fromArray(
                self::AMY,
                $values === []
                    ? []
                    : ['pwdAccountLockedTime' => $values],
            ));
    }

    private function expectNoChange(): void
    {
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');
    }

    private function change(string $action): bool
    {
        return match ($action) {
            self::UNLOCK => $this->subject->unlock(
                $this->client,
                self::AMY,
            ),
            self::ENABLE => $this->subject->enable(
                $this->client,
                self::AMY,
            ),
            default => $this->subject->disable(
                $this->client,
                self::AMY,
            ),
        };
    }
}
