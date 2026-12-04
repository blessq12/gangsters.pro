<?php

namespace App\Domain\Supporting\Staff\Entity;

use App\Domain\Supporting\Staff\Enum\StaffRole;
use DateTimeImmutable;

/** Агрегат сотрудника backoffice: профиль, роли, филиал (опционально), учётные данные, PIN. */
final class Employee
{
    /**
     * @param  list<StaffRole>  $roles
     */
    private function __construct(
        private ?int $id,
        private string $name,
        private string $email,
        private ?string $phone,
        private array $roles,
        private ?int $branchId,
        private string $passwordHash,
        private ?string $pinHash,
        private bool $isActive,
        private readonly DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param  list<StaffRole>  $roles
     */
    public static function hire(
        string $name,
        string $email,
        ?string $phone,
        array $roles,
        string $passwordHash,
        ?int $branchId = null,
        ?string $pinHash = null,
    ): self {
        $name = trim($name);
        $email = trim($email);
        $phone = self::normalizeOptional($phone);
        $roles = self::normalizeRoles($roles);
        $branchId = self::normalizeBranchId($branchId, $roles);

        if ($name === '' || $email === '') {
            throw new \InvalidArgumentException('Имя и email обязательны.');
        }

        if ($passwordHash === '') {
            throw new \InvalidArgumentException('Хеш пароля обязателен.');
        }

        return new self(
            id: null,
            name: $name,
            email: $email,
            phone: $phone,
            roles: $roles,
            branchId: $branchId,
            passwordHash: $passwordHash,
            pinHash: self::normalizePinHash($pinHash),
            isActive: true,
            createdAt: new DateTimeImmutable,
        );
    }

    /**
     * @param  list<StaffRole>  $roles
     */
    public static function restore(
        int $id,
        string $name,
        string $email,
        ?string $phone,
        array $roles,
        string $passwordHash,
        bool $isActive,
        DateTimeImmutable $createdAt,
        ?int $branchId = null,
        ?string $pinHash = null,
    ): self {
        // Reconstitution из БД: не валим legacy kitchen/courier без филиала.
        return new self(
            id: $id,
            name: $name,
            email: $email,
            phone: $phone,
            roles: self::normalizeRoles($roles),
            branchId: self::normalizeStoredBranchId($branchId),
            passwordHash: $passwordHash,
            pinHash: self::normalizePinHash($pinHash),
            isActive: $isActive,
            createdAt: $createdAt,
        );
    }

    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('id уже назначен.');
        }

        if ($id < 1) {
            throw new \InvalidArgumentException('id должен быть положительным.');
        }

        $this->id = $id;
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new \LogicException('Сотрудник ещё не сохранён.');
        }

        return $this->id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function phone(): ?string
    {
        return $this->phone;
    }

    /**
     * @return list<StaffRole>
     */
    public function roles(): array
    {
        return $this->roles;
    }

    public function hasRole(StaffRole $role): bool
    {
        foreach ($this->roles as $owned) {
            if ($owned === $role) {
                return true;
            }
        }

        return false;
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function pinHash(): ?string
    {
        return $this->pinHash;
    }

    public function hasPin(): bool
    {
        return $this->pinHash !== null && $this->pinHash !== '';
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Имя обязательно.');
        }

        $this->name = $name;
    }

    public function changeEmail(string $email): void
    {
        $email = trim($email);
        if ($email === '') {
            throw new \InvalidArgumentException('Email обязателен.');
        }

        $this->email = $email;
    }

    public function changePhone(?string $phone): void
    {
        $this->phone = self::normalizeOptional($phone);
    }

    /**
     * @param  list<StaffRole>  $roles
     */
    public function replaceRoles(array $roles): void
    {
        $this->roles = self::normalizeRoles($roles);
        $this->branchId = self::normalizeBranchId($this->branchId, $this->roles);
    }

    public function changeBranch(?int $branchId): void
    {
        $this->branchId = self::normalizeBranchId($branchId, $this->roles);
    }

    public function changePassword(string $passwordHash): void
    {
        if ($passwordHash === '') {
            throw new \InvalidArgumentException('Хеш пароля обязателен.');
        }

        $this->passwordHash = $passwordHash;
    }

    public function changePin(?string $pinHash): void
    {
        $this->pinHash = self::normalizePinHash($pinHash);
    }

    public function clearPin(): void
    {
        $this->pinHash = null;
    }

    public function deactivate(): void
    {
        if (! $this->isActive) {
            throw new \InvalidArgumentException('Сотрудник уже деактивирован.');
        }

        $this->isActive = false;
    }

    public function reactivate(): void
    {
        if ($this->isActive) {
            throw new \InvalidArgumentException('Сотрудник уже активен.');
        }

        $this->isActive = true;
    }

    /**
     * @param  list<StaffRole>  $roles
     * @return list<StaffRole>
     */
    private static function normalizeRoles(array $roles): array
    {
        if ($roles === []) {
            throw new \InvalidArgumentException('Нужна хотя бы одна роль.');
        }

        $unique = [];
        foreach ($roles as $role) {
            if (! $role instanceof StaffRole) {
                throw new \InvalidArgumentException('Некорректная роль.');
            }
            $unique[$role->value] = $role;
        }

        $ordered = [];
        foreach (StaffRole::cases() as $case) {
            if (isset($unique[$case->value])) {
                $ordered[] = $case;
            }
        }

        return $ordered;
    }

    private static function normalizeOptional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private static function normalizePinHash(?string $pinHash): ?string
    {
        if ($pinHash === null) {
            return null;
        }

        $pinHash = trim($pinHash);

        return $pinHash !== '' ? $pinHash : null;
    }

    private static function normalizeStoredBranchId(?int $branchId): ?int
    {
        if ($branchId !== null && $branchId < 1) {
            throw new \InvalidArgumentException('branch_id должен быть положительным.');
        }

        return $branchId;
    }

    /**
     * @param  list<StaffRole>  $roles
     */
    private static function normalizeBranchId(?int $branchId, array $roles): ?int
    {
        $branchId = self::normalizeStoredBranchId($branchId);

        foreach ($roles as $role) {
            if ($role === StaffRole::Kitchen || $role === StaffRole::Courier) {
                if ($branchId === null) {
                    throw new \InvalidArgumentException('Для ролей kitchen и courier нужен филиал.');
                }

                return $branchId;
            }
        }

        return $branchId;
    }
}
