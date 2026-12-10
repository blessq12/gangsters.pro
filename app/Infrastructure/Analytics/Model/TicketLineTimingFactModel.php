<?php

namespace App\Infrastructure\Analytics\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int $ticket_id
 * @property int $line_id
 * @property string $phase
 * @property Carbon $occurred_at
 * @property int|null $employee_id
 */
final class TicketLineTimingFactModel extends Model
{
    public $timestamps = false;

    protected $table = 'ANA_ticket_line_timings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'ticket_id',
        'line_id',
        'phase',
        'occurred_at',
        'employee_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'order_id' => 'integer',
        'ticket_id' => 'integer',
        'line_id' => 'integer',
        'employee_id' => 'integer',
        'occurred_at' => 'datetime',
    ];
}
