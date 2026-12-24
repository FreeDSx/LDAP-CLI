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

namespace FreeDSx\LdapCli\User;

use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\LdapUrl;
use FreeDSx\Ldap\Operation\Response\SearchResponse;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Search\Filters;
use FreeDSx\LdapCli\Directory\DirectoryLayout;
use FreeDSx\LdapCli\Entry\EntryAdder;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\AddFailedException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Throwable;

use function implode;
use function iterator_to_array;
use function sprintf;

/**
 * Adds a user whose username is not taken, as a username held twice cannot be used to log in.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class UserAdder
{
    private const NO_ATTRIBUTES = '1.1';

    public function __construct(private EntryAdder $entries) {}

    /**
     * @throws RuntimeException
     */
    public function add(
        LdapClient $client,
        string $uid,
        NewEntry $entry,
        DirectoryLayout $layout,
    ): void {
        $this->assertNotTaken(
            $uid,
            $this->search(
                $client,
                $uid,
                (string) $layout->baseDn,
            ),
        );

        try {
            iterator_to_array($this->entries->add(
                $client,
                [$entry],
            ));
        } catch (AddFailedException $e) {
            if (!$this->isMissing($e->reason)) {
                throw $e;
            }

            throw new RuntimeException(
                sprintf(
                    '%s does not exist. Add it with entry:add, or choose another location with --users-path or in the profile.',
                    $layout->usersDn(),
                ),
                previous: $e,
            );
        }
    }

    private function assertNotTaken(
        string $uid,
        SearchResponse $response,
    ): void {
        $holder = $response
            ->getEntries()
            ->first();
        if ($holder !== null) {
            throw new RuntimeException(sprintf(
                'The username %s is taken by %s.',
                $uid,
                $holder->getDn()->toString(),
            ));
        }
        if ($response->getResultCode() !== ResultCode::REFERRAL && $response->getReferralResults() === []) {
            return;
        }

        throw new RuntimeException(sprintf(
            'The username %s cannot be checked, as the server refers the search to %s.',
            $uid,
            implode(
                ' ',
                $this->referrals($response),
            ) ?: 'another server',
        ));
    }

    private function search(
        LdapClient $client,
        string $uid,
        string $baseDn,
    ): SearchResponse {
        $request = Operations::search(
            Filters::equal(
                'uid',
                $uid,
            ),
            self::NO_ATTRIBUTES,
        );

        try {
            /** @var SearchResponse $response */
            $response = $client
                ->sendAndReceive($request->base($baseDn))
                ->getResponse();
        } catch (Throwable $e) {
            if (!$this->isMissing($e)) {
                throw new SearchFailedException(
                    $baseDn,
                    $e,
                );
            }

            throw new RuntimeException(
                "The base DN $baseDn does not exist. Check --base-dn or the profile.",
                previous: $e,
            );
        }

        return $response;
    }

    /**
     * @return array<LdapUrl>
     */
    private function referrals(SearchResponse $response): array
    {
        $referrals = [...$response->getReferrals()];
        foreach ($response->getReferralResults() as $result) {
            $referrals = [
                ...$referrals,
                ...$result->getReferrals(),
            ];
        }

        return $referrals;
    }

    private function isMissing(Throwable $reason): bool
    {
        return $reason instanceof OperationException
            && $reason->getCode() === ResultCode::NO_SUCH_OBJECT;
    }
}
