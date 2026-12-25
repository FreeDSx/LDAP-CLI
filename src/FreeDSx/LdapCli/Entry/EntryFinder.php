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

namespace FreeDSx\LdapCli\Entry;

use FreeDSx\Ldap\Exception\OperationException;
use FreeDSx\Ldap\LdapClient;
use FreeDSx\Ldap\LdapUrl;
use FreeDSx\Ldap\Operation\Request\SearchRequest;
use FreeDSx\Ldap\Operation\Response\SearchResponse;
use FreeDSx\Ldap\Operation\ResultCode;
use FreeDSx\Ldap\Operations;
use FreeDSx\Ldap\Search\Filter\FilterInterface;
use FreeDSx\Ldap\Search\Filters;
use FreeDSx\Ldap\Search\Result\EntryResult;
use FreeDSx\LdapCli\Exception\EntryNotFoundException;
use FreeDSx\LdapCli\Exception\IncompleteSearchException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use FreeDSx\LdapCli\Exception\SearchFailedException;
use Throwable;

use function count;
use function implode;
use function sprintf;

/**
 * Finds the entries that hold a value, refusing an answer that may leave some out.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
class EntryFinder
{
    /**
     * More matches than this are not returned.
     */
    public const LIMIT = 6;

    private const NO_ATTRIBUTES = '1.1';

    /**
     * @param string|null $objectClass leaves out the entries that do not have it
     *
     * @return list<string> the DNs found
     *
     * @throws RuntimeException
     */
    public function find(
        LdapClient $client,
        string $baseDn,
        string $attribute,
        string $value,
        ?string $objectClass = null,
    ): array {
        $found = [];
        $request = Operations::search(
            $this->filter(
                $attribute,
                $value,
                $objectClass,
            ),
            self::NO_ATTRIBUTES,
        );
        // Going over the limit is a failure, and only a handler keeps the entries received before it.
        $request
            ->base($baseDn)
            ->sizeLimit(self::LIMIT)
            ->useEntryHandler(static function (EntryResult $result) use (&$found): void {
                $found[] = $result
                    ->getEntry()
                    ->getDn()
                    ->toString();
            });

        try {
            $response = $this->send(
                $client,
                $request,
            );
        } catch (Throwable $e) {
            if ($this->isCode($e, ResultCode::SIZE_LIMIT_EXCEEDED) && count($found) > 1) {
                return $found;
            }

            $this->fail(
                $baseDn,
                $e,
            );
        }
        $this->assertComplete(
            $response,
            "$attribute=$value",
            $found,
        );

        return $found;
    }

    /**
     * Returns the DN as the server writes it, as only the server knows every name of an attribute.
     *
     * @throws RuntimeException
     */
    public function findByDn(
        LdapClient $client,
        string $dn,
    ): string {
        try {
            $response = $this->send(
                $client,
                Operations::read(
                    $dn,
                    self::NO_ATTRIBUTES,
                ),
            );
        } catch (Throwable $e) {
            if ($this->isCode($e, ResultCode::NO_SUCH_OBJECT)) {
                $this->failMissing($dn);
            }

            throw new SearchFailedException(
                $dn,
                $e,
            );
        }
        $this->assertComplete(
            $response,
            $dn,
            [],
        );

        $entry = $response
            ->getEntries()
            ->first() ?? $this->failMissing($dn);

        return $entry
            ->getDn()
            ->toString();
    }

    private function failMissing(string $dn): never
    {
        throw new EntryNotFoundException("$dn does not exist, or you cannot read it.");
    }

    private function filter(
        string $attribute,
        string $value,
        ?string $objectClass,
    ): FilterInterface {
        $filter = Filters::equal(
            $attribute,
            $value,
        );
        if ($objectClass === null) {
            return $filter;
        }

        return Filters::and(
            Filters::equal(
                'objectClass',
                $objectClass,
            ),
            $filter,
        );
    }

    private function send(
        LdapClient $client,
        SearchRequest $request,
    ): SearchResponse {
        /** @var SearchResponse $response */
        $response = $client
            ->sendAndReceive($request)
            ->getResponse();

        return $response;
    }

    private function fail(
        string $baseDn,
        Throwable $reason,
    ): never {
        if ($this->isCode($reason, ResultCode::NO_SUCH_OBJECT)) {
            throw new RuntimeException(
                "The base DN $baseDn does not exist. Check --base-dn or the profile.",
                previous: $reason,
            );
        }

        throw new SearchFailedException(
            $baseDn,
            $reason,
        );
    }

    /**
     * @param list<string> $found
     */
    private function assertComplete(
        SearchResponse $response,
        string $searched,
        array $found,
    ): void {
        if ($response->getResultCode() !== ResultCode::REFERRAL && $response->getReferralResults() === []) {
            return;
        }

        throw new IncompleteSearchException(
            sprintf(
                'The search for %s is not complete, as the server refers it to %s.',
                $searched,
                implode(
                    ' ',
                    $this->referrals($response),
                ) ?: 'another server',
            ),
            $found,
        );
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

    private function isCode(
        Throwable $reason,
        int $code,
    ): bool {
        return $reason instanceof OperationException
            && $reason->getCode() === $code;
    }
}
