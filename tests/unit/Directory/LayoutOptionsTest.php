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

namespace Tests\Unit\FreeDSx\LdapCli\Directory;

use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Directory\LayoutOptions;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;

final class LayoutOptionsTest extends TestCase
{
    private InputDefinition $definition;

    private LayoutOptions $subject;

    protected function setUp(): void
    {
        $this->definition = new InputDefinition();
        $this->subject = new LayoutOptions();
        $this->subject->define($this->definition);
    }

    /**
     * @param array<string, string> $typed
     */
    #[DataProvider('typedProvider')]
    public function test_it_should_prefer_what_was_typed_over_what_was_saved(
        array $typed,
        string $expected,
    ): void {
        $layout = $this->read(
            $typed,
            new DirectoryLayout(
                'dc=example,dc=com',
                'ou=staff',
            ),
        );

        self::assertSame(
            $expected,
            $layout->usersDn(),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function typedProvider(): iterable
    {
        yield 'nothing' => [
            [],
            'ou=staff,dc=example,dc=com',
        ];
        yield 'the path' => [
            ['--users-path' => 'ou=sales,ou=emea'],
            'ou=sales,ou=emea,dc=example,dc=com',
        ];
        yield 'the base DN' => [
            ['--base-dn' => 'dc=example,dc=org'],
            'ou=staff,dc=example,dc=org',
        ];
    }

    public function test_it_should_leave_out_a_saved_users_path_when_only_the_base_dn_is_an_option(): void
    {
        $this->definition = new InputDefinition();
        $this->subject->defineBaseDn($this->definition);

        $layout = $this->read(
            ['--base-dn' => 'ou=staff'],
            new DirectoryLayout(
                'dc=example,dc=com',
                'ou=sales,ou=staff',
            ),
        );

        self::assertSame(
            'ou=staff',
            $layout->baseDn,
        );
        self::assertNull($layout->usersPath);
    }

    public function test_it_should_not_choose_a_location_for_users(): void
    {
        $layout = $this->read(
            ['--base-dn' => 'dc=example,dc=com'],
            new DirectoryLayout(),
        );

        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('There is no location for users.');

        $layout->usersDn();
    }

    /**
     * @param array<string, string> $typed
     */
    private function read(
        array $typed,
        DirectoryLayout $saved,
    ): DirectoryLayout {
        return $this->subject->read(
            new ArrayInput(
                $typed,
                $this->definition,
            ),
            $saved,
        );
    }
}
