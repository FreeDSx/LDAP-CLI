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

use FreeDSx\Ldap\Entry\Rdn;
use FreeDSx\LdapCli\Entry\ExtraAttributes;
use FreeDSx\LdapCli\Exception\InvalidInputException;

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

    /**
     * @throws InvalidInputException
     */
    public function __construct(
        public string $uid,
        private string $lastName,
        private ?string $firstName = null,
        private ?string $mail = null,
        private ExtraAttributes $attributes = new ExtraAttributes([]),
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
        if ($attributes->hasWithAnyOption(self::UID_NAMES)) {
            throw new InvalidInputException('The username is the uid. It cannot be given again.');
        }
        if ($attributes->hasPassword()) {
            throw new InvalidInputException(
                'The password cannot be given as an attribute. It is asked for, or read with --new-password-file.',
            );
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
        if (!$this->attributes->has(ExtraAttributes::COMMON_NAME)) {
            $arguments[] = $this->firstName === null
                ? "cn=$this->lastName"
                : "cn=$this->firstName $this->lastName";
        }

        return [
            ...$arguments,
            ...$this->attributes->arguments,
        ];
    }
}
