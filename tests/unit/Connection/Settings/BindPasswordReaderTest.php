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

namespace Tests\Unit\FreeDSx\LdapCli\Connection\Settings;

use FreeDSx\LdapCli\Connection\Settings\BindPasswordReader;
use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class BindPasswordReaderTest extends TestCase
{
    private const DN = 'cn=amy,dc=example,dc=com';

    private PasswordPromptInterface&MockObject $prompt;

    private string $file;

    private BindPasswordReader $subject;

    protected function setUp(): void
    {
        $this->prompt = $this->createMock(PasswordPromptInterface::class);
        $this->file = (string) tempnam(
            sys_get_temp_dir(),
            'ldap-cli',
        );
        $this->subject = new BindPasswordReader($this->prompt);
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[DataProvider('contentsProvider')]
    public function test_it_should_drop_only_what_an_editor_adds_to_a_file(
        string $contents,
        string $expected,
    ): void {
        file_put_contents(
            $this->file,
            $contents,
        );

        self::assertSame(
            $expected,
            $this->read(new CredentialValues(
                self::DN,
                $this->file,
            )),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function contentsProvider(): iterable
    {
        yield 'no line ending' => [
            'secret',
            'secret',
        ];
        yield 'spaces and a line ending' => [
            "  secret \n",
            '  secret ',
        ];
        yield 'a Windows line ending' => [
            "secret\r\n",
            'secret',
        ];
        yield 'a byte order mark' => [
            "\u{FEFF}secret\r\n",
            'secret',
        ];
        yield 'two line endings' => [
            "secret\n\n",
            "secret\n",
        ];
    }

    public function test_it_should_ask_when_no_password_is_given(): void
    {
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->method('ask')
            ->with('Password for ' . self::DN)
            ->willReturn(' secret ');

        self::assertSame(
            ' secret ',
            $this->read(new CredentialValues(self::DN)),
        );
    }

    public function test_it_should_not_ask_when_no_one_can_answer(): void
    {
        $this->prompt
            ->method('isAvailable')
            ->willReturn(false);
        $this->prompt
            ->expects(self::never())
            ->method('ask');

        $this->expectException(InvalidInputException::class);

        $this->read(new CredentialValues(self::DN));
    }

    public function test_it_should_refuse_an_empty_password(): void
    {
        $this->expectExceptionObject(new InvalidInputException('The password is empty.'));

        $this->read(new CredentialValues(
            self::DN,
            $this->file,
        ));
    }

    public function test_it_should_refuse_a_file_that_cannot_be_read(): void
    {
        $this->expectExceptionObject(new InvalidInputException('The password file cannot be read.'));

        $this->read(new CredentialValues(
            self::DN,
            "$this->file.missing",
        ));
    }

    private function read(CredentialValues $credentials): string
    {
        return $this->subject->read(
            $credentials,
            new ArrayInput([]),
            new NullOutput(),
        );
    }
}
