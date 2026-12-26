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
use FreeDSx\LdapCli\Entry\PasswordPolicy\PolicyReference;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Gives users a password policy of their own, once it is confirmed.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
#[AsCommand(
    name: self::NAME,
    description: 'Give users a password policy',
)]
class PasswordPolicyAssignCommand extends PasswordPolicyUsersCommand
{
    public const NAME = 'password-policy:assign';

    private const POLICY = 'policy';

    protected function configure(): void
    {
        $this
            ->addArgument(
                self::POLICY,
                InputArgument::REQUIRED,
                'Name of a shared password policy, or a full DN',
            )
            ->addUsage('staff amy bob')
            ->addUsage('staff mail=amy@example.com uid=bob,ou=staff,dc=example,dc=com');

        parent::configure();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        /** @var string $text */
        $text = $input->getArgument(self::POLICY);
        $policy = PolicyReference::parse($text);
        [$client, $users] = $this->findUsers(
            $input,
            $output,
        );
        $this->assigner->assertCanAssign(
            $client,
            $policy,
            $users,
        );
        $this->confirm(
            [
                "Password policy: $policy->dn",
                ...$this->userLines($users),
                '',
                'The policy applies at once. ' . PolicyAssigner::WARNING,
            ],
            'Assign this password policy?',
            $input,
            $output,
        );

        $assigned = $this->assigner->assign(
            $client,
            $policy,
            $users,
        );
        foreach ($assigned as $user) {
            $this->write(
                "Assigned $policy->dn to $user",
                $output,
            );
        }

        return Command::SUCCESS;
    }
}
