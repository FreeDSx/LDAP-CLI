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

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\LdapCli\Entry\User\UserStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class UserStatusTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private LdapClient&MockObject $client;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
    }

    /**
     * @param array<string, string|list<string>> $attributes
     */
    #[DataProvider('statusProvider')]
    public function test_it_should_read_what_keeps_a_user_from_a_normal_login(
        array $attributes,
        UserStatus $expected,
    ): void {
        $this->client
            ->method('read')
            ->willReturn(Entry::fromArray(
                self::AMY,
                $attributes,
            ));

        self::assertEquals(
            $expected,
            $this->read(),
        );
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>>, UserStatus}>
     */
    public static function statusProvider(): iterable
    {
        yield 'nothing' => [
            [],
            new UserStatus(),
        ];
        yield 'a password to change' => [
            ['pwdReset' => 'TRUE'],
            new UserStatus(mustChangePassword: true),
        ];
        yield 'a password that was changed' => [
            ['pwdReset' => 'FALSE'],
            new UserStatus(),
        ];
        yield 'a disabled account' => [
            ['pwdAccountLockedTime' => '000001010000Z'],
            new UserStatus(isDisabled: true),
        ];
        yield 'a disabled account with the time written in another way' => [
            ['pwdAccountLockedTime' => '00000101000000.0Z'],
            new UserStatus(isDisabled: true),
        ];
        yield 'a lockout that ends' => [
            ['pwdAccountLockedTime' => '20261224224427Z'],
            new UserStatus(),
        ];
    }

    public function test_it_should_not_fail_when_the_status_cannot_be_read(): void
    {
        $this->client
            ->method('read')
            ->willThrowException(new ConnectionException());

        self::assertEquals(
            new UserStatus(),
            $this->read(),
        );
    }

    private function read(): UserStatus
    {
        return UserStatus::read(
            $this->client,
            self::AMY,
        );
    }
}
