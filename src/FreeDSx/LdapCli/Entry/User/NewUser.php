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

namespace FreeDSx\LdapCli\Entry\User;

use FreeDSx\Ldap\Entry\Attribute;
use FreeDSx\Ldap\Entry\Rdn;
use FreeDSx\LdapCli\Entry\NewEntry;
use FreeDSx\LdapCli\Exception\InvalidInputException;

use function array_intersect;
use function array_map;
use function explode;
use function in_array;
use function strtolower;

/**
 * A user to create, before it is known where.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class NewUser
{
    private const UID_NAMES = [
        'uid',
        'userid',
        '0.9.2342.19200300.100.1.1',
    ];

    private const FULL_NAMES = [
        'cn',
        'commonname',
        '2.5.4.3',
    ];

    /**
     * @param list<string> $attributes
     *
     * @throws InvalidInputException
     */
    public function __construct(
        public string $uid,
        private string $lastName,
        private ?string $firstName = null,
        private ?string $mail = null,
        private array $attributes = [],
    ) {
        if ($uid === '') {
            throw new InvalidInputException('The username is empty.');
        }
        if ($lastName === '') {
            throw new InvalidInputException('A user needs a last name. Use --last-name.');
        }
        if ($firstName === '' || $mail === '') {
            throw new InvalidInputException('The first name and the email address cannot be empty.');
        }
        foreach ($this->attributeNames() as $name) {
            $this->assertAllowed($name);
        }
    }

    public function rdn(): string
    {
        return 'uid=' . Rdn::escape($this->uid);
    }

    /**
     * Every attribute as "name=value", with a full name unless one was given.
     *
     * @return list<string>
     */
    public function toArguments(): array
    {
        $arguments = [
            'objectClass=inetOrgPerson',
            "uid=$this->uid",
            "sn=$this->lastName",
        ];
        if ($this->firstName !== null) {
            $arguments[] = "givenName=$this->firstName";
        }
        if ($this->mail !== null) {
            $arguments[] = "mail=$this->mail";
        }
        if (array_intersect($this->attributeNames(), self::FULL_NAMES) === []) {
            $arguments[] = $this->firstName === null
                ? "cn=$this->lastName"
                : "cn=$this->firstName $this->lastName";
        }

        return [
            ...$arguments,
            ...$this->attributes,
        ];
    }

    /**
     * @return list<string>
     */
    private function attributeNames(): array
    {
        return array_map(
            static fn(string $argument): string => strtolower(explode(
                '=',
                $argument,
                2,
            )[0]),
            $this->attributes,
        );
    }

    private function assertAllowed(string $name): void
    {
        $isUid = in_array(
            Attribute::normalizeName($name),
            self::UID_NAMES,
            true,
        );
        if ($isUid) {
            throw new InvalidInputException('The username is the uid. It cannot be given again.');
        }
        if ($name !== '' && NewEntry::isPassword(new Attribute($name))) {
            throw new InvalidInputException(
                'The password cannot be given as an attribute. It is asked for, or read with --new-password-file.',
            );
        }
    }
}
