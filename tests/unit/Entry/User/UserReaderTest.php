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
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\User\UserReader;
use FreeDSx\LdapCli\Entry\User\UserReference;
use FreeDSx\LdapCli\Entry\User\UserStatus;
use FreeDSx\LdapCli\Exception\AmbiguousUserException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class UserReaderTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private EntryFinder&MockObject $finder;

    private UserReader $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->subject = new UserReader($this->finder);
    }

    public function test_it_should_not_search_for_a_full_dn(): void
    {
        $user = UserReference::parse(self::AMY);
        $layout = new DirectoryLayout();
        $this->finder
            ->expects(self::never())
            ->method('find');

        $this->subject->assertCanFind(
            $user,
            $layout,
        );

        self::assertSame(
            self::AMY,
            $this->subject->find(
                $this->client,
                $user,
                $layout,
            ),
        );
    }

    public function test_it_should_need_a_base_dn_to_search(): void
    {
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('There is no base DN to find the user below.');

        $this->subject->assertCanFind(
            UserReference::parse('amy'),
            new DirectoryLayout(),
        );
    }

    public function test_it_should_return_the_only_entry_found(): void
    {
        $this->finder
            ->method('find')
            ->with(
                $this->client,
                'dc=example,dc=com',
                'cn',
                'Amy Lee',
            )
            ->willReturn([self::AMY]);

        self::assertSame(
            self::AMY,
            $this->find('cn=Amy Lee'),
        );
    }

    public function test_it_should_fail_when_no_entry_is_found(): void
    {
        $this->finder
            ->method('find')
            ->willReturn([]);
        $this->expectExceptionObject(new RuntimeException(
            'No entry below dc=example,dc=com has uid=amy, or you cannot read it.',
        ));

        $this->find('amy');
    }

    public function test_it_should_refuse_an_entry_without_a_dn(): void
    {
        $this->finder
            ->method('find')
            ->willReturn(['']);
        $this->expectExceptionObject(new RuntimeException(
            'The server returned an entry without a DN for uid=amy.',
        ));

        $this->find('amy');
    }

    public function test_it_should_not_choose_between_two_entries(): void
    {
        $dns = [
            self::AMY,
            'uid=amy,ou=sales,dc=example,dc=com',
        ];
        $this->finder
            ->method('find')
            ->willReturn($dns);

        try {
            $this->find('amy');
            self::fail('An entry was chosen.');
        } catch (AmbiguousUserException $e) {
            self::assertSame(
                'uid=amy',
                $e->searched,
            );
            self::assertSame(
                $dns,
                $e->dns,
            );
        }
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
            $this->readStatus(),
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
            $this->readStatus(),
        );
    }

    private function find(string $user): string
    {
        return $this->subject->find(
            $this->client,
            UserReference::parse($user),
            new DirectoryLayout('dc=example,dc=com'),
        );
    }

    private function readStatus(): UserStatus
    {
        return $this->subject->status(
            $this->client,
            self::AMY,
        );
    }
}
