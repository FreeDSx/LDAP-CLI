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

namespace Tests\Unit\FreeDSx\LdapCli\User;

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\LdapUrl;
use FreeDSx\Ldap\Operation\LdapResult;
use FreeDSx\Ldap\Operation\Response\SearchResponse;
use FreeDSx\Ldap\Operation\Response\SearchResultEntry;
use FreeDSx\Ldap\Operation\Response\SearchResultReference;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\Ldap\Search\Result\EntryResult;
use FreeDSx\Ldap\Search\Result\ReferralResult;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use FreeDSx\LdapCli\User\UserAdder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

use function array_map;
use function array_values;
use function count;

final class UserAdderTest extends TestCase
{
    private LdapClient&MockObject $client;

    private UserAdder $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new UserAdder(new EntryAdder());
    }

    #[DataProvider('unsafeSearchProvider')]
    public function test_it_should_not_add_a_username_that_may_be_taken(
        SearchResponse $response,
        string $message,
    ): void {
        $this->answer($response);
        $this->expectExceptionObject(new RuntimeException($message));

        $this->add();
    }

    /**
     * @return iterable<string, array{SearchResponse, string}>
     */
    public static function unsafeSearchProvider(): iterable
    {
        $url = new LdapUrl('main.example.com');

        yield 'another entry holds it' => [
            new SearchResponse(
                new LdapResult(ResultCode::SUCCESS),
                [
                    new EntryResult(new LdapMessageResponse(
                        1,
                        new SearchResultEntry(new Entry('uid=amy,ou=sales,dc=example,dc=com')),
                    )),
                ],
            ),
            'The username amy is taken by uid=amy,ou=sales,dc=example,dc=com.',
        ];
        yield 'the search is referred' => [
            new SearchResponse(new LdapResult(
                ResultCode::REFERRAL,
                '',
                '',
                $url,
            )),
            'The username amy cannot be checked, as the server refers the search to ldap://main.example.com/.',
        ];
        yield 'part of the search is referred' => [
            new SearchResponse(
                new LdapResult(ResultCode::SUCCESS),
                referralResults: [
                    new ReferralResult(new LdapMessageResponse(
                        1,
                        new SearchResultReference($url),
                    )),
                ],
            ),
            'The username amy cannot be checked, as the server refers the search to ldap://main.example.com/.',
        ];
    }

    public function test_it_should_not_add_a_user_when_the_search_fails(): void
    {
        $this->answer(new ConnectionException());
        $this->expectException(SearchFailedException::class);

        $this->add();
    }

    public function test_it_should_name_a_base_dn_that_does_not_exist(): void
    {
        $this->answer(self::refusal(ResultCode::NO_SUCH_OBJECT));
        $this->expectExceptionObject(new RuntimeException(
            'The base DN dc=example,dc=com does not exist. Check --base-dn or the profile.',
        ));

        $this->add();
    }

    public function test_it_should_say_what_to_do_when_the_location_does_not_exist(): void
    {
        $this->answer(
            self::nothingFound(),
            self::refusal(ResultCode::NO_SUCH_OBJECT),
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ou=staff,dc=example,dc=com does not exist. Add it with entry:add');

        $this->add();
    }

    #[DataProvider('failureProvider')]
    public function test_it_should_keep_whether_the_user_may_have_been_added(
        Throwable $failure,
        bool $isRefused,
    ): void {
        $this->answer(
            self::nothingFound(),
            $failure,
        );

        try {
            $this->add();
            self::fail('The failure was not reported.');
        } catch (AddFailedException $e) {
            self::assertSame(
                $isRefused,
                $e->isRefused(),
            );
        }
    }

    /**
     * @return iterable<string, array{Throwable, bool}>
     */
    public static function failureProvider(): iterable
    {
        yield 'a refusal' => [
            self::refusal(ResultCode::INSUFFICIENT_ACCESS_RIGHTS),
            true,
        ];
        yield 'a lost connection' => [
            new ConnectionException(),
            false,
        ];
    }

    private function answer(SearchResponse|Throwable ...$answers): void
    {
        $this->client
            ->expects(self::exactly(count($answers)))
            ->method('sendAndReceive')
            ->willReturnOnConsecutiveCalls(...array_map(
                fn(SearchResponse|Throwable $answer): mixed => $answer instanceof Throwable
                    ? $this->throwException($answer)
                    : new LdapMessageResponse(
                        1,
                        $answer,
                    ),
                array_values($answers),
            ));
    }

    private static function nothingFound(): SearchResponse
    {
        return new SearchResponse(new LdapResult(ResultCode::SUCCESS));
    }

    private static function refusal(int $code): OperationException
    {
        return OperationException::relayed(
            '',
            $code,
        );
    }

    private function add(): void
    {
        $this->subject->add(
            $this->client,
            'amy',
            new NewEntry(new Entry('uid=amy,ou=staff,dc=example,dc=com')),
            new DirectoryLayout(
                'dc=example,dc=com',
                'ou=staff',
            ),
        );
    }
}
