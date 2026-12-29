<?php

declare(strict_types=1);

namespace App\User\Domain\Entity;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventAwareInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\EventStoreTrait;
use App\Shared\Domain\ValueObject\TimeZone;
use App\User\Domain\Event\UserAvatarChanged;
use App\User\Domain\Event\UserAvatarRemoved;
use App\User\Domain\Event\UserDisplayNameChanged;
use App\User\Domain\Event\UserEmailConfirmed;
use App\User\Domain\Exception\ConfirmationTokenExpiredException;
use App\User\Domain\Exception\ConfirmationTokenInvalidException;
use App\User\Domain\Exception\PasswordResetTokenExpiredException;
use App\User\Domain\Exception\PasswordResetTokenInvalidException;
use App\User\Domain\Exception\UserAlreadyConfirmedException;
use App\User\Domain\ValueObject\DndMode;
use App\User\Domain\ValueObject\UserPreferences;
use App\User\Domain\ValueObject\UserRole;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
final class User implements DomainEventAwareInterface
{
    use EventStoreTrait;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    /** @var non-empty-string */
    #[ORM\Column(type: Types::STRING, length: 180, unique: true)]
    private string $email;

    #[ORM\Column(type: Types::STRING)]
    private string $passwordHash;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $displayName;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true, unique: true)]
    private ?string $avatarStorageKey;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE', nullable: true)]
    private ?\DateTimeImmutable $avatarUpdatedAt;

    #[ORM\Column(type: Types::STRING, length: 7, nullable: true)]
    private ?string $avatarColor;

    #[ORM\Column(type: Types::STRING, length: 32, enumType: UserRole::class, options: ['default' => UserRole::ROLE_USER->value])]
    private UserRole $role;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $isNewsMaker;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE', nullable: true)]
    private ?\DateTimeImmutable $confirmedAt;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $confirmationTokenHash;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE', nullable: true)]
    private ?\DateTimeImmutable $confirmationTokenExpiresAt;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true, unique: true)]
    private ?string $passwordResetTokenHash;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE', nullable: true)]
    private ?\DateTimeImmutable $passwordResetTokenExpiresAt;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $timezone;

    #[ORM\Column(type: Types::STRING, length: 16, enumType: DndMode::class, options: ['default' => 'off'])]
    private DndMode $dndMode;

    #[ORM\Column(type: Types::STRING, length: 5, nullable: true)]
    private ?string $dndFrom;

    #[ORM\Column(type: Types::STRING, length: 5, nullable: true)]
    private ?string $dndTo;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $telegramLinkTokenHash;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE', nullable: true)]
    private ?\DateTimeImmutable $telegramLinkTokenExpiresAt;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE', nullable: true)]
    private ?\DateTimeImmutable $deletedAt;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true, 'default' => '{}'])]
    private array $preferences;

    /** @param non-empty-string $email */
    private function __construct(
        UuidInterface $id,
        string $email,
        string $passwordHash,
        string $displayName,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->email = $email;
        $this->passwordHash = $passwordHash;
        $this->displayName = $displayName;
        $this->avatarStorageKey = null;
        $this->avatarUpdatedAt = null;
        $this->avatarColor = null;
        $this->role = UserRole::ROLE_USER;
        $this->isNewsMaker = false;
        $this->createdAt = $createdAt;
        $this->confirmedAt = null;
        $this->confirmationTokenHash = null;
        $this->confirmationTokenExpiresAt = null;
        $this->passwordResetTokenHash = null;
        $this->passwordResetTokenExpiresAt = null;
        $this->timezone = null;
        $this->dndMode = DndMode::Off;
        $this->dndFrom = null;
        $this->dndTo = null;
        $this->telegramLinkTokenHash = null;
        $this->telegramLinkTokenExpiresAt = null;
        $this->deletedAt = null;
        $this->preferences = [];
    }

    public static function create(
        UuidInterface $id,
        string $email,
        string $passwordHash,
        string $displayName,
    ): self {
        $email = strtolower(trim($email));
        $displayName = trim($displayName);

        if ($email === '' || $passwordHash === '' || $displayName === '') {
            throw new \InvalidArgumentException('Email, password hash and display name must not be empty');
        }

        return new self($id, $email, $passwordHash, $displayName, new \DateTimeImmutable());
    }

    /** Registration asks for no name: ivan.petrov@mail.ru becomes ivan_petrov_mail_ru. */
    public static function displayNameFromEmail(string $email): string
    {
        return mb_substr(str_replace(['@', '.'], '_', strtolower(trim($email))), 0, 100);
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    /** @return non-empty-string */
    public function email(): string
    {
        return $this->email;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function displayName(): string
    {
        return $this->displayName;
    }

    public function avatarStorageKey(): ?string
    {
        return $this->avatarStorageKey;
    }

    public function avatarUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->avatarUpdatedAt;
    }

    public function avatarVersion(): ?string
    {
        if ($this->avatarStorageKey === null || $this->avatarUpdatedAt === null) {
            return null;
        }

        return $this->avatarUpdatedAt->format('Uu');
    }

    public function avatarColor(): ?string
    {
        return $this->avatarColor;
    }

    public function changeAvatarColor(?string $color): void
    {
        $color = $color === null ? null : strtolower(trim($color));
        if ($color === '') {
            $color = null;
        }

        if ($this->avatarColor === $color) {
            return;
        }

        if ($color !== null && preg_match('/^#[0-9a-f]{6}$/', $color) !== 1) {
            throw new \InvalidArgumentException('Avatar color must be a hex color like #1a2b3c');
        }

        $this->avatarColor = $color;
    }

    public function changeNotificationSettings(
        ?string $timezone,
        ?string $dndMode,
        ?string $dndFrom,
        ?string $dndTo,
    ): void {
        $timezone = $timezone === null ? null : trim($timezone);
        if ($timezone === '') {
            $timezone = null;
        }

        $modeValue = $dndMode === null ? null : trim($dndMode);
        if ($modeValue === null || $modeValue === '') {
            $mode = DndMode::Off;
        } else {
            $mode = DndMode::tryFrom($modeValue);
            if ($mode === null) {
                throw new \InvalidArgumentException('DND mode must be one of off, window, always_on');
            }
        }

        $from = $dndFrom === null ? null : trim($dndFrom);
        if ($from === '') {
            $from = null;
        }
        $to = $dndTo === null ? null : trim($dndTo);
        if ($to === '') {
            $to = null;
        }

        if ($mode !== DndMode::Window) {
            $from = null;
            $to = null;
        }

        if ($this->timezone === $timezone
            && $this->dndMode === $mode
            && $this->dndFrom === $from
            && $this->dndTo === $to) {
            return;
        }

        if ($timezone !== null) {
            try {
                new \DateTimeZone($timezone);
            } catch (\Exception $e) {
                throw new \InvalidArgumentException('Timezone is not a valid IANA timezone', 0, $e);
            }
        }

        foreach ([$from, $to] as $time) {
            if ($time !== null && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                throw new \InvalidArgumentException('DND window times must be in HH:MM format');
            }
        }

        if ($mode === DndMode::Window && ($from === null || $to === null)) {
            throw new \InvalidArgumentException('DND window requires both start and end times');
        }
        if ($from !== null && $from === $to) {
            throw new \InvalidArgumentException('DND window start and end times must differ');
        }

        $this->timezone = $timezone;
        $this->dndMode = $mode;
        $this->dndFrom = $from;
        $this->dndTo = $to;
    }

    /**
     * Outbound-channel gate: the notification-channel plan calls this at
     * delivery time; in-app realtime and the feed are never affected.
     */
    public function dndSuppressesAt(\DateTimeImmutable $now): bool
    {
        return match ($this->dndMode) {
            DndMode::Off => false,
            DndMode::AlwaysOn => true,
            DndMode::Window => $this->isWithinDndWindow($now),
        };
    }

    public function changeAvatar(string $storageKey): void
    {
        $storageKey = trim($storageKey);
        if ($storageKey === '' || strlen($storageKey) > 255) {
            throw new \InvalidArgumentException('Avatar storage key must be between 1 and 255 characters');
        }

        $previousStorageKey = $this->avatarStorageKey;
        $this->avatarStorageKey = $storageKey;
        $this->avatarUpdatedAt = new \DateTimeImmutable();

        $this->recordEvent(new UserAvatarChanged($this->id->toString(), $previousStorageKey, $storageKey));
    }

    public function removeAvatar(): void
    {
        if ($this->avatarStorageKey === null) {
            return;
        }

        $storageKey = $this->avatarStorageKey;
        $this->avatarStorageKey = null;
        $this->avatarUpdatedAt = null;

        $this->recordEvent(new UserAvatarRemoved($this->id->toString(), $storageKey));
    }

    public function role(): UserRole
    {
        return $this->role;
    }

    public function isGlobalAdmin(): bool
    {
        return $this->role === UserRole::ROLE_GLOBAL_ADMIN;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ROLE_ADMIN;
    }

    public function isModerator(): bool
    {
        return $this->role === UserRole::ROLE_MODERATOR;
    }

    public function isAdminTier(): bool
    {
        return $this->isGlobalAdmin() || $this->isAdmin();
    }

    public function isNewsMaker(): bool
    {
        return $this->isNewsMaker;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isConfirmed(): bool
    {
        return $this->confirmedAt !== null;
    }

    public function confirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function confirmationTokenHash(): ?string
    {
        return $this->confirmationTokenHash;
    }

    public function confirmationTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->confirmationTokenExpiresAt;
    }

    public function timezone(): ?string
    {
        return $this->timezone;
    }

    public function dndMode(): DndMode
    {
        return $this->dndMode;
    }

    public function dndFrom(): ?string
    {
        return $this->dndFrom;
    }

    public function dndTo(): ?string
    {
        return $this->dndTo;
    }

    public function preferences(): UserPreferences
    {
        return UserPreferences::fromArray($this->preferences);
    }

    public function changePreferences(UserPreferences $preferences): void
    {
        $this->preferences = $preferences->toArray();
    }

    public function telegramLinkTokenHash(): ?string
    {
        return $this->telegramLinkTokenHash;
    }

    public function telegramLinkTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->telegramLinkTokenExpiresAt;
    }

    public function deletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function delete(): void
    {
        if ($this->isDeleted()) {
            return;
        }

        $this->deletedAt = new \DateTimeImmutable();
    }

    public function beginEmailConfirmation(string $tokenHash, \DateTimeImmutable $expiresAt): void
    {
        if ($this->isConfirmed()) {
            throw new UserAlreadyConfirmedException('User account is already confirmed');
        }
        if ($tokenHash === '') {
            throw new \InvalidArgumentException('Confirmation token hash must not be empty');
        }

        $this->confirmationTokenHash = $tokenHash;
        $this->confirmationTokenExpiresAt = $expiresAt;
    }

    public function beginTelegramLinkToken(string $tokenHash, \DateTimeImmutable $expiresAt): void
    {
        if ($tokenHash === '') {
            throw new \InvalidArgumentException('Telegram link token hash must not be empty');
        }

        $this->telegramLinkTokenHash = $tokenHash;
        $this->telegramLinkTokenExpiresAt = $expiresAt;
    }

    public function removeTelegramLink(): void
    {
        if ($this->telegramLinkTokenHash === null && $this->telegramLinkTokenExpiresAt === null) {
            return;
        }

        $this->telegramLinkTokenHash = null;
        $this->telegramLinkTokenExpiresAt = null;
    }

    public function confirmWithToken(string $tokenHash, \DateTimeImmutable $now): void
    {
        if ($this->isConfirmed()) {
            throw new UserAlreadyConfirmedException('User account is already confirmed');
        }
        if ($this->confirmationTokenHash === null || !hash_equals($this->confirmationTokenHash, $tokenHash)) {
            throw new ConfirmationTokenInvalidException('Confirmation token is invalid');
        }
        if ($this->confirmationTokenExpiresAt === null || $now > $this->confirmationTokenExpiresAt) {
            throw new ConfirmationTokenExpiredException('Confirmation token has expired');
        }

        $this->markEmailConfirmed($now);
    }

    public function passwordResetTokenHash(): ?string
    {
        return $this->passwordResetTokenHash;
    }

    public function passwordResetTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->passwordResetTokenExpiresAt;
    }

    public function beginPasswordReset(string $tokenHash, \DateTimeImmutable $expiresAt): void
    {
        if ($tokenHash === '') {
            throw new \InvalidArgumentException('Password reset token hash must not be empty');
        }

        $this->passwordResetTokenHash = $tokenHash;
        $this->passwordResetTokenExpiresAt = $expiresAt;
    }

    /**
     * The token survives until a new password is actually stored, so a user who opens the
     * link and leaves can still come back to it. Following the link proves the inbox, so
     * an unconfirmed account gets confirmed on the way.
     */
    public function resetPasswordWithToken(string $tokenHash, string $passwordHash, \DateTimeImmutable $now): void
    {
        if ($this->passwordResetTokenHash === null || !hash_equals($this->passwordResetTokenHash, $tokenHash)) {
            throw new PasswordResetTokenInvalidException('This password reset link is invalid or has already been used.');
        }
        if ($this->passwordResetTokenExpiresAt === null || $now > $this->passwordResetTokenExpiresAt) {
            throw new PasswordResetTokenExpiredException('This password reset link has expired. Request a new one.');
        }

        $this->changePasswordHash($passwordHash);
        if (!$this->isConfirmed()) {
            $this->markEmailConfirmed($now);
        }
    }

    public function confirmAccount(): void
    {
        if ($this->isConfirmed()) {
            throw new UserAlreadyConfirmedException('User account is already confirmed');
        }

        $this->confirmedAt = new \DateTimeImmutable();
        $this->confirmationTokenHash = null;
        $this->confirmationTokenExpiresAt = null;
    }

    public function changeDisplayName(string $displayName): void
    {
        $displayName = trim($displayName);
        if ($displayName === '') {
            throw new \InvalidArgumentException('Display name must not be empty');
        }
        if ($displayName === $this->displayName) {
            return;
        }

        $oldName = $this->displayName;
        $this->displayName = $displayName;

        $this->recordEvent(new UserDisplayNameChanged($this->id->toString(), $oldName, $displayName));
    }

    public function changePasswordHash(string $passwordHash): void
    {
        if ($passwordHash === '') {
            throw new \InvalidArgumentException('Password hash must not be empty');
        }

        $this->passwordHash = $passwordHash;
        $this->passwordResetTokenHash = null;
        $this->passwordResetTokenExpiresAt = null;
    }

    private function markEmailConfirmed(\DateTimeImmutable $now): void
    {
        $this->confirmedAt = $now;
        $this->confirmationTokenHash = null;
        $this->confirmationTokenExpiresAt = null;
        $this->recordEvent(new UserEmailConfirmed($this->id->toString(), $this->email));
    }

    public function promoteToGlobalAdmin(): void
    {
        $this->role = UserRole::ROLE_GLOBAL_ADMIN;
    }

    public function demoteFromGlobalAdmin(): void
    {
        $this->role = UserRole::ROLE_USER;
    }

    /**
     * Assigns a non-global tier. The global admin tier is only reachable
     * through promoteToGlobalAdmin()/demoteFromGlobalAdmin(), which are CLI-only.
     */
    public function assignRole(UserRole $role): void
    {
        if (!in_array($role, [UserRole::ROLE_USER, UserRole::ROLE_MODERATOR, UserRole::ROLE_ADMIN], true)) {
            throw new \DomainException(sprintf('Role "%s" cannot be assigned directly', $role->value));
        }

        $this->role = $role;
    }

    public function promoteToNewsMaker(): void
    {
        $this->isNewsMaker = true;
    }

    public function demoteFromNewsMaker(): void
    {
        $this->isNewsMaker = false;
    }

    private function isWithinDndWindow(\DateTimeImmutable $now): bool
    {
        $hm = TimeZone::fromString($this->timezone)->convert($now)->format('H:i');

        // Half-open [from, to): active exactly at from, not at to
        if ($this->dndFrom < $this->dndTo) {
            return $this->dndFrom <= $hm && $hm < $this->dndTo;
        }

        // from > to wraps past midnight
        return $hm >= $this->dndFrom || $hm < $this->dndTo;
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        $roles = [UserRole::ROLE_USER->name];
        if ($this->role !== UserRole::ROLE_USER) {
            $roles[] = $this->role->name;
        }
        if ($this->isNewsMaker) {
            $roles[] = UserRole::ROLE_NEWS_MAKER->name;
        }

        return $roles;
    }
}
