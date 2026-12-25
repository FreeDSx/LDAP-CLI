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

namespace Tests\Unit\FreeDSx\LdapCli\Entry;

use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryKind;
use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\EntryResolver;
use FreeDSx\LdapCli\Exception\AmbiguousEntryException;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use FreeDSx\LdapCli\Exception\UnresolvedEntriesException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

use function array_map;

final class EntryResolverTest extends TestCase
{
    private const AMY = 'uid=amy,ou=staff,dc=example,dc=com';

    private const BOB = 'uid=bob,ou=staff,dc=example,dc=com';

    private const DEVELOPERS = 'cn=developers,ou=groups,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private EntryFinder&MockObject $finder;

    private EntryResolver $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->subject = new EntryResolver($this->finder);
    }

    public function test_it_should_take_the_full_dn_of_a_user_as_it_is(): void
    {
        $this->finder
            ->expects(self::never())
            ->method('find');
        $this->client
            ->expects(self::never())
            ->method(self::anything());

        self::assertSame(
            self::AMY,
            $this->find(self::AMY),
        );
    }

    public function test_it_should_not_need_a_base_dn_for_full_dns(): void
    {
        $this->expectNotToPerformAssertions();

        $this->subject->assertCanFind(
            new DirectoryLayout(),
            EntryReference::parse(
                EntryKind::Group,
                self::DEVELOPERS,
            ),
            EntryReference::parse(
                EntryKind::Member,
                self::AMY,
            ),
        );
    }

    public function test_it_should_need_a_base_dn_to_search(): void
    {
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('There is no base DN to find the member below.');

        $this->subject->assertCanFind(
            new DirectoryLayout(),
            EntryReference::parse(
                EntryKind::Group,
                self::DEVELOPERS,
            ),
            EntryReference::parse(
                EntryKind::Member,
                'amy',
            ),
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
                null,
            )
            ->willReturn([self::AMY]);

        self::assertSame(
            self::AMY,
            $this->find('cn=Amy Lee'),
        );
    }

    public function test_it_should_only_look_for_groups_when_a_group_is_wanted(): void
    {
        $this->finder
            ->method('find')
            ->with(
                $this->client,
                'dc=example,dc=com',
                'cn',
                'developers',
                'groupOfNames',
            )
            ->willReturn([]);
        $this->expectExceptionObject(new EntryNotFoundException(
            'No groupOfNames below dc=example,dc=com has cn=developers, or you cannot read it.',
        ));

        $this->find(
            'developers',
            EntryKind::Group,
        );
    }

    public function test_it_should_return_the_dn_of_a_group_as_the_server_writes_it(): void
    {
        $this->finder
            ->method('findByDn')
            ->willReturn(self::DEVELOPERS);
        $this->client
            ->expects(self::once())
            ->method('compare')
            ->with(
                self::DEVELOPERS,
                'objectClass',
                'groupOfNames',
            )
            ->willReturn(true);

        self::assertSame(
            self::DEVELOPERS,
            $this->find(
                'commonName=developers,ou=groups,dc=example,dc=com',
                EntryKind::Group,
            ),
        );
    }

    public function test_it_should_refuse_the_full_dn_of_something_other_than_a_group(): void
    {
        $this->finder
            ->method('findByDn')
            ->willReturn(self::AMY);
        $this->client
            ->method('compare')
            ->willReturn(false);
        $this->expectExceptionObject(new RuntimeException(self::AMY . ' is not a groupOfNames.'));

        $this->find(
            self::AMY,
            EntryKind::Group,
        );
    }

    public function test_it_should_fail_when_it_cannot_check_that_an_entry_is_a_group(): void
    {
        $this->client
            ->method('compare')
            ->willThrowException(new OperationException(
                'Access denied.',
                ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
            ));
        $this->expectException(SearchFailedException::class);

        $this->find(
            self::DEVELOPERS,
            EntryKind::Group,
        );
    }

    public function test_it_should_fail_when_no_entry_is_found(): void
    {
        $this->finder
            ->method('find')
            ->willReturn([]);
        $this->expectExceptionObject(new EntryNotFoundException(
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
        } catch (AmbiguousEntryException $e) {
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

    public function test_it_should_find_an_entry_once_when_it_is_named_in_several_ways(): void
    {
        $this->finder
            ->method('find')
            ->willReturnMap([
                [
                    $this->client,
                    'dc=example,dc=com',
                    'uid',
                    'amy',
                    null,
                    [self::AMY],
                ],
                [
                    $this->client,
                    'dc=example,dc=com',
                    'uid',
                    'bob',
                    null,
                    [self::BOB],
                ],
            ]);
        $this->finder
            ->method('findByDn')
            ->willReturn('UID=Amy, OU=Staff, dc=example, dc=com');

        self::assertSame(
            [
                self::AMY,
                self::BOB,
            ],
            $this->findAll(
                'amy',
                'bob',
                'userid=amy,ou=staff,dc=example,dc=com',
            ),
        );
    }

    public function test_it_should_name_every_entry_that_cannot_be_used(): void
    {
        $this->finder
            ->method('find')
            ->willReturnOnConsecutiveCalls(
                [],
                [self::AMY],
                [
                    self::AMY,
                    self::BOB,
                ],
                [],
            );
        $this->finder
            ->method('findByDn')
            ->willReturnCallback(static fn(
                LdapClient $client,
                string $dn,
            ): never => throw new EntryNotFoundException("$dn does not exist."));

        try {
            $this->findAll(
                'nobody',
                'amy',
                'sn=Lee',
                self::BOB,
                self::DEVELOPERS,
                'nobody',
            );
            self::fail('Some of the entries were left out.');
        } catch (UnresolvedEntriesException $e) {
            self::assertSame(
                [
                    'No entry below dc=example,dc=com has uid=nobody, or you cannot read it.',
                    'More than one entry was found.',
                    self::BOB . ' does not exist.',
                    self::DEVELOPERS . ' does not exist.',
                ],
                array_map(
                    static fn(RuntimeException $failure): string => $failure->getMessage(),
                    $e->failures,
                ),
            );
        }
    }

    public function test_it_should_stop_at_a_failed_connection(): void
    {
        $this->finder
            ->expects(self::once())
            ->method('findByDn')
            ->willThrowException(new SearchFailedException(
                self::AMY,
                new ConnectionException(),
            ));
        $this->expectException(SearchFailedException::class);

        $this->findAll(
            self::AMY,
            self::BOB,
        );
    }

    private function find(
        string $text,
        EntryKind $kind = EntryKind::User,
    ): string {
        return $this->subject->find(
            $this->client,
            EntryReference::parse(
                $kind,
                $text,
            ),
            new DirectoryLayout('dc=example,dc=com'),
        );
    }

    /**
     * @return list<string>
     */
    private function findAll(string ...$members): array
    {
        $references = [];
        foreach ($members as $member) {
            $references[] = EntryReference::parse(
                EntryKind::Member,
                $member,
            );
        }

        return $this->subject->findAll(
            $this->client,
            $references,
            new DirectoryLayout('dc=example,dc=com'),
        );
    }
}
