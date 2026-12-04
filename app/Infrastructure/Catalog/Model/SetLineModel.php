<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $set_id
 * @property int $product_id
 * @property string|null $size_code
 * @property int $quantity
 */
final class SetLineModel extends Model
{
    protected $table = 'CAT_set_lines';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'set_id',
        'product_id',
        'size_code',
        'quantity',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'set_id' => 'integer',
        'product_id' => 'integer',
        'quantity' => 'integer',
    ];
}
