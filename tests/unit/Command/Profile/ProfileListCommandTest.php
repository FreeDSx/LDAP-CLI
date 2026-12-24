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

use FreeDSx\LdapCli\Command\Profile\ProfileListCommand;
use FreeDSx\LdapCli\Connection\Server\ServerTarget;
use FreeDSx\LdapCli\Connection\Server\ServerUri;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Profile\Profile;
use FreeDSx\LdapCli\Profile\ProfileFormat;
use FreeDSx\LdapCli\Profile\ProfileStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ProfileListCommandTest extends TestCase
{
    private ProfileStore&MockObject $profiles;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->profiles = $this->createMock(ProfileStore::class);
        $this->tester = new CommandTester(new ProfileListCommand(
            $this->profiles,
            new ProfileFormat(),
        ));
    }

    public function test_it_should_print_each_value_as_it_is_on_one_line(): void
    {
        $this->profiles
            ->method('names')
            ->willReturn(["a\nb"]);
        $this->profiles
            ->method('get')
            ->willReturn(new Profile(
                "a\nb",
                new ServerTarget(
                    ServerUri::parse('ldap://ldap.example.com'),
                    useStartTls: true,
                ),
                'cn=<info>',
            ));

        $this->tester->execute([]);

        self::assertSame(
            "a\\0Ab\n  uri: ldap://ldap.example.com\n  startTls: true\n  bindDn: cn=<info>\n",
            $this->tester->getDisplay(normalize: true),
        );
    }

    public function test_it_should_show_the_other_profiles_when_one_cannot_be_used(): void
    {
        $this->profiles
            ->method('names')
            ->willReturn([
                'broken',
                'default',
            ]);
        $this->profiles
            ->method('get')
            ->willReturnCallback(static fn(string $name): Profile => $name === 'broken'
                ? throw new InvalidInputException('The profile "broken" cannot be used.')
                : new Profile(
                    $name,
                    new ServerTarget(ServerUri::parse('ldaps://ldap.example.com')),
                ));

        $exitCode = $this->tester->execute(
            [],
            ['capture_stderr_separately' => true],
        );

        self::assertSame(
            Command::INVALID,
            $exitCode,
        );
        self::assertSame(
            "default\n  uri: ldaps://ldap.example.com\n",
            $this->tester->getDisplay(normalize: true),
        );
        self::assertSame(
            "The profile \"broken\" cannot be used.\n",
            $this->tester->getErrorOutput(normalize: true),
        );
    }
}
