<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Генерация VAPID-ключей для Web Push (BO + Public, одна пара).
 * Private key не коммитить — только в .env.
 */
final class GenerateWebPushVapidKeysCommand extends Command
{
    protected $signature = 'webpush:vapid';

    protected $description = 'Генерирует VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY для .env';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->line('Добавь в .env (private не в git):');
        $this->newLine();
        $this->line('VAPID_SUBJECT=mailto:ops@'.parse_url((string) config('app.url'), PHP_URL_HOST));
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
