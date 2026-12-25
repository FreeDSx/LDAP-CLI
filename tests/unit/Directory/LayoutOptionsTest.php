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
    }

    /**
     * @param array<string, string> $typed
     */
    #[DataProvider('typedProvider')]
    public function test_it_should_prefer_what_was_typed_over_what_was_saved(
        array $typed,
        DirectoryLayout $expected,
    ): void {
        $this->subject->defineAll($this->definition);

        self::assertEquals(
            $expected,
            $this->read(
                $typed,
                new DirectoryLayout(
                    'dc=example,dc=com',
                    'ou=staff',
                    'ou=groups',
                ),
            ),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, DirectoryLayout}>
     */
    public static function typedProvider(): iterable
    {
        yield 'nothing' => [
            [],
            new DirectoryLayout(
                'dc=example,dc=com',
                'ou=staff',
                'ou=groups',
            ),
        ];
        yield 'the users path' => [
            ['--users-path' => 'ou=sales,ou=emea'],
            new DirectoryLayout(
                'dc=example,dc=com',
                'ou=sales,ou=emea',
                'ou=groups',
            ),
        ];
        yield 'the groups path' => [
            ['--groups-path' => 'ou=teams'],
            new DirectoryLayout(
                'dc=example,dc=com',
                'ou=staff',
                'ou=teams',
            ),
        ];
        yield 'the base DN' => [
            ['--base-dn' => 'dc=example,dc=org'],
            new DirectoryLayout(
                'dc=example,dc=org',
                'ou=staff',
                'ou=groups',
            ),
        ];
    }

    public function test_it_should_leave_out_saved_paths_when_only_the_base_dn_is_an_option(): void
    {
        $this->subject->defineBaseDn($this->definition);

        self::assertEquals(
            new DirectoryLayout('ou=staff'),
            $this->read(
                ['--base-dn' => 'ou=staff'],
                new DirectoryLayout(
                    'dc=example,dc=com',
                    'ou=sales,ou=staff',
                    'ou=groups,ou=staff',
                ),
            ),
        );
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
