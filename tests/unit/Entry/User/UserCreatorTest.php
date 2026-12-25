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
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Entry\EntryPlacer;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Entry\User\UserCreator;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\IncompleteSearchException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

final class UserCreatorTest extends TestCase
{
    private LdapClient&MockObject $client;

    private EntryFinder&MockObject $finder;

    private UserCreator $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->finder = $this->createMock(EntryFinder::class);
        $this->subject = new UserCreator(
            $this->finder,
            new EntryPlacer(new EntryAdder()),
        );
    }

    public function test_it_should_not_create_a_username_that_is_taken_anywhere_below_the_base_dn(): void
    {
        $this->finder
            ->method('find')
            ->with(
                $this->client,
                'dc=example,dc=com',
                'uid',
                'amy',
            )
            ->willReturn(['uid=amy,ou=sales,dc=example,dc=com']);
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');
        $this->expectExceptionObject(new RuntimeException(
            'The username amy is taken by uid=amy,ou=sales,dc=example,dc=com.',
        ));

        $this->create();
    }

    /**
     * @param list<string> $found
     */
    #[DataProvider('incompleteProvider')]
    public function test_it_should_not_create_a_user_after_an_incomplete_search(
        array $found,
        string $message,
    ): void {
        $this->finder
            ->method('find')
            ->willThrowException(new IncompleteSearchException(
                'The search is not complete.',
                $found,
            ));
        $this->client
            ->expects(self::never())
            ->method('sendAndReceive');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        $this->create();
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function incompleteProvider(): iterable
    {
        yield 'that found the username' => [
            ['uid=amy,ou=sales,dc=example,dc=com'],
            'The username amy is taken by uid=amy,ou=sales,dc=example,dc=com.',
        ];
        yield 'that found nothing' => [
            [],
            'The search is not complete.',
        ];
    }

    public function test_it_should_say_what_to_do_when_the_location_does_not_exist(): void
    {
        $this->refuse(self::refusal(ResultCode::NO_SUCH_OBJECT));
        $this->expectExceptionObject(new RuntimeException(
            'ou=staff,dc=example,dc=com does not exist. Create it with entry:create, '
            . 'or choose another location with --users-path or in the profile.',
        ));

        $this->create();
    }

    #[DataProvider('failureProvider')]
    public function test_it_should_keep_whether_the_user_may_have_been_created(
        Throwable $failure,
        bool $isRefused,
    ): void {
        $this->refuse($failure);

        try {
            $this->create();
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

    private function refuse(Throwable $failure): void
    {
        $this->finder
            ->method('find')
            ->willReturn([]);
        $this->client
            ->method('sendAndReceive')
            ->willThrowException($failure);
    }

    private static function refusal(int $code): OperationException
    {
        return OperationException::relayed(
            '',
            $code,
        );
    }

    private function create(): void
    {
        $this->subject->create(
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
