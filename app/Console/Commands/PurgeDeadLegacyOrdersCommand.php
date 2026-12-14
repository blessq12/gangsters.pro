<?php

namespace App\Console\Commands;

use App\Application\Order\Command\PurgeDeadLegacyOrdersUseCase;
use App\Application\Order\DTO\PurgeDeadLegacyOrdersDto;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PurgeDeadLegacyOrdersCommand extends Command
{
    protected $signature = 'orders:purge-dead-legacy
        {--dry-run : Только отчёт, без DELETE (по умолчанию, если нет --execute)}
        {--execute : Реально удалить кандидатов}
        {--before= : ISO date/datetime; created_at < before (обязателен)}
        {--status=* : Сузить past-статусы (whitelist)}
        {--branch= : Опциональный branch_id}
        {--limit=0 : Максимум заказов за прогон (0 = без лимита)}';

    protected $description = 'Снос мёртвых legacy-заказов без связанных данных в PRD/DLV/PAY';

    public function handle(PurgeDeadLegacyOrdersUseCase $useCase): int
    {
        $beforeRaw = $this->option('before');
        if ($beforeRaw === null || trim((string) $beforeRaw) === '') {
            $this->error('Нужен обязательный --before= (ISO date/datetime).');

            return self::FAILURE;
        }

        try {
            $before = new DateTimeImmutable(trim((string) $beforeRaw));
        } catch (Throwable $e) {
            unset($e);
            $this->error('Некорректный --before=. Ожидается ISO date/datetime.');

            return self::FAILURE;
        }

        $execute = (bool) $this->option('execute');
        if ($execute && $this->input->isInteractive() && ! $this->confirm('Удалить dead legacy заказы?', false)) {
            $this->warn('Отменено.');

            return self::SUCCESS;
        }

        $statuses = $this->option('status');
        $statusWhitelist = is_array($statuses)
            ? array_values(array_filter(array_map('strval', $statuses), static fn (string $s): bool => $s !== ''))
            : [];
        if ($statusWhitelist === []) {
            $statusWhitelist = null;
        }

        $branchRaw = $this->option('branch');
        $branchId = ($branchRaw !== null && $branchRaw !== '') ? (int) $branchRaw : null;
        if ($branchId !== null && $branchId <= 0) {
            $this->error('Нужен валидный --branch=.');

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        $limitOrNull = $limit > 0 ? $limit : null;

        Log::info('orders:purge-dead-legacy start', [
            'before' => $before->format(DATE_ATOM),
            'execute' => $execute,
            'status' => $statusWhitelist,
            'branch_id' => $branchId,
            'limit' => $limitOrNull,
        ]);

        $result = $useCase->execute(new PurgeDeadLegacyOrdersDto(
            before: $before,
            execute: $execute,
            statusWhitelist: $statusWhitelist,
            branchId: $branchId,
            limit: $limitOrNull,
        ));

        $mode = $result['dry_run'] ? 'dry-run' : 'execute';
        $this->info("Режим: {$mode}");
        $this->table(
            ['order_id', 'status', 'created_at', 'branch_id', 'action'],
            array_map(static fn (array $item): array => [
                $item['order_id'],
                $item['status'],
                $item['created_at'],
                $item['branch_id'] ?? '',
                $item['action'],
            ], $result['items']),
        );

        $this->info(sprintf(
            'scanned=%d matched=%d deleted=%d skipped=%d errors=%d',
            $result['scanned'],
            $result['matched'],
            $result['deleted'],
            $result['skipped'],
            $result['errors'],
        ));

        Log::info('orders:purge-dead-legacy summary', [
            'dry_run' => $result['dry_run'],
            'scanned' => $result['scanned'],
            'matched' => $result['matched'],
            'deleted' => $result['deleted'],
            'skipped' => $result['skipped'],
            'errors' => $result['errors'],
        ]);

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
