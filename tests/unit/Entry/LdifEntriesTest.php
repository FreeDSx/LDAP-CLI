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

use FreeDSx\LdapCli\Entry\LdifEntries;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;

final class LdifEntriesTest extends TestCase
{
    private const LDIF = <<<'LDIF'
        version: 1

        dn: ou=people,dc=example,dc=com
        objectClass: organizationalUnit

        dn: cn=amy,ou=people,dc=example,dc=com
        control: 1.2.3.4 true
        changetype: add
        objectClass: person
        LDIF;

    private LdifEntries $subject;

    protected function setUp(): void
    {
        $this->subject = new LdifEntries();
    }

    public function test_it_should_keep_the_line_and_controls_of_each_entry(): void
    {
        $entries = $this->subject->fromString(self::LDIF);

        self::assertCount(
            2,
            $entries,
        );
        self::assertSame(
            'cn=amy,ou=people,dc=example,dc=com',
            $entries[1]->dn(),
        );
        self::assertSame(
            6,
            $entries[1]->line,
        );
        self::assertSame(
            '1.2.3.4',
            $entries[1]->controls[0]->getTypeOid(),
        );
    }

    #[DataProvider('invalidLdifProvider')]
    public function test_it_should_refuse_the_whole_ldif(
        string $ldif,
        string $message,
    ): void {
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->subject->fromString($ldif);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidLdifProvider(): iterable
    {
        yield 'nothing' => [
            '',
            'holds no entries',
        ];
        yield 'no records' => [
            "version: 1\n# None.\n",
            'holds no entries',
        ];
        yield 'a syntax error' => [
            self::LDIF . "\nnot an attribute",
            'line 10',
        ];
        yield 'a change that is not an add' => [
            self::LDIF . "\n\ndn: ou=people,dc=example,dc=com\nchangetype: delete\n",
            'line 11',
        ];
        yield 'an invalid DN' => [
            self::LDIF . "\n\ndn: people\nou: people\n",
            'line 11',
        ];
        yield 'an empty DN' => [
            "dn:\nou: people\n",
            'line 1',
        ];
        yield 'a space after a name' => [
            "dn: cn=amy,dc=example,dc=com\nuserPassword : secret\n",
            'An attribute name is not valid (LDIF line 1)',
        ];
    }

    public function test_it_should_read_a_file_that_starts_with_a_byte_order_mark(): void
    {
        $directory = TemporaryDirectory::create();

        try {
            $entries = $this->subject->fromFile($directory->write(
                'people.ldif',
                "\u{FEFF}" . self::LDIF,
            ));
        } finally {
            $directory->remove();
        }

        self::assertCount(
            2,
            $entries,
        );
    }

    public function test_it_should_refuse_a_file_that_cannot_be_read(): void
    {
        $this->expectExceptionObject(new InvalidInputException('The LDIF cannot be read.'));

        $this->subject->fromFile(__DIR__ . '/missing.ldif');
    }
}
