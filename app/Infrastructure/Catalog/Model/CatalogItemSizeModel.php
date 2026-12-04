<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $product_id
 * @property string $code
 * @property string $label
 * @property string $unit
 * @property string|null $amount
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class CatalogItemSizeModel extends Model
{
    protected $table = 'CAT_item_sizes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'code',
        'label',
        'unit',
        'amount',
        'sort_order',
        'is_active',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'product_id' => 'integer',
        'amount' => 'float',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
