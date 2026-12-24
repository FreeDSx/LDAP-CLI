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

use FreeDSx\LdapCli\Command\Profile\ProfileRemoveCommand;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ProfileRemoveCommandTest extends TestCase
{
    private ProfileStore&MockObject $profiles;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->profiles = $this->createMock(ProfileStore::class);
        $this->tester = new CommandTester(new ProfileRemoveCommand($this->profiles));
    }

    public function test_it_should_print_the_removed_name_on_one_line(): void
    {
        $this->profiles
            ->expects(self::once())
            ->method('remove')
            ->with("a\nb");

        $this->tester->execute(['name' => "a\nb"]);

        self::assertSame(
            "Removed a\\0Ab\n",
            $this->tester->getDisplay(normalize: true),
        );
    }
}
