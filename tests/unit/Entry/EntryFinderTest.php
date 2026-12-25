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

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\LdapUrl;
use FreeDSx\Ldap\Operation\LdapResult;
use FreeDSx\Ldap\Operation\Request\SearchRequest;
use FreeDSx\Ldap\Operation\Response\SearchResponse;
use FreeDSx\Ldap\Operation\Response\SearchResultEntry;
use FreeDSx\Ldap\Operation\Response\SearchResultReference;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\Ldap\Search\Filter\FilterInterface;
use FreeDSx\Ldap\Search\Filters;
use FreeDSx\Ldap\Search\Result\EntryResult;
use FreeDSx\Ldap\Search\Result\ReferralResult;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\IncompleteSearchException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

final class EntryFinderTest extends TestCase
{
    private const AMY = 'uid=amy,dc=example,dc=com';

    private const BOB = 'uid=bob,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private EntryFinder $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new EntryFinder();
    }

    #[DataProvider('filterProvider')]
    public function test_it_should_search_below_the_base_dn_for_a_limited_number_of_dns(
        ?string $objectClass,
        FilterInterface $filter,
    ): void {
        $request = null;
        $this->client
            ->method('sendAndReceive')
            ->willReturnCallback(static function (SearchRequest $sent) use (&$request): LdapMessageResponse {
                $request = $sent;

                return new LdapMessageResponse(
                    1,
                    new SearchResponse(new LdapResult(ResultCode::SUCCESS)),
                );
            });

        $this->find($objectClass);

        self::assertEquals(
            Operations::search(
                $filter,
                '1.1',
            )
                ->base('dc=example,dc=com')
                ->sizeLimit(EntryFinder::LIMIT),
            $request?->useEntryHandler(null),
        );
    }

    /**
     * @return iterable<string, array{string|null, FilterInterface}>
     */
    public static function filterProvider(): iterable
    {
        $amy = Filters::equal(
            'uid',
            'amy',
        );

        yield 'any entry' => [
            null,
            $amy,
        ];
        yield 'entries of one object class' => [
            'groupOfNames',
            Filters::and(
                Filters::equal(
                    'objectClass',
                    'groupOfNames',
                ),
                $amy,
            ),
        ];
    }

    /**
     * @param list<string> $dns
     */
    #[DataProvider('foundProvider')]
    public function test_it_should_return_the_entries_found(array $dns): void
    {
        $this->answer(
            $dns,
            new SearchResponse(new LdapResult(ResultCode::SUCCESS)),
        );

        self::assertSame(
            $dns,
            $this->find(),
        );
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function foundProvider(): iterable
    {
        yield 'none' => [[]];
        yield 'one' => [[self::AMY]];
        yield 'several' => [
            [
                self::AMY,
                self::BOB,
            ],
        ];
    }

    public function test_it_should_return_what_it_received_when_there_are_more_than_the_limit(): void
    {
        $dns = [
            self::AMY,
            self::BOB,
        ];
        $this->answer(
            $dns,
            self::refusal(ResultCode::SIZE_LIMIT_EXCEEDED),
        );

        self::assertSame(
            $dns,
            $this->find(),
        );
    }

    public function test_it_should_not_take_one_entry_for_the_only_one_when_the_server_left_some_out(): void
    {
        $this->answer(
            [self::AMY],
            self::refusal(ResultCode::SIZE_LIMIT_EXCEEDED),
        );
        $this->expectException(SearchFailedException::class);

        $this->find();
    }

    #[DataProvider('incompleteProvider')]
    public function test_it_should_refuse_an_answer_the_server_refers_elsewhere(
        SearchResponse $response,
        string $url,
    ): void {
        $this->answer(
            [self::AMY],
            $response,
        );

        try {
            $this->find();
            self::fail('An incomplete answer was accepted.');
        } catch (IncompleteSearchException $e) {
            self::assertSame(
                "The search for uid=amy is not complete, as the server refers it to $url.",
                $e->getMessage(),
            );
            self::assertSame(
                [self::AMY],
                $e->dns,
            );
        }
    }

    /**
     * @return iterable<string, array{SearchResponse, string}>
     */
    public static function incompleteProvider(): iterable
    {
        $url = new LdapUrl('main.example.com');

        yield 'all of it' => [
            new SearchResponse(new LdapResult(
                ResultCode::REFERRAL,
                '',
                '',
                $url,
            )),
            'ldap://main.example.com/',
        ];
        yield 'all of it, without saying where' => [
            new SearchResponse(new LdapResult(ResultCode::REFERRAL)),
            'another server',
        ];
        yield 'part of it' => [
            new SearchResponse(
                new LdapResult(ResultCode::SUCCESS),
                referralResults: [
                    new ReferralResult(new LdapMessageResponse(
                        1,
                        new SearchResultReference($url),
                    )),
                ],
            ),
            'ldap://main.example.com/',
        ];
    }

    public function test_it_should_name_a_base_dn_that_does_not_exist(): void
    {
        $this->answer(
            [],
            self::refusal(ResultCode::NO_SUCH_OBJECT),
        );
        $this->expectExceptionObject(new RuntimeException(
            'The base DN dc=example,dc=com does not exist. Check --base-dn or the profile.',
        ));

        $this->find();
    }

    public function test_it_should_fail_when_the_search_does(): void
    {
        $this->answer(
            [self::AMY],
            new ConnectionException(),
        );
        $this->expectException(SearchFailedException::class);

        $this->find();
    }

    public function test_it_should_return_a_dn_as_the_server_writes_it(): void
    {
        $this->client
            ->method('sendAndReceive')
            ->with(self::equalTo(Operations::read(
                'userid=amy,dc=example,dc=com',
                '1.1',
            )))
            ->willReturn(new LdapMessageResponse(
                1,
                new SearchResponse(
                    new LdapResult(ResultCode::SUCCESS),
                    [
                        new EntryResult(new LdapMessageResponse(
                            1,
                            new SearchResultEntry(new Entry(self::AMY)),
                        )),
                    ],
                ),
            ));

        self::assertSame(
            self::AMY,
            $this->findByDn('userid=amy,dc=example,dc=com'),
        );
    }

    #[DataProvider('missingProvider')]
    public function test_it_should_say_when_there_is_no_entry_with_a_dn(SearchResponse|Throwable $result): void
    {
        $this->answer(
            [],
            $result,
        );
        $this->expectExceptionObject(new EntryNotFoundException(
            self::AMY . ' does not exist, or you cannot read it.',
        ));

        $this->findByDn();
    }

    /**
     * @return iterable<string, array{SearchResponse|Throwable}>
     */
    public static function missingProvider(): iterable
    {
        yield 'no such entry' => [self::refusal(ResultCode::NO_SUCH_OBJECT)];
        yield 'an entry that cannot be read' => [new SearchResponse(new LdapResult(ResultCode::SUCCESS))];
    }

    public function test_it_should_not_take_an_entry_the_server_refers_elsewhere_for_a_missing_one(): void
    {
        $this->answer(
            [],
            new SearchResponse(new LdapResult(
                ResultCode::REFERRAL,
                '',
                '',
                new LdapUrl('main.example.com'),
            )),
        );
        $this->expectException(IncompleteSearchException::class);
        $this->expectExceptionMessage(
            'The search for ' . self::AMY . ' is not complete, as the server refers it to ldap://main.example.com/.',
        );

        $this->findByDn();
    }

    public function test_it_should_not_take_a_failed_connection_for_a_missing_entry(): void
    {
        $this->answer(
            [],
            new ConnectionException(),
        );
        $this->expectException(SearchFailedException::class);

        $this->findByDn();
    }

    private function findByDn(string $dn = self::AMY): string
    {
        return $this->subject->findByDn(
            $this->client,
            $dn,
        );
    }

    /**
     * @param list<string> $dns
     */
    private function answer(
        array $dns,
        SearchResponse|Throwable $result,
    ): void {
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->willReturnCallback(static function (SearchRequest $request) use ($dns, $result): LdapMessageResponse {
                foreach ($dns as $dn) {
                    $request->getEntryHandler()?->__invoke(new EntryResult(new LdapMessageResponse(
                        1,
                        new SearchResultEntry(new Entry($dn)),
                    )));
                }
                if ($result instanceof Throwable) {
                    throw $result;
                }

                return new LdapMessageResponse(
                    1,
                    $result,
                );
            });
    }

    private static function refusal(int $code): OperationException
    {
        return OperationException::relayed(
            '',
            $code,
        );
    }

    /**
     * @return list<string>
     */
    private function find(?string $objectClass = null): array
    {
        return $this->subject->find(
            $this->client,
            'dc=example,dc=com',
            'uid',
            'amy',
            $objectClass,
        );
    }
}
