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

namespace Tests\Unit\FreeDSx\LdapCli\Command\Profile;

use FreeDSx\LdapCli\Command\Profile\ProfileSetCommand;
use FreeDSx\LdapCli\Connection\Settings\Source\OptionSource;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\File\PathTrust;
use FreeDSx\LdapCli\Profile\ProfileFile;
use FreeDSx\LdapCli\Profile\ProfileFormat;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\FreeDSx\LdapCli\TemporaryDirectory;

use function chmod;
use function getcwd;

use const DIRECTORY_SEPARATOR;
use const PHP_OS_FAMILY;

final class ProfileSetCommandTest extends TestCase
{
    private const URI = 'ldaps://ldap.example.com';

    private const DN = 'cn=manager,cn=config';

    private TemporaryDirectory $directory;

    private ProfileStore $profiles;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
        $this->profiles = new ProfileStore(
            new ProfileFile(
                "{$this->directory->path}/config.json",
                new PathTrust(),
            ),
            new ProfileFormat(),
        );
        $this->tester = new CommandTester(new ProfileSetCommand(
            $this->profiles,
            new OptionSource(),
            new LayoutOptions(),
            new PathTrust(),
        ));
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function test_it_should_save_files_by_their_full_path(): void
    {
        $password = $this->passwordFile(0600);
        $this->set([
            '--ca-file' => 'composer.json',
            '--bind-dn' => self::DN,
            '--password-file' => $password,
            '--base-dn' => 'dc=example,dc=com',
            '--users-path' => 'ou=staff',
            '--groups-path' => 'ou=groups',
        ]);

        $profile = $this->profiles->get('default');
        self::assertSame(
            getcwd() . DIRECTORY_SEPARATOR . 'composer.json',
            $profile->target->caFile,
        );
        self::assertSame(
            self::DN,
            $profile->bindDn,
        );
        self::assertSame(
            $password,
            $profile->passwordFile,
        );
        self::assertEquals(
            new DirectoryLayout(
                'dc=example,dc=com',
                'ou=staff',
                'ou=groups',
            ),
            $profile->layout,
        );
        self::assertSame(
            '',
            $this->tester->getErrorOutput(),
        );
    }

    public function test_it_should_save_that_the_connection_is_encrypted_with_starttls(): void
    {
        $this->set([
            '--uri' => 'ldap://ldap.example.com',
            '--starttls' => true,
        ]);

        self::assertTrue($this->profiles->get('default')->target->useStartTls);
    }

    public function test_it_should_print_the_saved_name_on_one_line(): void
    {
        $this->set(['name' => "a\nb"]);

        self::assertSame(
            "Saved a\\0Ab\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_replace_a_profile_only_when_told_to(): void
    {
        $this->set(['--base-dn' => 'dc=example,dc=com']);
        $this->set(['--force' => true]);

        self::assertNull($this->profiles->get('default')->layout->baseDn);
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('The profile "default" exists.');

        $this->set([]);
    }

    public function test_it_should_warn_when_others_can_read_the_password_file(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Windows has no file modes.');
        }

        $this->set([
            '--bind-dn' => self::DN,
            '--password-file' => $this->passwordFile(0640),
        ]);

        self::assertStringContainsString(
            'Other users can read the password file.',
            $this->tester->getErrorOutput(),
        );
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('invalidOptionsProvider')]
    public function test_it_should_save_nothing_that_cannot_be_used(
        array $options,
        string $message,
    ): void {
        try {
            $this->set($options);
            self::fail('The profile was saved.');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString(
                $message,
                $e->getMessage(),
            );
        }

        self::assertSame(
            [],
            $this->profiles->names(),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidOptionsProvider(): iterable
    {
        yield 'no name' => [
            ['name' => ''],
            'needs a name',
        ];
        yield 'an invalid server' => [
            ['--uri' => 'ldap.example.com'],
            'server URI is not valid',
        ];
        yield 'a missing CA file' => [
            ['--ca-file' => 'missing.pem'],
            'The CA certificate file cannot be read.',
        ];
        yield 'a directory as the CA file' => [
            ['--ca-file' => __DIR__],
            'The CA certificate file cannot be read.',
        ];
        yield 'a CA file given as a URL' => [
            ['--ca-file' => 'file://' . __FILE__],
            'The CA certificate file cannot be read.',
        ];
        yield 'a missing password file' => [
            [
                '--bind-dn' => self::DN,
                '--password-file' => 'missing',
            ],
            'The password file cannot be read.',
        ];
        yield 'an empty base DN' => [
            ['--base-dn' => ''],
            'The base DN is not valid.',
        ];
        yield 'a users path without a base DN' => [
            ['--users-path' => 'ou=staff'],
            'The users path (--users-path) needs a base DN (--base-dn).',
        ];
    }

    private function passwordFile(int $mode): string
    {
        $file = $this->directory->write(
            'password',
            'secret',
        );
        chmod(
            $file,
            $mode,
        );

        return $file;
    }

    /**
     * @param array<string, string|true> $options
     */
    private function set(array $options): void
    {
        $this->tester->execute(
            $options + [
                'name' => 'default',
                '--uri' => self::URI,
            ],
            ['capture_stderr_separately' => true],
        );
    }
}
