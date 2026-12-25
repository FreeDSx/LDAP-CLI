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
use FreeDSx\Ldap\Operation\Request\AddRequest;
use FreeDSx\Ldap\Operation\Response\AddResponse;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryKind;
use FreeDSx\LdapCli\Entry\EntryPlacer;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Entry\Group\GroupCreator;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\UnresolvedEntriesException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class GroupCreatorTest extends TestCase
{
    private const DEVELOPERS = 'cn=developers,ou=groups,dc=example,dc=com';

    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = 'uid=bob,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private EntryFinder&MockObject $finder;

    private GroupCreator $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->subject = new GroupCreator(
            new EntryResolver($this->finder),
            new EntryPlacer(new EntryAdder()),
        );
    }

    /**
     * @param list<string> $members
     * @param list<string> $dns
     * @param array<string, list<string>> $attributes
     */
    #[DataProvider('membersProvider')]
    public function test_it_should_create_a_group_with_its_members_in_one_request(
        array $members,
        array $dns,
        array $attributes,
    ): void {
        $this->finder
            ->method('find')
            ->willReturnOnConsecutiveCalls(
                [self::AMY],
                [self::BOB],
            );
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

        self::assertSame(
            $dns,
            $this->create(...$members),
        );
        self::assertSame(
            self::DEVELOPERS,
            $sent
                ?->getDn()
                ->toString(),
        );
        self::assertSame(
            $attributes,
            $sent->toArray(),
        );
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, array<string, list<string>>}>
     */
    public static function membersProvider(): iterable
    {
        yield 'no members' => [
            [],
            [],
            ['cn' => ['developers']],
        ];
        yield 'members' => [
            [
                'amy',
                'bob',
            ],
            [
                self::AMY,
                self::BOB,
            ],
            [
                'cn' => ['developers'],
                'member' => [
                    self::AMY,
                    self::BOB,
                ],
            ],
        ];
    }

    public function test_it_should_not_create_a_group_when_a_member_is_not_found(): void
    {
        $this->finder
            ->method('find')
            ->willReturnOnConsecutiveCalls(
                [self::AMY],
                [],
            );
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');
        $this->expectException(UnresolvedEntriesException::class);

        $this->create(
            'amy',
            'bob',
        );
    }

    public function test_it_should_say_what_to_do_when_the_location_does_not_exist(): void
    {
        $this->client
            ->method('sendAndReceive')
            ->willThrowException(OperationException::relayed(
                '',
                ResultCode::NO_SUCH_OBJECT,
            ));
        $this->expectExceptionObject(new RuntimeException(
            'ou=groups,dc=example,dc=com does not exist. Create it with entry:create, '
            . 'or choose another location with --groups-path or in the profile.',
        ));

        $this->create();
    }

    /**
     * @return list<string>
     */
    private function create(string ...$members): array
    {
        $references = [];
        foreach ($members as $member) {
            $references[] = EntryReference::parse(
                EntryKind::Member,
                $member,
            );
        }

        return $this->subject->create(
            $this->client,
            new NewEntry(Entry::fromArray(
                self::DEVELOPERS,
                ['cn' => ['developers']],
            )),
            $references,
            new DirectoryLayout(
                'dc=example,dc=com',
                groupsPath: 'ou=groups',
            ),
        );
    }
}
