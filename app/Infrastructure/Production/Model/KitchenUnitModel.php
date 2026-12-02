<?php

namespace App\Infrastructure\Production\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $kitchen_order_id
 * @property string $unit_key
 * @property int $product_id
 * @property string $name
 * @property string $class
 * @property string $status
 * @property int|null $station_id
 * @property string|null $batch_id
 * @property int $position
 */
final class KitchenUnitModel extends Model
{
    protected $table = 'PRD_kitchen_units';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'kitchen_order_id',
        'unit_key',
        'product_id',
        'name',
        'class',
        'status',
        'station_id',
        'batch_id',
        'position',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'kitchen_order_id' => 'integer',
        'product_id' => 'integer',
        'station_id' => 'integer',
        'position' => 'integer',
    ];
}
