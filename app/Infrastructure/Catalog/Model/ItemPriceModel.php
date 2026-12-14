<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $product_id
 * @property string|null $size_code
 * @property int $price_kopecks
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class ItemPriceModel extends Model
{
    protected $table = 'CAT_item_prices';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'size_code',
        'price_kopecks',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'product_id' => 'integer',
        'price_kopecks' => 'integer',
    ];
}
