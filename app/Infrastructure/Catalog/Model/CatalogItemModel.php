<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $sku
 * @property string $description
 * @property string $status
 * @property int $weight
 * @property array $nutrition
 * @property array $ingredients
 * @property bool $is_roll
 * @property bool $is_hot
 * @property bool $is_complement
 * @property bool $is_gift
 * @property bool $is_accompanying
 * @property bool $is_on_vitrine
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class CatalogItemModel extends Model
{
    protected $table = 'CAT_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'sku',
        'description',
        'status',
        'weight',
        'nutrition',
        'ingredients',
        'is_roll',
        'is_hot',
        'is_complement',
        'is_gift',
        'is_accompanying',
        'is_on_vitrine',
        'archived_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'weight' => 'integer',
        'nutrition' => 'array',
        'ingredients' => 'array',
        'is_roll' => 'boolean',
        'is_hot' => 'boolean',
        'is_complement' => 'boolean',
        'is_gift' => 'boolean',
        'is_accompanying' => 'boolean',
        'is_on_vitrine' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public function images(): HasMany
    {
        return $this->hasMany(CatalogItemImageModel::class, 'item_id');
    }

    public function sizes(): HasMany
    {
        return $this->hasMany(CatalogItemSizeModel::class, 'product_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
