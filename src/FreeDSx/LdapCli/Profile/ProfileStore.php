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

namespace FreeDSx\LdapCli\Profile;

use FreeDSx\LdapCli\Exception\InvalidInputException;
use FreeDSx\LdapCli\Exception\RuntimeException;
use JsonException;

use function array_key_exists;
use function array_keys;
use function array_map;
use function is_array;
use function json_decode;
use function json_encode;
use function sprintf;
use function strval;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Keeps the profiles in the config file, leaving alone what it does not change.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
readonly class ProfileStore
{
    private const VERSION = 'version';

    private const PROFILES = 'profiles';

    private const CURRENT_VERSION = 1;

    public function __construct(
        private ProfileFile $file,
        private ProfileFormat $format,
    ) {}

    /**
     * @return list<string>
     *
     * @throws InvalidInputException
     */
    public function names(): array
    {
        return array_map(
            strval(...),
            array_keys($this->read()[self::PROFILES]),
        );
    }

    /**
     * @throws InvalidInputException
     */
    public function get(string $name): Profile
    {
        $profiles = $this->read()[self::PROFILES];
        if (!array_key_exists($name, $profiles)) {
            $this->failToFind($name);
        }

        return $this->format->toProfile(
            $name,
            $profiles[$name],
        );
    }

    /**
     * @throws InvalidInputException
     */
    public function has(string $name): bool
    {
        return array_key_exists(
            $name,
            $this->read()[self::PROFILES],
        );
    }

    /**
     * @throws InvalidInputException
     * @throws RuntimeException
     */
    public function save(Profile $profile): void
    {
        $document = $this->read();
        $document[self::PROFILES][$profile->name] = $this->format->toSettings($profile);

        $this->write($document);
    }

    /**
     * @throws InvalidInputException
     * @throws RuntimeException
     */
    public function remove(string $name): void
    {
        $document = $this->read();
        if (!array_key_exists($name, $document[self::PROFILES])) {
            $this->failToFind($name);
        }

        unset($document[self::PROFILES][$name]);
        $this->write($document);
    }

    private function failToFind(string $name): never
    {
        throw new InvalidInputException(sprintf(
            'There is no profile named "%s".',
            $name,
        ));
    }

    /**
     * @return array{profiles: array<mixed>, ...}
     */
    private function read(): array
    {
        $contents = $this->file->read();
        if ($contents === null) {
            return [
                self::VERSION => self::CURRENT_VERSION,
                self::PROFILES => [],
            ];
        }

        $document = $this->decode($contents);
        $profiles = $document[self::PROFILES] ?? null;
        if (($document[self::VERSION] ?? null) !== self::CURRENT_VERSION || !is_array($profiles)) {
            throw new InvalidInputException(sprintf(
                'The config file %s needs "version": %d and a "profiles" object.',
                $this->file->path,
                self::CURRENT_VERSION,
            ));
        }

        $document[self::PROFILES] = $profiles;

        return $document;
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $contents): array
    {
        try {
            $document = json_decode(
                $contents,
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $e) {
            throw new InvalidInputException(
                sprintf(
                    'The config file %s is not valid JSON: %s.',
                    $this->file->path,
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }

        return is_array($document)
            ? $document
            : [];
    }

    /**
     * @param array{profiles: array<mixed>, ...} $document
     */
    private function write(array $document): void
    {
        // Profiles named by number would otherwise be written as a list, without their names.
        $document[self::PROFILES] = (object) $document[self::PROFILES];
        try {
            $contents = json_encode(
                $document,
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $e) {
            throw new InvalidInputException(
                'A profile can only hold UTF-8 text.',
                previous: $e,
            );
        }

        $this->file->write("$contents\n");
    }
}
