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

use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\PathTrust;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileFile;
use FreeDSx\LdapCli\Profile\ProfileFormat;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;

use function chmod;
use function file_get_contents;
use function json_decode;

final class ProfileStoreTest extends TestCase
{
    private TemporaryDirectory $directory;

    private string $path;

    private ProfileStore $subject;

    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
        $this->path = "{$this->directory->path}/config.json";
        $this->subject = new ProfileStore(
            new ProfileFile(
                $this->path,
                new PathTrust(),
            ),
            new ProfileFormat(),
        );
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function test_it_should_keep_profiles_until_they_are_removed(): void
    {
        $this->subject->save($this->profile('0'));
        $this->subject->save($this->profile('staging'));
        $this->subject->save($this->profile('1'));
        $this->subject->remove('staging');

        self::assertSame(
            [
                '0',
                '1',
            ],
            $this->subject->names(),
        );
        self::assertTrue($this->subject->has('0'));
        self::assertFalse($this->subject->has('staging'));
        self::assertEquals(
            $this->profile('1'),
            $this->subject->get('1'),
        );
    }

    public function test_it_should_refuse_to_get_a_profile_that_does_not_exist(): void
    {
        $this->expectExceptionObject(new InvalidInputException('There is no profile named "staging".'));

        $this->subject->get('staging');
    }

    public function test_it_should_leave_alone_what_it_does_not_change(): void
    {
        $this->writeFile('{"version": 1, "newer": "kept", "profiles": {"other": {"unknown": "kept"}, "default": {}}}');

        $this->subject->save($this->profile('default'));

        self::assertSame(
            [
                'version' => 1,
                'newer' => 'kept',
                'profiles' => [
                    'other' => ['unknown' => 'kept'],
                    'default' => ['uri' => 'ldaps://ldap.example.com'],
                ],
            ],
            json_decode(
                (string) file_get_contents($this->path),
                associative: true,
            ),
        );
    }

    #[DataProvider('invalidContentsProvider')]
    public function test_it_should_refuse_a_file_it_does_not_understand(
        string $contents,
        string $message,
    ): void {
        $this->writeFile($contents);

        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $this->subject->names();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidContentsProvider(): iterable
    {
        yield 'not JSON' => [
            '{"version": 1,}',
            'is not valid JSON',
        ];
        yield 'not an object' => [
            '1',
            'needs "version": 1',
        ];
        yield 'another version' => [
            '{"version": 2, "profiles": {}}',
            'needs "version": 1',
        ];
        yield 'no profiles' => [
            '{"version": 1}',
            'a "profiles" object',
        ];
    }

    public function test_it_should_refuse_text_that_is_not_utf8(): void
    {
        $this->expectExceptionObject(new InvalidInputException('A profile can only hold UTF-8 text.'));

        $this->subject->save($this->profile("\xFF"));
    }

    private function writeFile(string $contents): void
    {
        chmod(
            $this->directory->write(
                'config.json',
                $contents,
            ),
            0600,
        );
    }

    private function profile(string $name): Profile
    {
        return new Profile(
            $name,
            new ServerTarget(ServerUri::parse('ldaps://ldap.example.com')),
        );
    }
}
