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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\Group;

use FreeDSx\Ldap\Entry\Change;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Search\RangeRetrieval;
use FreeDSx\LdapCli\Entry\Group\MemberChanger;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MemberChangerTest extends TestCase
{
    private const DEVELOPERS = 'cn=developers,dc=example,dc=com';

    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = 'uid=bob,dc=example,dc=com';

    private const CAT = 'uid=cat,dc=example,dc=com';

    private const EVERYONE = [
        self::AMY,
        self::BOB,
        self::CAT,
    ];

    private LdapClient&MockObject $client;

    private MemberChanger $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->client
            ->method('range')
            ->willReturn(new RangeRetrieval($this->client));
        $this->subject = new MemberChanger();
    }

    public function test_it_should_add_those_who_are_not_a_member_in_one_change(): void
    {
        $this->memberIs(self::BOB);
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(self::equalTo(Operations::modify(
                self::DEVELOPERS,
                Change::add(
                    'member',
                    self::AMY,
                    self::CAT,
                ),
            )));

        self::assertSame(
            [
                self::AMY,
                self::CAT,
            ],
            $this->add(self::EVERYONE),
        );
    }

    public function test_it_should_remove_those_who_are_a_member_in_one_change(): void
    {
        $this->memberIs(self::BOB);
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(self::equalTo(Operations::modify(
                self::DEVELOPERS,
                Change::delete(
                    'member',
                    self::BOB,
                ),
            )));

        self::assertSame(
            [self::BOB],
            $this->remove(self::EVERYONE),
        );
    }

    public function test_it_should_not_send_a_change_that_adds_no_one(): void
    {
        $this->memberIs(self::BOB);
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');

        self::assertSame(
            [],
            $this->add([self::BOB]),
        );
    }

    public function test_it_should_not_send_a_change_that_removes_no_one(): void
    {
        $this->memberIs(self::BOB);
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');

        self::assertSame(
            [],
            $this->remove([self::AMY]),
        );
    }

    public function test_it_should_refuse_to_add_a_group_to_itself(): void
    {
        $this->client
            ->expects(self::never())
            ->method(self::anything());
        $this->expectExceptionObject(new RuntimeException(
            self::DEVELOPERS . ' cannot be a member of itself. Nothing was changed.',
        ));

        $this->add([
            self::AMY,
            'CN=Developers, dc=example, dc=com',
        ]);
    }

    public function test_it_should_remove_a_group_from_itself(): void
    {
        $this->memberIs(self::DEVELOPERS);
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive');

        self::assertSame(
            [self::DEVELOPERS],
            $this->remove([self::DEVELOPERS]),
        );
    }

    public function test_it_should_not_change_a_group_whose_members_cannot_be_checked(): void
    {
        $this->client
            ->method('readOrFail')
            ->willThrowException(new ConnectionException());
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');
        $this->expectException(SearchFailedException::class);

        $this->add([self::AMY]);
    }

    public function test_it_should_fail_when_the_change_does(): void
    {
        $this->memberIs(self::BOB);
        $reason = new ConnectionException();
        $this->client
            ->method('sendAndReceive')
            ->willThrowException($reason);

        try {
            $this->add([self::AMY]);
            self::fail('The failure was not reported.');
        } catch (EntryChangeFailedException $e) {
            self::assertEquals(
                new EntryChangeFailedException(
                    self::DEVELOPERS,
                    'changed',
                    $reason,
                ),
                $e,
            );
        }
    }

    private function memberIs(string $member): void
    {
        $this->client
            ->method('readOrFail')
            ->willReturn(Entry::fromArray(
                self::DEVELOPERS,
                ['member' => $member],
            ));
    }

    /**
     * @param list<string> $members
     *
     * @return list<string>
     */
    private function add(array $members): array
    {
        return $this->subject->add(
            $this->client,
            self::DEVELOPERS,
            $members,
        );
    }

    /**
     * @param list<string> $members
     *
     * @return list<string>
     */
    private function remove(array $members): array
    {
        return $this->subject->remove(
            $this->client,
            self::DEVELOPERS,
            $members,
        );
    }
}
