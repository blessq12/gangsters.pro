<?php

namespace App\Infrastructure\Analytics\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property string $from_status
 * @property string $to_status
 * @property Carbon $occurred_at
 * @property int|null $actor_employee_id
 * @property string|null $source
 */
final class OrderTransitionFactModel extends Model
{
    public $timestamps = false;

    protected $table = 'ANA_order_transitions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'from_status',
        'to_status',
        'occurred_at',
        'actor_employee_id',
        'source',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'order_id' => 'integer',
        'actor_employee_id' => 'integer',
        'occurred_at' => 'datetime',
    ];
}
