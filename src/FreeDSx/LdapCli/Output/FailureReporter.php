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

namespace FreeDSx\LdapCli\Output;

use FreeDSx\Ldap\Control\PwdPolicyError;
use FreeDSx\Ldap\Control\PwdPolicyResponseControl;
use FreeDSx\Ldap\Exception\BindException;
use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\Exception\ReferralException;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\LdapCli\Entry\EntryFinder;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\AmbiguousEntryException;
use FreeDSx\LdapCli\Exception\CliExceptionInterface;
use FreeDSx\LdapCli\Exception\ConnectFailedException;
use FreeDSx\LdapCli\Exception\EntryChangeFailedException;
use FreeDSx\LdapCli\Exception\IdentityFailedException;
use FreeDSx\LdapCli\Exception\PasswordChangeFailedException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use FreeDSx\LdapCli\Exception\UnfinishedChangeException;
use FreeDSx\LdapCli\Exception\UnresolvedEntriesException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function array_map;
use function array_slice;
use function implode;
use function rtrim;
use function sprintf;
use function str_ends_with;

/**
 * Says what failed, why, and how far the command got.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class FailureReporter
{
    /**
     * One less than a search returns, which is what shows that there are more.
     */
    private const MAX_MATCHES = EntryFinder::LIMIT - 1;

    private const POLICY_REASONS = [
        PwdPolicyError::PASSWORD_TOO_SHORT => 'The password is too short.',
        PwdPolicyError::PASSWORD_TOO_YOUNG => 'The password was changed too recently.',
        PwdPolicyError::PASSWORD_IN_HISTORY => 'The password was used before.',
    ];

    public function report(
        CliExceptionInterface $failure,
        OutputInterface $output,
    ): void {
        foreach ($this->lines($failure) as $line) {
            $output->writeln(
                PrintableText::escape($line),
                OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET,
            );
        }
    }

    /**
     * @return list<string>
     */
    private function lines(CliExceptionInterface $failure): array
    {
        return match (true) {
            $failure instanceof ConnectFailedException => $this->connectFailure($failure),
            $failure instanceof AddFailedException => $this->addFailure($failure),
            $failure instanceof PasswordChangeFailedException => $this->passwordChangeFailure($failure),
            $failure instanceof EntryChangeFailedException => $this->entryChangeFailure($failure),
            $failure instanceof IdentityFailedException => [
                "The server did not say which account you are logged in as: {$this->reason($failure->reason)}",
            ],
            $failure instanceof SearchFailedException => [
                "Searching $failure->baseDn failed: {$this->reason($failure->reason)}",
            ],
            $failure instanceof AmbiguousEntryException => $this->ambiguousEntry($failure),
            $failure instanceof UnresolvedEntriesException => $this->unresolvedEntries($failure),
            $failure instanceof UnfinishedChangeException => $this->unfinishedChange($failure),
            default => [$failure->getMessage()],
        };
    }

    /**
     * @return list<string>
     */
    private function connectFailure(ConnectFailedException $failure): array
    {
        $isBindRefused = $failure->reason instanceof BindException
            && $failure->reason->isAnswered();
        $reason = $this->reason($failure->reason);
        $lines = [
            sprintf(
                $isBindRefused
                    ? '%s refused the bind: %s'
                    : 'Connecting to %s failed: %s',
                $failure->server->uri,
                rtrim(
                    $reason,
                    ': ',
                ),
            ),
        ];
        if ($failure->server->isSsl && str_ends_with($reason, ': ')) {
            $lines[] = 'Check the certificate of the server, its host name and --ca-file.';
        }
        if ($failure->isAnonymous && $isBindRefused) {
            $lines[] = 'No DN to bind as was given. Use --bind-dn.';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function addFailure(AddFailedException $failure): array
    {
        $line = $failure->entry->line;
        $outcome = $failure->isRefused()
            ? 'was not created'
            : 'may or may not have been created';
        if ($line === null) {
            return [
                sprintf(
                    '%s %s: %s',
                    $failure->entry->dn(),
                    $outcome,
                    $this->reason($failure->reason),
                ),
            ];
        }

        return [
            sprintf(
                '%s %s (LDIF line %d): %s',
                $failure->entry->dn(),
                $outcome,
                $line,
                $this->reason($failure->reason),
            ),
            sprintf(
                'Entries created before it: %d. The rest of the LDIF was not sent.',
                $failure->added,
            ),
        ];
    }

    /**
     * @return list<string>
     */
    private function passwordChangeFailure(PasswordChangeFailedException $failure): array
    {
        return [
            sprintf(
                $failure->isRefused()
                    ? 'The password of %s was not changed: %s'
                    : 'The password of %s may or may not have been changed: %s',
                $failure->dn,
                $this->reason($failure->reason),
            ),
        ];
    }

    /**
     * @return list<string>
     */
    private function entryChangeFailure(EntryChangeFailedException $failure): array
    {
        $lines = [
            sprintf(
                $failure->isRefused()
                    ? '%s was not %s: %s'
                    : '%s may or may not have been %s: %s',
                $failure->dn,
                $failure->outcome,
                $this->reason($failure->reason),
            ),
        ];
        if ($failure->changedBefore > 0) {
            $lines[] = "Entries changed before it: $failure->changedBefore. The rest were not changed.";
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function ambiguousEntry(AmbiguousEntryException $failure): array
    {
        $shown = array_slice(
            $failure->dns,
            0,
            self::MAX_MATCHES,
        );

        return [
            "More than one entry has $failure->searched:",
            ...array_map(
                static fn(string $dn): string => "  $dn",
                $shown,
            ),
            ...($shown === $failure->dns ? [] : ['  and more']),
            'Give the full DN of the one you want.',
        ];
    }

    /**
     * @return list<string>
     */
    private function unresolvedEntries(UnresolvedEntriesException $failure): array
    {
        $lines = [];
        foreach ($failure->failures as $unresolved) {
            $lines = [
                ...$lines,
                ...$this->lines($unresolved),
            ];
        }

        return [
            ...$lines,
            'Nothing was changed.',
        ];
    }

    /**
     * @return list<string>
     */
    private function unfinishedChange(UnfinishedChangeException $failure): array
    {
        $cause = $failure->getPrevious();

        return [
            ...($cause instanceof CliExceptionInterface ? $this->lines($cause) : []),
            $failure->getMessage(),
        ];
    }

    private function reason(Throwable $reason): string
    {
        return match (true) {
            $reason instanceof ReferralException && $reason->getReferrals() !== [] => sprintf(
                'the server refers the request to %s',
                implode(
                    ' ',
                    $reason->getReferrals(),
                ),
            ),
            $reason instanceof ReferralException => $this->result(
                $reason->getCode(),
                $reason->getMessage(),
            ),
            $reason instanceof OperationException => $this->result(
                $reason->getCode(),
                $this->policyReason($reason) ?? $reason->getDiagnostic(),
            ),
            $reason instanceof BindException && $reason->isAnswered() => $this->result(
                $reason->getCode(),
                $reason->getDiagnostic(),
            ),
            default => $this->innermost($reason)->getMessage(),
        };
    }

    private function policyReason(OperationException $reason): ?string
    {
        $error = $reason
            ->controls()
            ->getByClass(PwdPolicyResponseControl::class)
            ?->getError();

        return $error === null
            ? null
            : self::POLICY_REASONS[$error] ?? null;
    }

    private function result(
        int $code,
        string $diagnostic,
    ): string {
        $result = sprintf(
            '%s (%d)',
            ResultCode::MEANING_SHORT[$code] ?? 'unknown result',
            $code,
        );

        return $diagnostic === ''
            ? $result
            : "$result: $diagnostic";
    }

    private function innermost(Throwable $exception): Throwable
    {
        while ($exception->getPrevious() !== null) {
            $exception = $exception->getPrevious();
        }

        return $exception;
    }
}
