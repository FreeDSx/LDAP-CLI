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

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Search\RangeRetrieval;
use FreeDSx\LdapCli\Entry\Group\CurrentMembers;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CurrentMembersTest extends TestCase
{
    private const DEVELOPERS = 'cn=developers,dc=example,dc=com';

    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = 'uid=bob,dc=example,dc=com';

    private const CAT = 'uid=cat,dc=example,dc=com';

    private LdapClient&MockObject $client;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->client
            ->method('range')
            ->willReturn(new RangeRetrieval($this->client));
    }

    #[DataProvider('spellingProvider')]
    public function test_it_should_know_a_member_by_another_spelling_of_the_dn(
        string $stored,
        string $asked,
    ): void {
        $this->answer(['member' => $stored]);

        $members = $this->read();

        self::assertTrue($members->has($asked));
        self::assertFalse($members->has(self::BOB));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function spellingProvider(): iterable
    {
        yield 'asked in another way' => [
            self::AMY,
            'UID=Amy, dc=example, dc=com',
        ];
        yield 'stored in another way' => [
            'UID=Amy, dc=example, dc=com',
            self::AMY,
        ];
    }

    public function test_it_should_read_every_part_of_a_large_group(): void
    {
        $this->answer(
            ['member;range=0-0' => self::AMY],
            ['member;range=1-1' => self::BOB],
            ['member;range=2-*' => self::CAT],
        );

        $members = $this->read();

        self::assertTrue($members->has(self::AMY));
        self::assertTrue($members->has(self::BOB));
        self::assertTrue($members->has(self::CAT));
    }

    public function test_it_should_accept_a_group_without_members(): void
    {
        $this->answer([]);
        $this->client
            ->expects(self::once())
            ->method('compare')
            ->willReturn(false);

        self::assertFalse(
            $this
                ->read()
                ->has(self::AMY),
        );
    }

    public function test_it_should_not_take_members_that_cannot_be_read_for_none(): void
    {
        $this->answer([]);
        $this->client
            ->method('compare')
            ->willThrowException(new OperationException(
                'Access denied.',
                ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
            ));
        $this->expectException(SearchFailedException::class);

        $this->read();
    }

    /**
     * @param array<string, string> ...$parts
     */
    private function answer(array ...$parts): void
    {
        $entries = [];
        foreach ($parts as $part) {
            $entries[] = Entry::fromArray(
                self::DEVELOPERS,
                $part,
            );
        }

        $this->client
            ->method('readOrFail')
            ->willReturnOnConsecutiveCalls(...$entries);
    }

    private function read(): CurrentMembers
    {
        return CurrentMembers::read(
            $this->client,
            self::DEVELOPERS,
        );
    }
}
