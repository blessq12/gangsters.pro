<?php

namespace App\Infrastructure\Production\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int $branch_id
 * @property Carbon $opened_at
 * @property bool $cutting_gate_open
 * @property bool $assembly_gate_open
 * @property bool $cancelled
 * @property int $next_unit_seq
 */
final class OrderKitchenModel extends Model
{
    protected $table = 'PRD_kitchen_orders';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'branch_id',
        'opened_at',
        'cutting_gate_open',
        'assembly_gate_open',
        'cancelled',
        'next_unit_seq',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'order_id' => 'integer',
        'branch_id' => 'integer',
        'opened_at' => 'datetime',
        'cutting_gate_open' => 'boolean',
        'assembly_gate_open' => 'boolean',
        'cancelled' => 'boolean',
        'next_unit_seq' => 'integer',
    ];

    public function units(): HasMany
    {
        return $this->hasMany(KitchenUnitModel::class, 'kitchen_order_id')
            ->orderBy('position')
            ->orderBy('id');
    }
}
