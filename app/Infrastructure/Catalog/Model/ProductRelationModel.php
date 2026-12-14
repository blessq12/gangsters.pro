<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $from_product_id
 * @property int $to_product_id
 * @property int $sort_order
 */
final class ProductRelationModel extends Model
{
    protected $table = 'CAT_product_relations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'from_product_id',
        'to_product_id',
        'sort_order',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'from_product_id' => 'integer',
        'to_product_id' => 'integer',
        'sort_order' => 'integer',
    ];
}
