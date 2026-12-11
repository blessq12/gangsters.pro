<?php

namespace App\Infrastructure\Catalog\Model;

use App\Infrastructure\Catalog\Support\CatalogStoredImagePath;
use App\Infrastructure\Catalog\Support\ProductImageVariantGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

class PRD_ProductImage extends Model
{
    protected $table = 'PRD_product_images';

    protected $fillable = [
        'product_id',
        'disk',
        'path',
        'path_thumb',
        'path_medium',
        'sort_order',
        'focus_x',
        'focus_y',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'focus_x' => 'float',
        'focus_y' => 'float',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $image): void {
            if (! $image->product_id) {
                return;
            }

            $maxSortOrder = self::query()
                ->where('product_id', $image->product_id)
                ->max('sort_order');

            $image->sort_order = is_null($maxSortOrder) ? 0 : $maxSortOrder + 1;
        });

        static::updating(function (self $image): void {
            if (! $image->isDirty('path')) {
                return;
            }

            $oldPath = $image->getOriginal('path');
            $disk = (string) ($image->getOriginal('disk') ?: 'public');
            $generator = app(ProductImageVariantGenerator::class);

            $generator->deletePaths($disk, [
                is_string($oldPath) ? $oldPath : null,
                $image->getOriginal('path_thumb'),
                $image->getOriginal('path_medium'),
            ]);

            $image->path_thumb = null;
            $image->path_medium = null;
        });

        static::saved(function (self $image): void {
            if (! $image->wasRecentlyCreated && ! $image->wasChanged('path')) {
                return;
            }

            $image->syncVariants(force: true);
        });

        static::deleting(function (self $image): void {
            $disk = (string) ($image->disk ?: 'public');
            app(ProductImageVariantGenerator::class)->deletePaths($disk, [
                is_string($image->path) ? $image->path : null,
                $image->path_thumb,
                $image->path_medium,
            ]);
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PRD_Product::class, 'product_id');
    }

    /**
     * Sync-генерация path_thumb / path_medium. Не трогает path / focus.
     */
    public function syncVariants(bool $force = false): bool
    {
        $path = CatalogStoredImagePath::normalize($this->path);
        if ($path === null) {
            return false;
        }

        if (! $force && is_string($this->path_thumb) && $this->path_thumb !== ''
            && is_string($this->path_medium) && $this->path_medium !== '') {
            return true;
        }

        try {
            $generator = app(ProductImageVariantGenerator::class);
            $disk = (string) ($this->disk ?: 'public');
            $variants = $generator->generate($disk, $path, $force);

            $this->forceFill([
                'path_thumb' => $variants['thumb'],
                'path_medium' => $variants['medium'],
            ])->saveQuietly();

            return $variants['thumb'] !== null && $variants['medium'] !== null;
        } catch (Throwable) {
            return false;
        }
    }
}
