<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $product_id
 * @property int $filter_tag_id
 */
final class ProductFilterTagModel extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'CAT_product_filter_tags';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'filter_tag_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'product_id' => 'integer',
        'filter_tag_id' => 'integer',
    ];
}
