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

namespace Tests\Unit\FreeDSx\LdapCli\Password;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\NewPasswordReader;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

final class NewPasswordReaderTest extends TestCase
{
    private const DN = 'cn=amy,dc=example,dc=com';

    private PasswordPromptInterface&MockObject $prompt;

    private NewPasswordReader $subject;

    protected function setUp(): void
    {
        $this->prompt = $this->createMock(PasswordPromptInterface::class);
        $this->subject = new NewPasswordReader($this->prompt);
    }

    public function test_it_should_return_a_password_that_was_repeated(): void
    {
        $this->answer(
            ' secret ',
            ' secret ',
        );

        self::assertSame(
            ' secret ',
            $this->read(),
        );
    }

    #[DataProvider('refusedAnswersProvider')]
    public function test_it_should_refuse_a_password_that_may_not_be_meant(
        string $password,
        string $repeated,
        string $message,
    ): void {
        $this->answer(
            $password,
            $repeated,
        );

        $this->expectExceptionObject(new InvalidInputException($message));

        $this->read();
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedAnswersProvider(): iterable
    {
        yield 'a different repeat' => [
            'secret',
            'secret ',
            'The passwords do not match.',
        ];
        yield 'nothing' => [
            '',
            '',
            'The password is empty.',
        ];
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
        $this->expectExceptionMessage('Use --ldif.');

        $this->read();
    }

    public function test_it_should_refuse_an_empty_password_file(): void
    {
        $this->expectExceptionObject(new InvalidInputException('The new password file is empty.'));

        $this->subject->fromFile('php://memory');
    }

    private function answer(
        string $password,
        string $repeated,
    ): void {
        $this->prompt
            ->method('isAvailable')
            ->willReturn(true);
        $this->prompt
            ->method('ask')
            ->willReturnCallback(static fn(string $question): string => match ($question) {
                'New password for ' . self::DN => $password,
                'Repeat the new password' => $repeated,
                default => self::fail("Asked '$question'."),
            });
    }

    private function read(): string
    {
        return $this->subject->ask(
            self::DN,
            '--ldif',
            new ArrayInput([]),
            new NullOutput(),
        );
    }
}
