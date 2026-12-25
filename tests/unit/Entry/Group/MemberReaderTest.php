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

use FreeDSx\LdapCli\Entry\EntryReference;
use FreeDSx\LdapCli\Entry\Group\MemberReader;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;

use function array_map;

final class MemberReaderTest extends TestCase
{
    private TemporaryDirectory $directory;

    private MemberReader $subject;

    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
        $this->subject = new MemberReader();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function test_it_should_read_the_members_that_were_typed(): void
    {
        self::assertSame(
            [
                'uid=amy',
                'uid=bob,dc=example,dc=com',
            ],
            $this->read([
                'amy',
                'uid=bob,dc=example,dc=com',
            ]),
        );
    }

    public function test_it_should_read_one_member_from_each_line_after_those_typed(): void
    {
        self::assertSame(
            [
                'uid=cat',
                'uid=amy',
                'mail=bob@example.com',
                'uid=dan,dc=example,dc=com',
            ],
            $this->read(
                ['cat'],
                "\u{FEFF}amy\r\n\r\n  mail=bob@example.com \nuid=dan,dc=example,dc=com",
            ),
        );
    }

    #[DataProvider('invalidProvider')]
    public function test_it_should_refuse_a_file_that_is_not_valid(
        string $contents,
        string $message,
    ): void {
        $this->expectExceptionObject(new InvalidInputException($message));

        $this->read(
            [],
            $contents,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'no members' => [
            "\n \n",
            'The members file holds no members.',
        ];
        yield 'a line that names nothing' => [
            "amy\n\nuid=\n",
            'Line 3 of the members file is not valid. '
            . 'Give the member by name, as attribute=value or as a full DN.',
        ];
    }

    /**
     * @param list<string> $typed
     *
     * @return list<string>
     */
    private function read(
        array $typed,
        ?string $contents = null,
    ): array {
        $file = $contents === null
            ? null
            : $this->directory->write(
                'members.txt',
                $contents,
            );

        return array_map(
            static fn(EntryReference $member): string => $member->dn ?? $member->searched(),
            $this->subject->read(
                $typed,
                $file,
            ),
        );
    }
}
