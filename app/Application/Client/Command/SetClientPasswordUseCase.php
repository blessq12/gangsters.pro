<?php

namespace App\Application\Client\Command;

use App\Application\Client\DTO\SetClientPasswordDto;
use App\Domain\Supporting\Client\Repository\ClientRepository;
use Illuminate\Support\Facades\Hash;

/**
 * Админ/owner задаёт пароль клиента (ручной set, без email-reset).
 * Plaintext пароль не логировать.
 */
final class SetClientPasswordUseCase
{
    public function __construct(
        private readonly ClientRepository $clients,
    ) {}

    public function execute(int $clientId, SetClientPasswordDto $dto): void
    {
        $password = $dto->password;
        if (strlen($password) < 6) {
            throw new \InvalidArgumentException('Пароль должен быть не короче 6 символов.');
        }

        $client = $this->clients->findById($clientId);
        if ($client === null) {
            throw new \InvalidArgumentException('Клиент не найден.');
        }

        $client->changePassword(Hash::make($password));
        $this->clients->save($client);
    }
}
