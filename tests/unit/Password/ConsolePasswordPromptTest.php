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
use FreeDSx\LdapCli\Password\ConsolePasswordPrompt;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\MissingInputException;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Question\Question;

final class ConsolePasswordPromptTest extends TestCase
{
    private QuestionHelper&MockObject $questions;

    private ConsolePasswordPrompt $subject;

    protected function setUp(): void
    {
        $this->questions = $this->createMock(QuestionHelper::class);
        $this->subject = new ConsolePasswordPrompt($this->questions);
    }

    public function test_it_should_never_show_or_change_what_is_typed(): void
    {
        $this->questions
            ->expects(self::once())
            ->method('ask')
            ->with(
                self::anything(),
                self::anything(),
                self::callback(
                    static fn(Question $question): bool => $question->getQuestion() === 'Password for \<amy\>\0A: '
                        && $question->isHidden()
                        && !$question->isHiddenFallback()
                        && !$question->isTrimmable(),
                ),
            )
            ->willReturn(" secret \n");

        self::assertSame(
            ' secret ',
            $this->subject->ask(
                "Password for <amy>\n",
                new ArrayInput([]),
                new NullOutput(),
            ),
        );
    }

    public function test_it_should_refuse_input_that_ends_before_an_answer(): void
    {
        $this->questions
            ->method('ask')
            ->willThrowException(new MissingInputException('Aborted.'));

        $this->expectExceptionObject(new InvalidInputException('No password was given.'));

        $this->subject->ask(
            'Password',
            new ArrayInput([]),
            new NullOutput(),
        );
    }
}
