<?php

namespace App\Console\Commands;

use App\Infrastructure\Catalog\Model\PRD_ProductImage;
use Illuminate\Console\Command;

/**
 * Backfill миниатюр для существующих PRD_product_images.
 *
 * Не меняет path / focus_* / sort_order / disk — Filament и фокус остаются целыми.
 * API до генерации отдаёт fallback на path; после — реальные thumb/medium.
 *
 * php artisan catalog:generate-product-image-variants
 * php artisan catalog:generate-product-image-variants --dry-run
 * php artisan catalog:generate-product-image-variants --force
 * php artisan catalog:generate-product-image-variants --product=12
 */
final class GenerateProductImageVariantsCommand extends Command
{
    protected $signature = 'catalog:generate-product-image-variants
        {--dry-run : Только посчитать, без записи файлов и БД}
        {--force : Пересоздать variants даже если path_thumb/path_medium уже заполнены}
        {--product= : Только изображения товара/набора с этим product_id}
        {--chunk=100 : Размер чанка}';

    protected $description = 'Генерирует thumb/medium для PRD_product_images (sync, без очередей)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $chunk = max(1, (int) $this->option('chunk'));
        $productId = $this->option('product');

        $query = PRD_ProductImage::query()->orderBy('id');

        if ($productId !== null && $productId !== '') {
            $query->where('product_id', (int) $productId);
        }

        if (! $force) {
            $query->where(function ($q): void {
                $q->whereNull('path_thumb')
                    ->orWhere('path_thumb', '')
                    ->orWhereNull('path_medium')
                    ->orWhere('path_medium', '');
            });
        }

        $total = (clone $query)->count();
        $this->info(sprintf(
            'Старт: candidates=%d dry-run=%s force=%s chunk=%d',
            $total,
            $dryRun ? 'yes' : 'no',
            $force ? 'yes' : 'no',
            $chunk,
        ));

        if ($total === 0) {
            $this->info('Нечего обрабатывать.');

            return self::SUCCESS;
        }

        $ok = 0;
        $failed = 0;
        $skipped = 0;

        $query->chunkById($chunk, function ($rows) use ($dryRun, $force, &$ok, &$failed, &$skipped): void {
            foreach ($rows as $row) {
                if (! $row instanceof PRD_ProductImage) {
                    continue;
                }

                if ($dryRun) {
                    $this->line(sprintf(
                        '[dry-run] id=%d product_id=%d path=%s',
                        $row->id,
                        $row->product_id,
                        $row->path,
                    ));
                    $ok++;

                    continue;
                }

                try {
                    $success = $row->syncVariants(force: $force);
                    if ($success) {
                        $ok++;
                        $this->line(sprintf(
                            'ok id=%d thumb=%s medium=%s',
                            $row->id,
                            $row->path_thumb,
                            $row->path_medium,
                        ));
                    } else {
                        $failed++;
                        $this->warn(sprintf(
                            'fail id=%d path=%s (см. log)',
                            $row->id,
                            $row->path,
                        ));
                    }
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error(sprintf(
                        'error id=%d: %s',
                        $row->id,
                        $e->getMessage(),
                    ));
                }
            }
        });

        $this->newLine();
        $this->info(sprintf(
            'Готово: ok=%d failed=%d skipped=%d',
            $ok,
            $failed,
            $skipped,
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
