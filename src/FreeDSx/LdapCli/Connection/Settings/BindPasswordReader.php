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

namespace FreeDSx\LdapCli\Connection\Settings;

use FreeDSx\LdapCli\Connection\Settings\Source\CredentialValues;
use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Password\PasswordPromptInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function file_get_contents;
use function is_dir;
use function preg_replace;

/**
 * Reads the password to bind with from its file, the chosen value or the user.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class BindPasswordReader
{
    public function __construct(private PasswordPromptInterface $prompt) {}

    /**
     * @throws InvalidInputException
     */
    public function read(
        CredentialValues $credentials,
        InputInterface $input,
        OutputInterface $output,
    ): string {
        $password = match (true) {
            $credentials->passwordFile !== null => $this->fromFile($credentials->passwordFile),
            $credentials->password !== null => $credentials->password,
            default => $this->fromPrompt(
                "Password for $credentials->bindDn",
                $input,
                $output,
            ),
        };
        if ($password === '') {
            throw new InvalidInputException('The password is empty.');
        }

        return $password;
    }

    private function fromFile(string $file): string
    {
        $contents = is_dir($file)
            ? false
            : @file_get_contents($file);
        if ($contents === false) {
            throw new InvalidInputException('The password file cannot be read.');
        }

        return (string) preg_replace(
            '/\r?\n\z/',
            '',
            $contents,
        );
    }

    private function fromPrompt(
        string $question,
        InputInterface $input,
        OutputInterface $output,
    ): string {
        if (!$this->prompt->isAvailable($input)) {
            throw new InvalidInputException(
                'No password was given. Use --password-file or FREEDSX_LDAP_PASSWORD when there is no terminal to ask on.',
            );
        }

        return $this->prompt->ask(
            $question,
            $input,
            $output,
        );
    }
}
