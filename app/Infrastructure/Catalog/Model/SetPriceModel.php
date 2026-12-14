<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $set_id
 * @property int $price_kopecks
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class SetPriceModel extends Model
{
    protected $table = 'CAT_set_prices';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'set_id',
        'price_kopecks',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'set_id' => 'integer',
        'price_kopecks' => 'integer',
    ];
}
