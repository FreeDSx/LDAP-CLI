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

namespace Tests\Unit\FreeDSx\LdapCli\Entry\PasswordPolicy;

use FreeDSx\Ldap\Entry\Entry;
use FreeDSx\Ldap\Exception\ConnectionException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReader;
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\PolicyAccessException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PolicyReaderTest extends TestCase
{
    private const ELSEWHERE = 'cn=staff,ou=policies,dc=example,dc=com';

    private LdapClient&MockObject $client;

    private PolicyReader $subject;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LdapClient::class);
        $this->subject = new PolicyReader();
    }

    public function test_it_should_read_a_policy(): void
    {
        $entry = Entry::fromArray(
            self::ELSEWHERE,
            [
                'objectClass' => [
                    'device',
                    'PWDPOLICY',
                ],
            ],
        );
        $this->client
            ->method('read')
            ->willReturn($entry);

        self::assertSame(
            $entry,
            $this->read(self::ELSEWHERE),
        );
    }

    public function test_it_should_refuse_an_entry_that_is_not_a_policy(): void
    {
        $this->client
            ->method('read')
            ->willReturn(Entry::fromArray(
                self::ELSEWHERE,
                ['objectClass' => 'device'],
            ));
        $this->expectExceptionObject(new RuntimeException(self::ELSEWHERE . ' is not a password policy.'));

        $this->read(self::ELSEWHERE);
    }

    public function test_it_should_say_when_a_policy_does_not_exist(): void
    {
        $this->client
            ->method('read')
            ->willReturn(null);
        $this->expectExceptionObject(new EntryNotFoundException(
            self::ELSEWHERE . ' does not exist, or you cannot read it.',
        ));

        $this->read(self::ELSEWHERE);
    }

    public function test_it_should_say_who_can_read_a_shared_policy(): void
    {
        $this->denyAccess();
        $this->expectException(PolicyAccessException::class);

        $this->read('staff');
    }

    public function test_it_should_not_ask_for_the_manager_when_a_policy_elsewhere_is_denied(): void
    {
        $this->denyAccess();
        $this->expectException(SearchFailedException::class);

        $this->read(self::ELSEWHERE);
    }

    public function test_it_should_say_when_the_policies_of_branches_cannot_be_read(): void
    {
        $this->client
            ->method('search')
            ->willThrowException(new ConnectionException());

        try {
            $this->subject->ofBranches($this->client);
            self::fail('The failure was not reported.');
        } catch (SearchFailedException $e) {
            self::assertSame(
                'the directory',
                $e->baseDn,
            );
        }
    }

    private function denyAccess(): void
    {
        $this->client
            ->method('read')
            ->willThrowException(OperationException::relayed(
                '',
                ResultCode::INSUFFICIENT_ACCESS_RIGHTS,
            ));
    }

    private function read(string $policy): Entry
    {
        return $this->subject->read(
            $this->client,
            PolicyReference::parse($policy),
        );
    }
}
