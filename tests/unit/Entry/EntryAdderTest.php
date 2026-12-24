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

use FreeDSx\Ldap\Control\Control;
use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\Exception\ReferralException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\Request\AddRequest;
use FreeDSx\Ldap\Operation\Response\AddResponse;
use FreeDSx\Ldap\Protocol\LdapMessageResponse;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\AddFailedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

use function iterator_to_array;

final class EntryAdderTest extends TestCase
{
    private LdapClient&MockObject $client;

    private EntryAdder $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new EntryAdder();
    }

    public function test_it_should_send_the_controls_of_an_entry(): void
    {
        $control = new Control('1.2.3.4');
        $this->client
            ->expects(self::once())
            ->method('sendAndReceive')
            ->with(
                self::isInstanceOf(AddRequest::class),
                self::identicalTo($control),
            );

        $added = $this->subject->add(
            $this->client,
            [
                new NewEntry(
                    new Entry('cn=amy,dc=example,dc=com'),
                    [$control],
                ),
            ],
        );

        self::assertCount(
            1,
            iterator_to_array($added),
        );
    }

    #[DataProvider('failureProvider')]
    public function test_it_should_stop_at_the_first_failure_and_say_how_far_it_got(
        Throwable $failure,
        bool $isRefused,
    ): void {
        $this->client
            ->expects(self::exactly(2))
            ->method('sendAndReceive')
            ->willReturnOnConsecutiveCalls(
                new LdapMessageResponse(
                    1,
                    new AddResponse(0),
                ),
                self::throwException($failure),
            );

        try {
            iterator_to_array($this->subject->add(
                $this->client,
                [
                    new NewEntry(new Entry('cn=one,dc=example,dc=com')),
                    new NewEntry(new Entry('cn=two,dc=example,dc=com')),
                    new NewEntry(new Entry('cn=three,dc=example,dc=com')),
                ],
            ));
            self::fail('The failure was not reported.');
        } catch (AddFailedException $e) {
            self::assertSame(
                'cn=two,dc=example,dc=com',
                $e->entry->dn(),
            );
            self::assertSame(
                1,
                $e->added,
            );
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
            new OperationException(),
            true,
        ];
        yield 'a referral' => [
            new ReferralException(''),
            true,
        ];
        yield 'a lost connection' => [
            new ConnectionException(),
            false,
        ];
    }
}
