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

namespace FreeDSx\LdapCli\Entry\PasswordPolicy\Setting;

use FreeDSx\Ldap\Schema\Definition\PasswordPolicyOid;
use FreeDSx\LdapCli\Exception\InvalidInputException;

use function strcasecmp;

/**
 * One setting of a password policy, by the attribute that holds it, in the order they are shown.
 *
 * @internal
 *
 * @author Chad Sikorra <Chad.Sikorra@gmail.com>
 */
enum PolicySetting: string
{
    case MinLength = PasswordPolicyOid::NAME_PWD_MIN_LENGTH;

    case MaxLength = PasswordPolicyOid::NAME_PWD_MAX_LENGTH;

    case CheckQuality = PasswordPolicyOid::NAME_PWD_CHECK_QUALITY;

    case History = PasswordPolicyOid::NAME_PWD_IN_HISTORY;

    case MinAge = PasswordPolicyOid::NAME_PWD_MIN_AGE;

    case MaxAge = PasswordPolicyOid::NAME_PWD_MAX_AGE;

    case ExpireWarning = PasswordPolicyOid::NAME_PWD_EXPIRE_WARNING;

    case GraceLogins = PasswordPolicyOid::NAME_PWD_GRACE_AUTHN_LIMIT;

    case GraceExpiry = PasswordPolicyOid::NAME_PWD_GRACE_EXPIRY;

    case MaxIdle = PasswordPolicyOid::NAME_PWD_MAX_IDLE;

    case MustChange = PasswordPolicyOid::NAME_PWD_MUST_CHANGE;

    case AllowUserChange = PasswordPolicyOid::NAME_PWD_ALLOW_USER_CHANGE;

    case SafeModify = PasswordPolicyOid::NAME_PWD_SAFE_MODIFY;

    case Lockout = PasswordPolicyOid::NAME_PWD_LOCKOUT;

    case MaxFailures = PasswordPolicyOid::NAME_PWD_MAX_FAILURE;

    case LockoutDuration = PasswordPolicyOid::NAME_PWD_LOCKOUT_DURATION;

    case FailureInterval = PasswordPolicyOid::NAME_PWD_FAILURE_COUNT_INTERVAL;

    case MaxRecordedFailures = PasswordPolicyOid::NAME_PWD_MAX_RECORDED_FAILURE;

    case MinDelay = PasswordPolicyOid::NAME_PWD_MIN_DELAY;

    case MaxDelay = PasswordPolicyOid::NAME_PWD_MAX_DELAY;

    case StorageScheme = PasswordPolicyOid::NAME_PWD_STORAGE_SCHEME;

    private const NONE = 'none';

    public static function named(string $attribute): ?self
    {
        foreach (self::cases() as $setting) {
            if (strcasecmp($setting->value, $attribute) === 0) {
                return $setting;
            }
        }

        return null;
    }

    /**
     * The option for it, for the settings that are common enough to have one.
     */
    public function option(): ?string
    {
        return match ($this) {
            self::MinLength => 'min-length',
            self::MaxLength => 'max-length',
            self::History => 'history',
            self::MinAge => 'min-age',
            self::MaxAge => 'max-age',
            self::ExpireWarning => 'expire-warning',
            self::GraceLogins => 'grace-logins',
            self::MaxIdle => 'max-idle',
            self::MustChange => 'must-change',
            self::SafeModify => 'safe-modify',
            self::MaxFailures => 'max-failures',
            self::LockoutDuration => 'lockout-duration',
            self::FailureInterval => 'failure-interval',
            self::MinDelay => 'min-delay',
            self::MaxDelay => 'max-delay',
            self::StorageScheme => 'storage-scheme',
            default => null,
        };
    }

    /**
     * What the user types to give it.
     */
    public function typedAs(): string
    {
        $option = $this->option();

        return $option === null
            ? $this->value
            : "--$option";
    }

    public function label(): string
    {
        return match ($this) {
            self::MinLength => 'Minimum length',
            self::MaxLength => 'Maximum length',
            self::CheckQuality => 'Quality check',
            self::History => 'Old passwords refused',
            self::MinAge => 'Minimum age',
            self::MaxAge => 'Maximum age',
            self::ExpireWarning => 'Warning before expiry',
            self::GraceLogins => 'Logins after expiry',
            self::GraceExpiry => 'Time for logins after expiry',
            self::MaxIdle => 'Maximum time unused',
            self::MustChange => 'Must change after a reset',
            self::AllowUserChange => 'Users can change it',
            self::SafeModify => 'Old password needed to change it',
            self::Lockout => 'Lockout after failures',
            self::MaxFailures => 'Failures to lock out',
            self::LockoutDuration => 'Lockout duration',
            self::FailureInterval => 'Failures forgotten after',
            self::MaxRecordedFailures => 'Failures kept on record',
            self::MinDelay => 'Delay after a failure',
            self::MaxDelay => 'Longest delay after failures',
            self::StorageScheme => 'Storage scheme',
        };
    }

    public function kind(): SettingKind
    {
        return match ($this) {
            self::CheckQuality => SettingKind::Quality,
            self::MinAge,
            self::MaxAge,
            self::ExpireWarning,
            self::GraceExpiry,
            self::MaxIdle,
            self::LockoutDuration,
            self::FailureInterval,
            self::MinDelay,
            self::MaxDelay => SettingKind::Duration,
            self::MustChange,
            self::AllowUserChange,
            self::SafeModify,
            self::Lockout => SettingKind::Flag,
            self::StorageScheme => SettingKind::Name,
            default => SettingKind::Number,
        };
    }

    /**
     * The value to store for what was typed, or null for none.
     *
     * @throws InvalidInputException
     */
    public function parse(string $typed): ?string
    {
        // A server also checks the quality when nothing is said about it.
        $canBeNone = $this !== self::CheckQuality;

        if ($canBeNone && $typed === self::NONE) {
            return null;
        }

        return $this->kind()->toStored($typed)
            ?? throw new InvalidInputException(
                "{$this->typedAs()} takes {$this->kind()->expected()}" . ($canBeNone ? ', or none.' : '.'),
            );
    }
}
