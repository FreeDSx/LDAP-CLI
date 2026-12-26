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

namespace FreeDSx\LdapCli\Command\PasswordPolicy;

use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyAssigner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Takes away the password policy that users were given, once it is confirmed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Take away the password policy that users were given',
)]
class PasswordPolicyUnassignCommand extends PasswordPolicyUsersCommand
{
    public const NAME = 'password-policy:unassign';

    protected function configure(): void
    {
        $this
            ->addUsage('amy bob')
            ->addUsage('mail=amy@example.com uid=bob,ou=staff,dc=example,dc=com');

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        [$client, $users] = $this->findUsers(
            $input,
            $output,
        );
        $this->confirm(
            [
                ...$this->userLines($users),
                '',
                'Another policy applies at once, which is usually the default. ' . PolicyAssigner::WARNING,
            ],
            'Unassign the password policy of these users?',
            $input,
            $output,
        );

        $unassigned = $this->assigner->unassign(
            $client,
            $users,
        );
        foreach ($unassigned as $user => $isChanged) {
            $this->write(
                $isChanged
                    ? "Unassigned the policy of $user"
                    : "$user has no policy of its own.",
                $output,
            );
        }

        return Command::SUCCESS;
    }
}
