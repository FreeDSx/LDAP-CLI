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

namespace Tests\Unit\FreeDSx\LdapCli\Profile;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\File\PathTrust;
use FreeDSx\LdapCli\Profile\ProfileFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;

use function chmod;
use function clearstatcache;
use function dirname;
use function file_exists;
use function file_get_contents;
use function fileowner;
use function fileperms;
use function is_link;
use function sprintf;
use function symlink;

use const PHP_OS_FAMILY;

final class ProfileFileTest extends TestCase
{
    private const OTHER_USER = 4242;

    private TemporaryDirectory $directory;

    private string $path;

    private ProfileFile $subject;

    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
        $this->path = "{$this->directory->path}/config/freedsx-ldap/config.json";
        $this->subject = $this->file($this->path);
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function test_it_should_read_nothing_before_the_first_write(): void
    {
        self::assertNull($this->subject->read());
    }

    public function test_it_should_read_what_was_last_written(): void
    {
        $this->subject->write('first contents');
        $this->subject->write('second');

        self::assertSame(
            'second',
            $this->subject->read(),
        );
    }

    public function test_it_should_keep_the_file_private(): void
    {
        $this->skipWithoutFileModes();

        $this->subject->write('contents');

        self::assertSame(
            0600,
            fileperms($this->path) & 0777,
        );
        self::assertSame(
            0700,
            fileperms(dirname($this->path)) & 0777,
        );
    }

    #[DataProvider('writableByOthersProvider')]
    public function test_it_should_refuse_a_file_that_others_can_change(
        string $changed,
        int $mode,
    ): void {
        $this->skipWithoutFileModes();
        $this->subject->write('contents');
        $this->changeMode(
            "{$this->directory->path}/config/freedsx-ldap/$changed",
            $mode,
        );

        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('Other users can change');

        $this->subject->read();
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function writableByOthersProvider(): iterable
    {
        yield 'the file, by its group' => [
            'config.json',
            0620,
        ];
        yield 'the file, by everyone' => [
            'config.json',
            0602,
        ];
        yield 'the directory' => [
            '',
            0770,
        ];
    }

    public function test_it_should_refuse_a_file_that_belongs_to_another_user(): void
    {
        $this->skipWithoutFileModes();
        $this->subject->write('contents');
        $subject = $this->file(
            $this->path,
            self::OTHER_USER,
        );

        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('belongs to another user');

        $subject->read();
    }

    public function test_it_should_create_nothing_in_a_directory_of_another_user(): void
    {
        $this->skipWithoutFileModes();
        $subject = $this->file(
            $this->path,
            self::OTHER_USER,
        );

        try {
            $subject->write('contents');
            self::fail('The file was written.');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString(
                'belongs to another user',
                $e->getMessage(),
            );
        }

        self::assertFalse(file_exists("{$this->directory->path}/config"));
    }

    public function test_it_should_not_write_to_a_directory_that_others_can_change(): void
    {
        $this->skipWithoutFileModes();
        $this->changeMode(
            $this->directory->path,
            0777,
        );
        $subject = $this->file("{$this->directory->path}/config.json");

        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('Other users can change');

        $subject->write('contents');
    }

    #[DataProvider('symlinkProvider')]
    public function test_it_should_keep_a_symlink_to_the_file(string $target): void
    {
        $this->skipWithoutFileModes();
        $link = $this->link($target);
        $subject = $this->file($link);

        $subject->write('first');
        $subject->write('second');

        self::assertTrue(is_link($link));
        self::assertSame(
            'second',
            file_get_contents("{$this->directory->path}/dotfiles/config.json"),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function symlinkProvider(): iterable
    {
        yield 'a relative path' => ['dotfiles/config.json'];
        yield 'a full path' => ['%s/dotfiles/config.json'];
    }

    public function test_it_should_refuse_a_symlink_into_a_directory_that_others_can_change(): void
    {
        $this->skipWithoutFileModes();
        $subject = $this->file($this->link('dotfiles/config.json'));
        $subject->write('contents');
        $this->changeMode(
            "{$this->directory->path}/dotfiles",
            0777,
        );

        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('Other users can change');

        $subject->read();
    }

    #[DataProvider('unreadableProvider')]
    public function test_it_should_report_a_file_that_cannot_be_read(
        string $unreadable,
        int $mode,
    ): void {
        $this->skipWithoutFileModes();
        $this->subject->write('contents');
        $path = "{$this->directory->path}/config/$unreadable";
        $this->changeMode(
            $path,
            $mode,
        );

        try {
            $this->subject->read();
            self::fail('The file was read.');
        } catch (InvalidInputException $e) {
            self::assertSame(
                "The config file $this->path cannot be read.",
                $e->getMessage(),
            );
        } finally {
            $this->changeMode(
                $path,
                0700,
            );
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function unreadableProvider(): iterable
    {
        yield 'the file' => [
            'freedsx-ldap/config.json',
            0200,
        ];
        yield 'its directory' => [
            'freedsx-ldap',
            0600,
        ];
        yield 'the directory above' => [
            '',
            0600,
        ];
    }

    public function test_it_should_report_a_file_that_cannot_be_written(): void
    {
        $file = $this->directory->write(
            'file',
            '',
        );
        $subject = $this->file("$file/config.json");

        $this->expectExceptionObject(new RuntimeException("The config file $file/config.json cannot be written."));

        $subject->write('contents');
    }

    public function test_it_should_refuse_to_write_without_a_home_directory(): void
    {
        $subject = $this->file(null);

        self::assertNull($subject->read());
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('nowhere to save profiles');

        $subject->write('contents');
    }

    private function file(
        ?string $path,
        ?int $userId = null,
    ): ProfileFile {
        return new ProfileFile(
            $path,
            new PathTrust($userId),
        );
    }

    private function changeMode(
        string $path,
        int $mode,
    ): void {
        chmod(
            $path,
            $mode,
        );
        clearstatcache();
    }

    private function link(string $target): string
    {
        $link = "{$this->directory->path}/config.json";
        symlink(
            sprintf(
                $target,
                $this->directory->path,
            ),
            $link,
        );

        return $link;
    }

    private function skipWithoutFileModes(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || fileowner($this->directory->path) === 0) {
            self::markTestSkipped('Windows has no file modes and root is not held to them.');
        }
    }
}
